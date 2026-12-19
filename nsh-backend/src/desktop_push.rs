use nsh_extra::push;
use serde_json::Value;
use std::{
    io::{BufRead, BufReader, Read},
    sync::{Arc, Mutex, Once},
    time::Duration,
};

struct Provider {
    endpoint: String,
    topic: String,
    running: Mutex<bool>,
}

fn segment(s: &str) -> bool {
    !s.is_empty()
        && s.len() <= 128
        && s.bytes()
            .all(|c| c.is_ascii_alphanumeric() || c == b'_' || c == b'-')
}

pub(super) fn install() {
    static INIT: Once = Once::new();
    INIT.call_once(|| {
        let Ok(endpoint) = std::env::var("SURFACE_NTFY_SERVER") else {
            return;
        };
        let Ok(topic) = std::env::var("SURFACE_NTFY_TOPIC") else {
            return;
        };
        let Some(host) = endpoint.strip_prefix("https://") else {
            return;
        };
        if !host.split('.').all(segment) || !segment(&topic) {
            return;
        }
        push::set_provider(Some(Arc::new(Provider {
            endpoint,
            topic,
            running: Mutex::new(false),
        })));
    });
}

fn message(value: Value, topic: &str) -> Option<push::RemoteNotification> {
    if value["event"] != "message" || value["topic"] != topic {
        return None;
    }
    let id = value["id"].as_str().filter(|s| segment(s))?.to_owned();
    Some(push::RemoteNotification::new(
        id,
        topic,
        serde_json::from_value(value).ok()?,
    ))
}

impl push::PushProvider for Provider {
    fn register(&self) {
        let mut running = self.running.lock().unwrap();
        if *running {
            drop(running);
            if let Some(token) = push::token() {
                push::provide_token(token)
            }
            return;
        }
        *running = true;
        let topic = self.topic.clone();
        let url = format!("{}/{topic}/json", self.endpoint);
        if std::thread::Builder::new()
            .name("surface-push".into())
            .spawn(move || {
                let agent: ureq::Agent = ureq::Agent::config_builder()
                    .https_only(true)
                    .max_redirects(0)
                    .timeout_connect(Some(Duration::from_secs(10)))
                    .timeout_recv_response(Some(Duration::from_secs(15)))
                    .timeout_per_read(Some(Duration::from_secs(90)))
                    .build()
                    .into();
                let mut last = None;
                let mut registered = false;
                let mut delay = 1;
                loop {
                    let mut request = agent.get(&url);
                    if let Some(ref id) = last {
                        request = request.query("since", id);
                    }
                    if let Ok(secret) = std::env::var("SURFACE_NTFY_TOKEN") {
                        request = request.header("Authorization", format!("Bearer {secret}"));
                    }
                    if let Ok(mut response) = request.call() {
                        if response.status().is_success() {
                            let mut stream = BufReader::new(response.body_mut().as_reader());
                            loop {
                                let mut line = Vec::new();
                                if !matches!(
                                    (&mut stream).take(65537).read_until(b'\n', &mut line),
                                    Ok(1..=65536)
                                ) {
                                    break;
                                }
                                let Ok(value) = serde_json::from_slice::<Value>(&line) else {
                                    continue;
                                };
                                if value["event"] == "open" && value["topic"] == topic {
                                    if !registered {
                                        push::provide_token(push::DeviceToken::from_string(&topic));
                                    }
                                    registered = true;
                                    delay = 1;
                                } else if let Some(notice) = message(value, &topic) {
                                    last = Some(notice.id.clone());
                                    push::provide_notification(notice);
                                }
                            }
                        }
                    }
                    if !registered {
                        push::provide_registration_failure("Cannot subscribe to ntfy");
                    }
                    std::thread::sleep(Duration::from_secs(delay));
                    delay = (delay * 2).min(60);
                }
            })
            .is_err()
        {
            *running = false;
            drop(running);
            push::provide_registration_failure("Cannot start subscription");
        }
    }
}

#[test]
fn only_selected_topic() {
    let v = serde_json::json!({"event":"message","topic":"news","id":"abc","message":"ok"});
    assert!(message(v.clone(), "different").is_none());
    assert_eq!(message(v, "news").unwrap().id, "abc");
    assert!(!segment("bad?since=all"));
}
