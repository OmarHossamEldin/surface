use nsh_core::prelude::*;
use nsh_engine::EngineConfig;

#[test]
fn renders_snapshot_from_surfacephp() {
    // Snapshot produced by SurfacePHP App::snapshot().
    let json = r#"{"version":1,"window":{"title":"SurfacePHP","width":1024,"height":768},"root":{"id":"root","type":"column","props":{"spacing":0,"padding":0},"children":[{"id":"t","type":"text","props":{"text":"Hi from PHP"},"children":[]},{"id":"r","type":"row","props":{"spacing":0,"padding":0},"children":[{"id":"b","type":"button","props":{"text":"Go"},"children":[]}]}]}}"#;
    let snapshot: serde_json::Value = serde_json::from_str(json).unwrap();
    let mut app = nsh_testing::Headless::start(EngineConfig::new(
        surface_nsh_backend::root_from_snapshot(&snapshot))).unwrap();
    app.wait_for("Hi from PHP").unwrap();
    app.wait_for("Go").unwrap();
}
