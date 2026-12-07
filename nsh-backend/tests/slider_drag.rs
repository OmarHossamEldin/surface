//! Regression: a controlled Slider must survive a continuous drag.
//!
//! SurfacePHP re-renders the whole snapshot after every change event; a
//! slider rebuilt from scratch mid-drag loses its gesture state and stops
//! after the first movement. Stable per-node reactive rendering keeps the
//! same control instance across snapshot updates.

use std::sync::{Arc, Mutex};

use nsh_core::geometry::{Points, px, point};
use nsh_engine::EngineConfig;
use nsh_testing::{DragOptions, Headless};
use surface_nsh_backend::{Dispatcher, Node, SurfaceEvent, root_with_dispatcher};

fn slider_root(value: f64) -> Node {
    Node::from_json(&serde_json::json!({
        "id": "root", "type": "column", "props": {}, "children": [
            { "id": "vol", "type": "slider",
              "props": { "value": value, "min": 0.0, "max": 100.0, "step": 1.0 },
              "children": [] },
            { "id": "shown", "type": "text", "props": { "text": format!("Value {value}") }, "children": [] }
        ]
    }))
    .unwrap()
}

#[test]
fn controlled_slider_survives_continuous_drag() {
    let events = Arc::new(Mutex::new(Vec::new()));
    let log = events.clone();
    // Controlled: every change updates the snapshot's value, as SurfacePHP does.
    let current = Arc::new(Mutex::new(0.0f64));
    let cur = current.clone();
    let dispatcher = Dispatcher(Arc::new(move |event: SurfaceEvent| {
        if event.id == "vol" && event.name == "change" {
            let value = event.value.as_ref().and_then(|v| v.as_f64()).unwrap_or(0.0);
            log.lock().unwrap().push(value);
            *cur.lock().unwrap() = value;
            return Ok(slider_root(value));
        }
        let value = *cur.lock().unwrap();
        Ok(slider_root(value))
    }));

    let mut app = Headless::start(EngineConfig::new(root_with_dispatcher(
        slider_root(0.0),
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Value 0").unwrap();
    app.set_viewport(nsh_core::geometry::Size::new(px(400.0), px(300.0))).unwrap();

    // One continuous drag well past halfway; must end at ~80.
    app.drag("role:adjustable", point(px(320.0), px(0.0)), DragOptions::default())
        .unwrap();

    let value = *current.lock().unwrap();
    assert!(
        (value - 80.0).abs() <= 2.0,
        "continuous drag should reach ~80, got {value}; events: {:?}",
        events.lock().unwrap()
    );
    // And the drag must not have died after the first movement.
    assert!(
        events.lock().unwrap().len() >= 2,
        "drag lost after first movement: {:?}",
        events.lock().unwrap()
    );
}

#[test]
fn controlled_slider_keeps_dragging_across_many_moves() {
    // Manual two-phase drag: hold, move repeatedly, release. The first
    // movement must not cancel the gesture.
    let current = Arc::new(Mutex::new(0.0f64));
    let cur = current.clone();
    let dispatcher = Dispatcher(Arc::new(move |event: SurfaceEvent| {
        if event.id == "vol" && event.name == "change" {
            let value = event.value.as_ref().and_then(|v| v.as_f64()).unwrap_or(0.0);
            *cur.lock().unwrap() = value;
            return Ok(slider_root(value));
        }
        Ok(slider_root(*cur.lock().unwrap()))
    }));
    let mut app = Headless::start(EngineConfig::new(root_with_dispatcher(
        slider_root(0.0),
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Value 0").unwrap();
    app.set_viewport(nsh_core::geometry::Size::new(px(400.0), px(300.0))).unwrap();

    app.drag_and_hold("role:adjustable", point(px(160.0), px(0.0)), DragOptions::default())
        .unwrap();
    let _ = app.drag_and_hold("role:adjustable", point(px(160.0), px(0.0)), DragOptions::default());
    app.drop_held().unwrap();

    let value = *current.lock().unwrap();
    assert!(value > 5.0, "drag stuck after first movement, value={value}");
}

#[test]
fn generic_nsh_slider_preserves_controlled_drag() {
    fn root(value: f64) -> Node {
        Node::from_json(&serde_json::json!({
            "id": "root", "type": "column", "children": [
                {"id": "vol", "type": "nsh", "props": {
                    "component": "Slider", "events": ["change"],
                    "attributes": {"value": value, "min": 0.0, "max": 100.0,
                        "trackClass": "h-6 justify-center",
                        "indicatorClass": "h-1.5 bg-gray-500",
                        "thumbClass": "size-4 bg-blue-600"}
                }},
                {"id": "shown", "type": "text", "props": {"text": format!("Value {value}")}}
            ]
        })).unwrap()
    }
    let current = Arc::new(Mutex::new(0.0));
    let value = current.clone();
    let dispatcher = Dispatcher(Arc::new(move |event| {
        if event.id == "vol" && event.name == "change" {
            *value.lock().unwrap() = event.value.unwrap()["value"].as_f64().unwrap();
        }
        Ok(root(*value.lock().unwrap()))
    }));
    let mut app = Headless::start(EngineConfig::new(
        root_with_dispatcher(root(0.0), Some(dispatcher))
    )).unwrap();
    app.wait_for("Value 0").unwrap();
    app.set_viewport(nsh_core::geometry::Size::new(px(400.0), px(300.0))).unwrap();
    app.drag("role:adjustable", point(px(320.0), px(0.0)), DragOptions::default()).unwrap();
    assert!((*current.lock().unwrap() - 80.0).abs() < 3.0, "generic controlled slider lost its drag");
}

// Keep `Points` import meaningful for future selectors.
#[allow(dead_code)]
fn _p(x: f32) -> Points { px(x) }
