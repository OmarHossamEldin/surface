use std::sync::Arc;
use nsh_engine::EngineConfig;
use nsh_testing::Headless;
use serde_json::json;
use surface_nsh_backend::{Dispatcher, Node, root_with_dispatcher};

#[test]
fn list_scrolls_to_an_unmounted_row_using_native_ref() {
    let rows: Vec<_> = (0..1000).map(|index| json!({
        "id": format!("row-{index}"), "type": "text",
        "props": {"text": format!("Row {index}"), "class":"h-10"}
    })).collect();
    let initial = Node::from_json(&json!({
        "id":"root", "type":"column", "children":[
            {"id":"jump", "type":"button", "props":{"text":"Jump"}},
            {"id":"list", "type":"nsh", "props":{"component":"List",
                "attributes":{"estimatedItemSize":40}, "class":"h-48", "events":[]},
                "children":rows}
        ]
    })).unwrap();
    let tree = initial.clone();
    let dispatcher = Dispatcher(Arc::new(move |event| {
        let mut tree = tree.clone();
        if event.id == "jump" {
            tree.props.insert("_surfaceCalls".into(), json!([
                {"id":"jump-call", "method":"Element.scrollToIndex",
                    "arguments":["list", 900, 0.0, 0.0, false]}
            ]));
        } else if event.name == "__service_result" {
            assert_eq!(event.value.unwrap()["ok"], true);
        }
        Ok(tree)
    }));
    let mut app = Headless::start(EngineConfig::new(root_with_dispatcher(initial, Some(dispatcher)))).unwrap();
    app.wait_for("Row 0").unwrap();
    app.press("Jump").unwrap();
    app.wait_for("Row 900").unwrap();
}
