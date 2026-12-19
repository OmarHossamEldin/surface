use serde_json::json;
use std::{hint::black_box, sync::Arc, time::Instant};
use surface_nsh_backend::Node;

fn snapshot() -> serde_json::Value {
    let children = (0..2000)
        .map(|i| json!({
            "id": format!("row{i}"), "type": "text",
            "props": {"text": format!("Line {i}")}, "children": []
        }))
        .collect::<Vec<_>>();
    json!({"root": {"id": "root", "type": "column", "children": children}})
}

#[test]
fn cloned_snapshots_share_descendants() {
    let root = Node::from_snapshot(&snapshot()).unwrap();
    let copy = root.clone();
    assert!(Arc::ptr_eq(&root.children, &copy.children));
    assert_eq!(copy.children[1999].text.as_deref(), Some("Line 1999"));
}

#[test]
#[ignore = "manual timing; run with --ignored --nocapture"]
fn decode_and_prepare_rows() {
    let data = snapshot();
    let mut samples = Vec::new();
    for _ in 0..31 {
        let start = Instant::now();
        let tree = Node::from_snapshot(&data).unwrap();
        let initial = black_box(tree.clone());
        let children = black_box(initial.children.to_vec());
        assert_eq!(children.len(), 2000);
        samples.push(start.elapsed());
    }
    samples.sort();
    println!("Median: {:?}", samples[15]);
}
