//! Exercise the JSON bridge against NSH's recording speaker, without an audio device.
use nsh_engine::EngineConfig;
use serde_json::{json, Value};
use std::sync::{Arc, Mutex};
use surface_nsh_backend::{root_with_dispatcher, Dispatcher, Node};

fn request(method: &str, args: Value) -> Node {
    Node::from_json(&json!({
        "id":"root","type":"text","props":{"text":method,
            "_surfaceCalls":[{"id":method,"method":method,"arguments":args}]}
    }))
    .unwrap()
}

#[test]
fn audio_services_reach_the_recording_speaker() {
    // Eight mono samples at 8 kHz, one millisecond.
    let wav = "UklGRiwAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQgAAACAgICAgICAgA==";
    let handle = Mutex::new(Value::Null);
    let dispatcher = Dispatcher(Arc::new(move |event| {
        let result = event.value.unwrap();
        assert_eq!(result["ok"], true, "{result}");
        let value = &result["value"];
        let mut id = handle.lock().unwrap();
        Ok(match result["id"].as_str().unwrap() {
            "Sound.available" => {
                assert_eq!(value, true);
                request("Sound.load", json!([{"base64":wav}]))
            }
            "Sound.load" => {
                *id = value["id"].clone();
                request("Sound.duration", json!([*id]))
            }
            "Sound.duration" => {
                assert_eq!(value, &json!(0.001));
                request("Sound.play", json!([*id, 0.5, 1.25]))
            }
            "Sound.play" => request("Sound.stop", json!([*id])),
            "Sound.stop" => request("Sound.dispose", json!([*id])),
            "Sound.dispose" => request("AudioPlayer.available", json!([])),
            "AudioPlayer.available" => {
                assert_eq!(value, true);
                request("AudioPlayer.create", json!(["track.wav"]))
            }
            "AudioPlayer.create" => {
                *id = value.clone();
                request("AudioPlayer.preload", json!([*id]))
            }
            "AudioPlayer.preload" => request("AudioPlayer.next", json!([*id])),
            "AudioPlayer.next" => {
                assert_eq!(value["type"], "load");
                request("AudioPlayer.play", json!([*id]))
            }
            "AudioPlayer.play" => request("AudioPlayer.seek", json!([*id, 2])),
            "AudioPlayer.seek" => request(
                "AudioPlayer.setSettings",
                json!([*id, {"volume":0.25,"rate":1.5,"loop":true}]),
            ),
            "AudioPlayer.setSettings" => request("AudioPlayer.getSettings", json!([*id])),
            "AudioPlayer.getSettings" => {
                assert_eq!(value, &json!({"volume":0.25,"rate":1.5,"loop":true}));
                request("AudioPlayer.pause", json!([*id]))
            }
            "AudioPlayer.pause" => request("AudioPlayer.close", json!([*id])),
            "AudioPlayer.close" => Node::from_json(
                &json!({"id":"root","type":"text","props":{"text":"Audio verified"}}),
            )
            .unwrap(),
            _ => panic!("Unexpected audio response: {result}"),
        })
    }));
    let mut app = nsh_testing::Headless::start(EngineConfig::new(root_with_dispatcher(
        request("Sound.available", json!([])),
        Some(dispatcher),
    )))
    .unwrap();
    app.wait_for("Audio verified").unwrap();
    let calls = app.audio_calls();
    for expected in [
        "load", "play", "stop", "open", "preload", "resume", "seek", "set", "pause", "close",
    ] {
        assert!(
            calls.iter().any(|call| call.command == expected),
            "Missing {expected}: {calls:?}"
        );
    }
    let play = calls.iter().find(|call| call.command == "play").unwrap();
    assert_eq!((play.volume, play.rate), (Some(0.5), Some(1.25)));
}
