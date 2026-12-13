//! Isolate NSH's process-wide provider and event queue from other tests.
#![cfg(feature = "push")]

use nsh_engine::EngineConfig;
use nsh_extra::push;
use serde_json::json;
use std::sync::Arc;
use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

struct Provider;

impl push::PushProvider for Provider {
    fn register(&self) {
        push::provide_token(push::DeviceToken::from_string("fixture-token"));
    }
}

fn request(id: &str, method: &str) -> Node {
    Node::from_json(&json!({
        "id":"root", "type":"text", "props":{"text":"Waiting","_surfaceCalls":[
            {"id":id,"method":method,"arguments":[]}
        ]}
    }))
    .unwrap()
}

#[test]
fn registration_token_delivery_rotation_and_failure() {
    surface_nsh_backend::install_native_modules();
    push::set_provider(Some(Arc::new(Provider)));
    let dispatcher = Dispatcher(Arc::new(|event| {
        let reply = event.value.unwrap();
        let value = &reply["value"];
        assert_eq!(reply["ok"], true, "{reply}");
        Ok(match reply["id"].as_str().unwrap() {
            "register" => {
                assert_eq!(value, "fixture-token");
                request("registered", "Push.nextEvent")
            }
            "registered" => {
                assert_eq!(value, &json!({"type":"token","token":"fixture-token"}));
                push::provide_notification(push::RemoteNotification::new(
                    "message",
                    "inbox",
                    serde_json::from_value(json!({"count":3})).unwrap(),
                ));
                request("message", "Push.nextEvent")
            }
            "message" => {
                assert_eq!(
                    value,
                    &json!({
                        "type":"notification","id":"message","threadId":"inbox","payload":{"count":3}
                    })
                );
                push::provide_token(push::DeviceToken::from_string("replacement"));
                request("rotation", "Push.nextEvent")
            }
            "rotation" => {
                assert_eq!(value, &json!({"type":"token","token":"replacement"}));
                request("cached", "Push.token")
            }
            "cached" => {
                assert_eq!(value, "replacement");
                push::provide_registration_failure("offline");
                request("failure", "Push.nextEvent")
            }
            "failure" => {
                assert_eq!(value["type"], "registrationFailed");
                assert!(value["message"].as_str().unwrap().contains("offline"));
                Node::from_json(&json!({"id":"root","type":"text","props":{"text":"Complete"}}))
                    .unwrap()
            }
            _ => panic!("Unexpected result {reply}"),
        })
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_with_dispatcher(
        request("register", "Push.register"),
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Complete").unwrap();
    push::set_provider(None);
}
