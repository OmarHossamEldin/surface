use nsh_engine::EngineConfig;
use serde_json::json;
use std::sync::Arc;
use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

#[test]
fn component_api_decodes_arguments_and_preserves_native_editor_state() {
    let root = |calls: serde_json::Value, status: &str| {
        Node::from_json(&json!({
        "id":"root","type":"column","props":{"_surfaceCalls":calls},
        "children":[
            {"id":"editor","type":"nsh","props":{
                "component":"Editor", "componentRef":true, "attributes":{"defaultValue":"Original"},
                "class":"h-48", "events":[]
            }},
            {"id":"status","type":"text","props":{"text":status}}
        ]
    })).unwrap()
    };
    let call = |id: &str, arguments: serde_json::Value| {
        json!([
            {"id":id,"method":"Component.call","arguments":arguments}
        ])
    };
    let initial = root(call("get", json!(["editor", "value"])), "Waiting");
    let dispatcher = Dispatcher(Arc::new(move |event| {
        let result = event.value.unwrap();
        match result["id"].as_str().unwrap() {
            "get" => {
                assert_eq!(result["ok"], true, "{result}");
                assert_eq!(result["value"], "Original");
                Ok(root(
                    call("set", json!(["editor", "setValue", "Changed by PHP"])),
                    "Read",
                ))
            }
            "set" => {
                assert_eq!(result["ok"], true, "{result}");
                Ok(root(call("verify", json!(["editor", "value"])), "Set"))
            }
            "verify" => {
                assert_eq!(result["ok"], true, "{result}");
                assert_eq!(result["value"], "Changed by PHP");
                Ok(root(
                    call("invalid", json!(["editor", "setValue", 123])),
                    "Verified",
                ))
            }
            "invalid" => {
                assert_eq!(result["ok"], false, "{result}");
                Ok(root(json!([]), "API verified"))
            }
            _ => panic!("Unexpected response: {result}"),
        }
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_with_dispatcher(
        initial,
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("API verified").unwrap();
}
