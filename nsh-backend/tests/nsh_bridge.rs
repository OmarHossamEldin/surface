use nsh_engine::EngineConfig;
use surface_nsh_backend::{Node, component_names, root_from_node};

#[test]
fn nsh_unknown_component_errors_visibly() {
    let node = Node::from_json(&serde_json::json!({
        "id": "x", "type": "nsh",
        "props": { "component": "NoSuchThing", "attributes": {} },
        "children": []
    })).unwrap();
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_from_node(node))).unwrap();
    app.wait_for("text:/NoSuchThing/").unwrap();
}

#[test]
fn nsh_button_renders_and_forwards_events() {
    use std::sync::{Arc, Mutex};
    use surface_nsh_backend::{Dispatcher, SurfaceEvent, root_with_dispatcher};

    let events = Arc::new(Mutex::new(Vec::new()));
    let ev2 = events.clone();
    let node = Node::from_json(&serde_json::json!({
        "id": "b", "type": "nsh",
        "props": { "component": "Button", "attributes": {}, "class": "bg-blue-600", "events": ["press"] },
        "children": [{ "id": "t", "type": "text", "props": {"text": "Go"}, "children": [] }]
    })).unwrap();
    let ret = node.clone();
    let dispatcher = Dispatcher(Arc::new(move |e: SurfaceEvent| {
        ev2.lock().unwrap().push((e.id.clone(), e.name));
        Ok(ret.clone())
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(
        root_with_dispatcher(node.clone(), Some(dispatcher)))).unwrap();
    app.wait_for("Go").unwrap();
    app.press("Go").unwrap();
    app.wait_for("Go").unwrap();
    let evs = events.lock().unwrap();
    assert!(evs.iter().any(|(id, name)| id == "b" && *name == "press"), "events: {evs:?}");
    // pressDown/pressUp suppressed because only `press` subscribed.
    assert!(!evs.iter().any(|(_, name)| *name == "pressDown"), "events: {evs:?}");
}

#[test]
fn nsh_switch_generic_attributes() {
    let node = Node::from_json(&serde_json::json!({
        "id": "s", "type": "nsh",
        "props": { "component": "Switch", "attributes": { "checked": true }, "class": "", "children": [] },
        "children": []
    })).unwrap();
    let _app = nsh_testing::Headless::start(EngineConfig::new(root_from_node(node))).unwrap();
}

#[test]
fn registry_has_base_components() {
    let names = component_names();
    assert!(names.contains(&"Button"));
    assert!(names.contains(&"Switch"));
    assert!(names.contains(&"Progress"));
    assert!(names.contains(&"Slider"));
    assert!(names.contains(&"Checkbox"));
    assert!(names.contains(&"Table"));
    assert!(names.len() >= 70, "{}", names.len());
}
