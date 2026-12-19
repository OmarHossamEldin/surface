//! WebKit/WebView2 callbacks run on the platform thread. Only wake the owner
//! there; the engine thread delivers requests to PHP and owns pending replies.
use crate::{EventSink, SurfaceEvent};
use nsh_core::{
    element::{self as e, WebView},
    web_resource::{WebResource, WebResourceRequest, WebUrlScheme},
};
use serde_json::{json, Value};
use std::{
    cell::RefCell,
    collections::{HashMap, VecDeque},
    future::poll_fn,
    rc::Rc,
    sync::{Arc, Mutex},
    task::{Poll, Waker},
    time::Duration,
};

const LIMIT: usize = 128;

#[derive(Default)]
struct Inbox {
    requests: VecDeque<WebResourceRequest>,
    wake: Option<Waker>,
}

#[derive(Default)]
struct Pending {
    next: u64,
    requests: HashMap<String, Entry>,
}

struct Entry {
    view: String,
    request: WebResourceRequest,
    timeout: Option<e::Spawned<()>>,
}

#[derive(Default)]
struct Resources(Rc<RefCell<Pending>>);

pub(crate) fn bind(
    mut view: WebView,
    id: &str,
    schemes: &Value,
    sink: &EventSink,
) -> Result<WebView, String> {
    let inbox = Arc::new(Mutex::new(Inbox::default()));
    let schemes = schemes.as_array().ok_or("urlSchemes must be a list")?;
    if schemes.is_empty() {
        return Ok(view);
    }
    let mut names = std::collections::HashSet::new();
    for scheme in schemes {
        let name = scheme.as_str().ok_or("Invalid WebView scheme")?;
        let validated = WebUrlScheme::new(name, |_| {})?;
        if !names.insert(validated.scheme().to_owned()) {
            return Err(format!("Duplicate WebView scheme: {name}"));
        }
        let weak = Arc::downgrade(&inbox);
        view = view.url_scheme(name, move |request| {
            let Some(inbox) = weak.upgrade() else { return };
            let wake = {
                let mut inbox = inbox.lock().unwrap();
                if inbox.requests.len() >= LIMIT || request.is_cancelled() {
                    return;
                }
                inbox.requests.push_back(request);
                inbox.wake.take()
            };
            if let Some(waker) = wake {
                waker.wake();
            }
        });
    }
    let pending = e::global::<Resources>().with_untracked(|v| v.0.clone());
    let (owner, requests) = (id.to_owned(), pending.clone());
    e::cleanup(move || {
        requests
            .borrow_mut()
            .requests
            .retain(|_, entry| entry.view != owner)
    });
    let (id, sink) = (id.to_owned(), sink.clone());
    e::spawn(async move {
        loop {
            let request = poll_fn(|cx| {
                let mut q = inbox.lock().unwrap();
                if let Some(request) = q.requests.pop_front() {
                    return Poll::Ready(request);
                }
                q.wake = Some(cx.waker().clone());
                Poll::Pending
            })
            .await;
            if request.is_cancelled() {
                continue;
            }
            let data = {
                let mut state = pending.borrow_mut();
                if state.requests.len() >= LIMIT {
                    state.requests.retain(|_, entry| {
                        if !entry.request.is_cancelled() {
                            return true;
                        }
                        if let Some(timer) = entry.timeout.take() {
                            timer.cancel();
                        }
                        false
                    });
                    if state.requests.len() >= LIMIT {
                        continue;
                    }
                }
                state.next += 1;
                let token = state.next.to_string();
                let data = json!({"id":token, "url":request.url(), "method":request.method()});
                let weak = Rc::downgrade(&pending);
                let key = token.clone();
                let timeout = e::set_timeout(Duration::from_secs(30), move || {
                    if let Some(pending) = weak.upgrade() {
                        pending.borrow_mut().requests.remove(&key);
                    }
                });
                state.requests.insert(
                    token,
                    Entry {
                        view: id.clone(),
                        request,
                        timeout: Some(timeout),
                    },
                );
                data
            };
            sink(SurfaceEvent {
                id: id.clone(),
                name: "resourceRequest",
                value: Some(data),
            });
        }
    });
    Ok(view)
}

pub(crate) fn respond(view: &str, token: &str, value: &Value) -> Result<Value, String> {
    let pending = e::global::<Resources>().with_untracked(|v| v.0.clone());
    reply(&pending, view, token, value)
}

fn reply(
    pending: &RefCell<Pending>,
    view: &str,
    token: &str,
    value: &Value,
) -> Result<Value, String> {
    let request = {
        let mut state = pending.borrow_mut();
        if !state
            .requests
            .get(token)
            .is_some_and(|entry| entry.view == view)
        {
            return Err("Unknown WebView resource request".into());
        }
        let entry = state.requests.remove(token).unwrap();
        if let Some(timer) = entry.timeout {
            timer.cancel();
        }
        entry.request
    };
    if request.is_cancelled() {
        return Err("WebView resource request cancelled".into());
    }
    if value.is_null() {
        request.fail();
    } else {
        let mime = value
            .get("mime")
            .and_then(Value::as_str)
            .ok_or("Missing resource MIME type")?;
        let bytes = crate::nsh_bridge::decode_bytes(value).ok_or("Invalid base64 resource")?;
        request.respond(WebResource::new(mime, bytes));
    }
    Ok(Value::Null)
}

#[test]
fn web_resources_are_bound_to_a_view_and_consumed_once() {
    let pending = RefCell::new(Pending::default());
    let (tx, rx) = std::sync::mpsc::channel();
    let (request, _cancel) =
        WebResourceRequest::new("demo://app/icon", "GET", move |r| tx.send(r).unwrap());
    pending.borrow_mut().requests.insert(
        "1".into(),
        Entry {
            view: "view".into(),
            request,
            timeout: None,
        },
    );
    let data = json!({"mime":"image/png","base64":"AP8="});
    assert!(reply(&pending, "other", "1", &data).is_err());
    reply(&pending, "view", "1", &data).unwrap();
    let resource = rx.try_recv().unwrap().unwrap();
    assert_eq!(resource.bytes.as_ref(), &[0, 255]);
    assert_eq!(resource.mime_type.as_ref(), "image/png");
    assert!(reply(&pending, "view", "1", &data).is_err());
}
