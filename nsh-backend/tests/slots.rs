use nsh_engine::EngineConfig;
use surface_nsh_backend::{Node, root_from_node};

#[test]
fn named_slot_filled_from_child_marker() {
    let node = Node::from_json(&serde_json::json!({
        "id":"c","type":"nsh","props":{"component":"Checkbox","attributes":{"checked":true},"class":""},
        "children":[
            {"id":"i","type":"text","props":{"text":"IND","slot":"indicator"},"children":[]},
            {"id":"l","type":"text","props":{"text":"LBL"},"children":[]}
        ]
    })).unwrap();
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_from_node(node))).unwrap();
    app.wait_for("text:/IND/").unwrap();
    app.wait_for("text:/LBL/").unwrap();
}
