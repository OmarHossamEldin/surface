use nsh_core::prelude::*;
use nsh_engine::EngineConfig;
use surface_nsh_backend::{Node, root_from_node, root_from_snapshot};

fn engine_root(r: nsh_core::element::Root) -> nsh_core::element::Root { r }

#[test]
fn renders_surfacephp_snapshot_headless() {
    let snapshot = serde_json::json!({
        "version": 1,
        "root": {
            "id": "root",
            "type": "view",
            "properties": { "class": "flex flex-col gap-4 p-4" },
            "children": [
                { "id": "title", "type": "text", "properties": { "class": "text-xl font-bold" }, "text": "Hello SurfacePHP", "children": [] },
                { "id": "btn", "type": "button", "properties": { "class": "bg-blue-600 text-white px-4 py-2" }, "children": [
                    { "id": "btn-label", "type": "text", "properties": {}, "text": "Press", "children": [] }
                ] }
            ]
        }
    });

    let root = root_from_snapshot(&snapshot);
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root)).unwrap();
    app.wait_for("Hello SurfacePHP").unwrap();
    app.wait_for("Press").unwrap();
}

#[test]
fn renders_node_tree() {
    let node = Node::from_json(&serde_json::json!({
        "id": "r", "type": "view", "properties": {}, "children": [
            {"id": "t", "type": "text", "properties": {}, "text": "abc", "children": []}
        ]
    })).unwrap();
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_from_node(node))).unwrap();
    app.wait_for("abc").unwrap();
}

#[test]
fn keeps_engine_root() {
    let r = root_from_node(Node::default());
    let _ = engine_root(r);
}


#[test]
fn renders_real_surfacephp_snapshot() {
    // Shape produced by SurfacePHP App::snapshot().
    let snapshot = serde_json::json!({
        "version": 1,
        "root": {
            "id": "root", "type": "column", "props": {}, "children": [
                {"id": "t", "type": "text", "props": {"text": "SurfacePHP on NSH"}, "children": []},
                {"id": "row", "type": "row", "props": {}, "children": [
                    {"id": "b", "type": "button", "props": {"label": "OK"}, "children": []}
                ]}
            ]
        }
    });
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_from_snapshot(&snapshot))).unwrap();
    app.wait_for("SurfacePHP on NSH").unwrap();
}

#[test]
fn dispatch_updates_counter() {
    use std::sync::{Arc, atomic::{AtomicUsize, Ordering}};
    use surface_nsh_backend::{Dispatcher, root_with_dispatcher};

    fn counter(count: usize) -> Node {
        Node::from_json(&serde_json::json!({
            "id": "counter", "type": "column", "children": [
                {"id": "count", "type": "text", "props": {"text": format!("Count: {count}")}},
                {"id": "increment", "type": "button", "props": {"text": "Increment"}}
            ]
        })).unwrap()
    }
    let count = AtomicUsize::new(0);
    let dispatcher = Dispatcher(Arc::new(move |event| {
        assert_eq!(event.id, "increment");
        assert_eq!(event.name, "click");
        Ok(counter(count.fetch_add(1, Ordering::Relaxed) + 1))
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(
        root_with_dispatcher(counter(0), Some(dispatcher))
    )).unwrap();
    app.wait_for("Count: 0").unwrap();
    app.press("Increment").unwrap();
    app.wait_for("Count: 1").unwrap();
    app.press("Increment").unwrap();
    app.wait_for("Count: 2").unwrap();
}
