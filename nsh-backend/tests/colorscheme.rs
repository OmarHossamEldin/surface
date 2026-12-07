use nsh_engine::EngineConfig;
use surface_nsh_backend::{Dispatcher, Node, SurfaceEvent, root_with_runtime};
use std::sync::{Arc, Mutex};

#[test]
fn dynamic_color_scheme_marker() {
    let scheme_log = Arc::new(Mutex::new(Vec::new()));
    let root = Node::from_json(&serde_json::json!({
        "id":"root","type":"view","props":{"_surfaceColorScheme":"dark"},"children":[]
    })).unwrap();
    let ret = Node::from_json(&serde_json::json!({
        "id":"root","type":"view","props":{"_surfaceColorScheme":"light"},"children":[{"id":"t","type":"text","props":{"text":"hi"},"children":[]}]
    })).unwrap();
    let log = scheme_log.clone();
    let dispatcher = Dispatcher(Arc::new(move |e: SurfaceEvent| {
        log.lock().unwrap().push(e.name);
        Ok(ret.clone())
    }));
    let r = root_with_runtime(root, dispatcher, None);
    let mut app = nsh_testing::Headless::start(EngineConfig::new(r)).unwrap();
    app.wait_for("hi").unwrap();
    app.press("hi").ok(); // no-op, triggers dispatch attempt
    let _ = app.wait_for("hi");
}
