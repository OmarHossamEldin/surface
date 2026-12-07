use nsh_engine::EngineConfig;
use nsh_testing::Headless;
use serde_json::json;
use std::sync::{
    atomic::{AtomicUsize, Ordering},
    Arc,
};
use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

#[test]
fn renderer_subtree_receives_events_and_refreshes_without_replacing_app() {
    let initial = Node::from_json(&json!({
        "id":"markdown", "type":"nsh", "props": {
            "component":"TextView", "attributes":{"markdown":"```text\nhello\n```"},
            "renderers":["renderCodeBlock"], "events":[]
        }
    }))
    .unwrap();
    let tree = initial.clone();
    let count = Arc::new(AtomicUsize::new(0));
    let releases = Arc::new(AtomicUsize::new(0));
    let calls = count.clone();
    let released = releases.clone();
    let dispatcher = Dispatcher(Arc::new(move |event| match event.name {
        "__nsh_render" => {
            assert_eq!(event.id, "markdown");
            let args = event.value.unwrap();
            assert_eq!(args["renderer"], "renderCodeBlock");
            assert!(args["data"].is_object());
            Ok(Node::from_json(&json!({
                    "id": format!("@nsh:{}:action", args["instance"].as_str().unwrap()),
                    "type":"button", "props":{"text":format!("Rendered {}", calls.load(Ordering::Relaxed))}
                })).unwrap())
        }
        "__nsh_release" => {
            released.fetch_add(1, Ordering::Relaxed);
            Ok(Node::default())
        }
        "click" => {
            assert!(event.id.starts_with("@nsh:"));
            let previous = calls.fetch_add(1, Ordering::Relaxed);
            if previous == 1 {
                Ok(
                    Node::from_json(&json!({"id":"done","type":"text","props":{"text":"Done"}}))
                        .unwrap(),
                )
            } else {
                Ok(tree.clone())
            }
        }
        other => panic!("Unexpected event {other}"),
    }));
    let mut app = Headless::start(EngineConfig::new(root_with_dispatcher(
        initial,
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Rendered 0").unwrap();
    app.press("Rendered 0").unwrap();
    app.wait_for("Rendered 1").unwrap();
    app.press("Rendered 1").unwrap();
    app.wait_for("Done").unwrap();
    assert_eq!(count.load(Ordering::Relaxed), 2);
    assert!(releases.load(Ordering::Relaxed) > 0);
}
