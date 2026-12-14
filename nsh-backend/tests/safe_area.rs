use nsh_core::geometry::{px, Size};
use nsh_core::platform::Os;
use nsh_engine::EngineConfig;
use nsh_testing::Headless;
use surface_nsh_backend::root_from_snapshot;

#[test]
fn accessible_controls_reach_the_native_tree() {
    let mut app = Headless::start(EngineConfig::new(root_from_snapshot(&serde_json::json!({
        "root":{"id":"check","type":"nsh","props":{"component":"View","class":"w-20 h-20",
            "attributes":{"accessible":true,"accessibilityLabel":"Updates",
                "accessibilityState":{"checked":"mixed","busy":false,"expanded":true},
                "accessibilityRole":"checkbox","accessibilityLiveRegion":"polite"}}}
    }))))
    .unwrap();
    app.wait_for("role:checkbox").unwrap();
}

#[test]
fn page_can_intercept_native_back() {
    use std::sync::{Arc, Mutex};
    use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

    let root = Node::from_json(&serde_json::json!({
        "id":"stack","type":"nsh","props":{"component":"NavStack","class":"flex-1 w-full"},"children":[
            {"id":"home","type":"nsh","props":{"component":"NavPage","attributes":{"title":"Home"}}},
            {"id":"edit","type":"nsh","props":{"component":"NavPage","attributes":{
                "title":"Edit","popOnBack":false,"supportedOrientations":["portrait"],
                "statusBar":{"foreground":"light","hidden":false}
            }},"children":[{"id":"draft","type":"text","props":{"text":"Draft"}}]}
        ]
    })).unwrap();
    let log = Arc::new(Mutex::new(Vec::new()));
    let events = log.clone();
    let reply = root.clone();
    let dispatcher = Dispatcher(Arc::new(move |event| {
        events.lock().unwrap().push((event.id, event.name));
        Ok(reply.clone())
    }));
    let mut config = EngineConfig::new(root_with_dispatcher(root, Some(dispatcher)));
    config.environment.os = Os::Android;
    let mut app = Headless::start(config).unwrap();
    app.wait_for("Draft").unwrap();
    app.back().unwrap();
    app.wait_for("Draft").unwrap();
    assert_eq!(*log.lock().unwrap(), [("edit".to_owned(), "backPress")]);
}

#[test]
fn keyboard_replaces_bottom_inset_and_screen_events_do_not_loop() {
    use std::sync::{Arc, Mutex};
    use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

    let root = Node::from_snapshot(&serde_json::json!({
        "watchScreen": true, "avoidKeyboard": true,
        "root":{"id":"input","type":"button","props":{"text":"Tap","class":"flex-1 w-full"}}
    }))
    .unwrap();
    let log = Arc::new(Mutex::new(Vec::new()));
    let events = log.clone();
    let reply = root.clone();
    let dispatcher = Dispatcher(Arc::new(move |event| {
        if event.name == "__screen" {
            events.lock().unwrap().push(event.value.unwrap());
        }
        Ok(reply.clone())
    }));
    let mut config = EngineConfig::new(root_with_dispatcher(root, Some(dispatcher)));
    config.environment.os = Os::Ios;
    config.viewport = Size::new(px(390.0), px(844.0));
    config.environment.safe_area.bottom = px(34.0);
    let mut app = Headless::start(config).unwrap();
    app.wait_for("Tap").unwrap();
    let height = |app: &Headless| {
        app.screen()
            .layout("role:button")
            .unwrap()
            .unwrap()
            .bounds
            .size
            .height
    };
    assert_eq!(height(&app), px(810.0));
    let before = log.lock().unwrap().len();
    assert!(before > 0);
    app.set_environment("keyboard opens", |env| env.keyboard_height = px(290.0))
        .unwrap();
    app.press("Tap").unwrap();
    assert_eq!(height(&app), px(554.0));
    assert_eq!(log.lock().unwrap().len(), before + 1);
    assert_eq!(log.lock().unwrap().last().unwrap()["keyboardHeight"], 290.0);
    app.set_environment("keyboard closes", |env| env.keyboard_height = px(0.0))
        .unwrap();
    assert_eq!(height(&app), px(810.0));
}

#[test]
fn auto_scale_preserves_visible_content_size_across_rotation() {
    let mut config = EngineConfig::new(root_from_snapshot(&serde_json::json!({
        "autoScale": true,
        "root":{"id":"tap","type":"button","props":{"text":"Tap","class":"flex-1 w-full"}}
    })));
    config.environment.os = Os::Android;
    config.viewport = Size::new(px(312.0), px(660.0));
    config.environment.safe_area.top = px(20.0);
    let mut app = Headless::start(config).unwrap();
    app.wait_for("Tap").unwrap();
    let bounds = |app: &Headless| app.screen().layout("role:button").unwrap().unwrap().bounds;
    let small = bounds(&app);
    assert_eq!(small.origin.y, px(20.0));
    assert_eq!(small.size.width, px(390.0));
    assert_eq!(small.size.height, px(800.0));
    app.set_viewport(Size::new(px(650.0), px(332.0))).unwrap();
    let large = bounds(&app);
    assert_eq!(large.origin.y, px(20.0));
    assert!((large.size.width.0 - 500.0).abs() < 0.01);
    assert!((large.size.height.0 - 240.0).abs() < 0.01);
}

#[test]
fn mobile_insets_follow_rotation_and_respect_opt_out() {
    for (os, enabled) in [
        (Os::Ios, true),
        (Os::Android, true),
        (Os::Ios, false),
        (Os::Linux, true),
    ] {
        let mut snapshot = serde_json::json!({
            "root": {"id":"tap", "type":"button", "props":{"text":"Tap", "class":"flex-1 w-full"}, "children":[]}
        });
        if !enabled {
            snapshot["safeArea"] = false.into();
        }
        let mut config = EngineConfig::new(root_from_snapshot(&snapshot));
        config.environment.os = os;
        config.viewport = Size::new(px(390.0), px(844.0));
        config.environment.safe_area.top = px(59.0);
        config.environment.safe_area.bottom = px(34.0);
        let mut app = Headless::start(config).unwrap();
        app.wait_for("Tap").unwrap();
        let padded = enabled && os != Os::Linux;
        let bounds = |app: &Headless| app.screen().layout("role:button").unwrap().unwrap().bounds;
        let portrait = bounds(&app);
        assert_eq!(
            portrait.origin.y,
            px(if padded { 59.0 } else { 0.0 }),
            "{os:?}"
        );
        assert_eq!(portrait.size.height, px(if padded { 751.0 } else { 844.0 }));
        app.set_viewport(Size::new(px(844.0), px(390.0))).unwrap();
        app.set_environment("landscape", |env| {
            env.safe_area.top = px(0.0);
            env.safe_area.left = px(44.0);
            env.safe_area.right = px(40.0);
            env.safe_area.bottom = px(21.0);
        })
        .unwrap();
        let landscape = bounds(&app);
        assert_eq!(landscape.origin.x, px(if padded { 44.0 } else { 0.0 }));
        assert_eq!(landscape.origin.y, px(0.0));
        assert_eq!(landscape.size.width, px(if padded { 760.0 } else { 844.0 }));
        assert_eq!(
            landscape.size.height,
            px(if padded { 369.0 } else { 390.0 })
        );
    }
}
