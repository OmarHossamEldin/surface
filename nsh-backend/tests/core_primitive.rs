use nsh_engine::EngineConfig;
use surface_nsh_backend::{Node, component_names, root_from_node};

#[test]
fn nsh_scroll_core_primitive() {
    let node = Node::from_json(&serde_json::json!({
        "id":"root","type":"nsh","props":{"component":"Scroll","attributes":{},"class":""},
        "children":[{"id":"t","type":"text","props":{"text":"SCROLLED"},"children":[]}]
    })).unwrap();
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_from_node(node))).unwrap();
    app.wait_for("text:/SCROLLED/").unwrap();
}

#[test]
fn nsh_view_text_core_primitives() {
    let node = Node::from_json(&serde_json::json!({
        "id":"root","type":"nsh","props":{"component":"View","attributes":{},"class":""},
        "children":[{"id":"t","type":"nsh","props":{"component":"Text","attributes":{"text":"CORETXT"},"class":""},"children":[]}]
    })).unwrap();
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_from_node(node))).unwrap();
    app.wait_for("text:/CORETXT/").unwrap();
}

#[test]
fn component_names_includes_primitives_and_plot() {
    let n = component_names();
    for name in ["View","Text","Input","Scroll","Svg","WebView","Video","Image","NavPage","NavStack","Dialog","Overlay","Window","Plot","Line","Bar","Pie","Treemap","EmojiPicker"] {
        assert!(n.contains(&name), "missing {name}");
    }
    for name in ["Screen", "Stack", "Modal", "VirtualList"] {
        assert!(!n.contains(&name), "obsolete component {name}");
    }
}
