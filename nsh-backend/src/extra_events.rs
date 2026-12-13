//! One-shot PHP subscriptions to upstream process-wide native events.
#[cfg(feature = "push")]
use nsh_core::element as e;
#[cfg(feature = "push")]
use nsh_extra::push;
#[cfg(feature = "photos")]
use nsh_extra::photos;
#[cfg(feature = "push")]
use std::{cell::RefCell, collections::HashMap, rc::Rc, time::Duration};
use serde_json::{json, Value};
use std::{
    collections::VecDeque,
    future::poll_fn,
    sync::{Mutex, OnceLock},
    task::{Poll, Waker},
};

struct QueueState<T> {
    items: VecDeque<T>,
    waiting: bool,
    waker: Option<Waker>,
}

struct EventQueue<T> {
    max: usize,
    state: Mutex<QueueState<T>>,
}

impl<T> EventQueue<T> {
    fn new(max: usize) -> Self {
        Self {
            max,
            state: Mutex::new(QueueState {
                items: VecDeque::new(),
                waiting: false,
                waker: None,
            }),
        }
    }

    fn push(&self, make: impl FnOnce(bool) -> T) {
        let mut state = self.state.lock().unwrap_or_else(|error| error.into_inner());
        let immediate = state.waiting && state.items.is_empty();
        let evicted = if state.items.len() >= self.max {
            state.items.pop_front()
        } else {
            None
        };
        state.items.push_back(make(immediate));
        let waker = state.waker.take();
        drop(state);
        drop(evicted);
        if let Some(waker) = waker {
            waker.wake();
        }
    }

    #[cfg(feature = "push")]
    fn has_items(&self) -> bool {
        !self
            .state
            .lock()
            .unwrap_or_else(|error| error.into_inner())
            .items
            .is_empty()
    }

    async fn next(&self) -> Result<T, String> {
        {
            let mut state = self.state.lock().unwrap_or_else(|error| error.into_inner());
            if state.waiting {
                return Err("A subscription is already waiting for this NSH event".into());
            }
            state.waiting = true;
        }
        struct Waiting<'a, T>(&'a EventQueue<T>);
        impl<T> Drop for Waiting<'_, T> {
            fn drop(&mut self) {
                let mut state = self
                    .0
                    .state
                    .lock()
                    .unwrap_or_else(|error| error.into_inner());
                state.waiting = false;
                state.waker = None;
            }
        }
        let _waiting = Waiting(self);
        Ok(poll_fn(|cx| {
            let mut state = self.state.lock().unwrap_or_else(|error| error.into_inner());
            if let Some(item) = state.items.pop_front() {
                Poll::Ready(item)
            } else {
                state.waker = Some(cx.waker().clone());
                Poll::Pending
            }
        })
        .await)
    }
}

#[cfg(feature = "push")]
struct PushItem {
    value: Value,
    completion: Option<push::BackgroundCompletion>,
}

#[cfg(feature = "push")]
fn push_events() -> &'static EventQueue<PushItem> {
    static QUEUE: OnceLock<EventQueue<PushItem>> = OnceLock::new();
    QUEUE.get_or_init(|| EventQueue::new(256))
}

#[cfg(feature = "photos")]
fn photo_events() -> &'static EventQueue<()> {
    static QUEUE: OnceLock<EventQueue<()>> = OnceLock::new();
    QUEUE.get_or_init(|| EventQueue::new(1))
}

#[cfg(feature = "push")]
fn notification(kind: &str, notification: &push::RemoteNotification) -> Value {
    json!({"type":kind, "id":notification.id, "threadId":notification.thread_id,
        "payload":notification.payload})
}

/// Install observers before the native platform launches the app, so the
/// notification that launched it is not lost before PHP subscribes.
pub(crate) fn install() {
    static INSTALLED: OnceLock<()> = OnceLock::new();
    INSTALLED.get_or_init(|| {
        #[cfg(feature = "photos")]
        photos::on_change(|| photo_events().push(|_| ()));
        #[cfg(feature = "push")]
        push::on_event(|event| push_events().push(|waiting| {
            let mut completion = None;
            let value = match event {
                push::PushEvent::Token(token) => json!({"type":"token", "token":token.as_str()}),
                push::PushEvent::RegistrationFailed(error) =>
                    json!({"type":"registrationFailed", "code":error.code, "message":error.message}),
                push::PushEvent::Notification(value) => notification("notification", value),
                push::PushEvent::Press(value) => notification("press", value),
                push::PushEvent::Background { notification: value, completion: reply } => {
                    // Only retain an OS completion if PHP is already waiting.
                    // Otherwise the notification remains readable as a normal event.
                    if waiting {
                        completion = Some((*reply).clone());
                    }
                    notification("background", value)
                }
                _ => json!({"type":"unknown"}),
            };
            PushItem { value, completion }
        }));
    });
}

#[cfg(feature = "push")]
#[derive(Default)]
struct Completions {
    next: u64,
    items: HashMap<String, push::BackgroundCompletion>,
}

#[cfg(feature = "push")]
#[derive(Default)]
struct CompletionState(Rc<RefCell<Completions>>);

#[cfg(feature = "push")]
fn completions() -> Rc<RefCell<Completions>> {
    e::global::<CompletionState>().with_untracked(|state| state.0.clone())
}

#[cfg(feature = "push")]
pub(crate) async fn next_push() -> Result<Value, String> {
    if !push_events().has_items() && !push::available().await {
        return Err("Push notifications are unavailable on this platform".into());
    }
    let PushItem {
        mut value,
        completion,
    } = push_events().next().await?;
    if let Some(completion) = completion {
        let completions = completions();
        let id = {
            let mut state = completions.borrow_mut();
            state.next += 1;
            let id = state.next.to_string();
            state.items.insert(id.clone(), completion);
            id
        };
        value["completionId"] = json!(id);
        e::set_timeout(Duration::from_secs(20), move || {
            completions.borrow_mut().items.remove(&id);
        });
    }
    Ok(value)
}

#[cfg(feature = "push")]
pub(crate) fn complete_background(id: &str, result: push::BackgroundResult) -> Result<(), String> {
    let completion = completions()
        .borrow_mut()
        .items
        .remove(id)
        .ok_or("Unknown or completed push background delivery")?;
    completion.set_result(result);
    Ok(())
}

#[cfg(feature = "photos")]
pub(crate) async fn next_photo_change() -> Result<Value, String> {
    if photos::access() == photos::Access::Unavailable {
        return Err("The photo library is unavailable on this platform".into());
    }
    photo_events().next().await?;
    Ok(json!({"type":"change"}))
}
