use nsh_engine::EngineConfig;
use serde_json::json;
use std::sync::{Arc, Mutex};
use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

#[test]
fn official_module_availability_is_forwarded_to_php() {
    let methods = [
        "Camera.available",
        "Location.available",
        "Photos.access",
        "Push.available",
        "Share.available",
        "Speech.available",
    ];
    let calls: Vec<_> = methods
        .iter()
        .map(|method| {
            json!({
                "id":method, "method":method, "arguments":[]
            })
        })
        .collect();
    let initial = Node::from_json(&json!({
        "id":"root", "type":"text", "props":{"text":"Waiting","_surfaceCalls":calls}
    }))
    .unwrap();
    let replies = Arc::new(Mutex::new(std::collections::HashSet::new()));
    let results = replies.clone();
    let dispatcher = Dispatcher(Arc::new(move |event| {
        assert_eq!(event.name, "__service_result");
        let result = event.value.unwrap();
        assert_eq!(result["ok"], true, "{result}");
        let id = result["id"].as_str().unwrap();
        if id == "Photos.access" {
            assert!(result["value"].is_string());
        } else {
            assert!(result["value"].is_boolean());
        }
        let mut results = results.lock().unwrap();
        assert!(results.insert(id.to_owned()), "Duplicate result: {id}");
        Ok(Node::from_json(&json!({
            "id":"root", "type":"text",
            "props":{"text":if results.len() == methods.len() { "Modules answered" } else { "Waiting" }}
        })).unwrap())
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_with_dispatcher(
        initial,
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Modules answered").unwrap();
    assert_eq!(replies.lock().unwrap().len(), methods.len());
}

#[test]
fn push_event_queued_before_php_subscription_is_delivered() {
    surface_nsh_backend::install_native_modules();
    nsh_extra::push::provide_token(nsh_extra::push::DeviceToken::from_string("test-token"));
    let initial = Node::from_json(&json!({
        "id":"root", "type":"text", "props":{"text":"Waiting", "_surfaceCalls":[
            {"id":"push", "method":"Push.nextEvent", "arguments":[]}
        ]}
    }))
    .unwrap();
    let dispatcher = Dispatcher(Arc::new(move |event| {
        let result = event.value.unwrap();
        assert_eq!(result["ok"], true, "{result}");
        assert_eq!(result["value"]["type"], "token");
        assert_eq!(result["value"]["token"], "test-token");
        Ok(
            Node::from_json(&json!({"id":"root","type":"text","props":{"text":"Push delivered"}}))
                .unwrap(),
        )
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_with_dispatcher(
        initial,
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Push delivered").unwrap();
}
