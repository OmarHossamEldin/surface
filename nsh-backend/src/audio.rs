//! Native audio sessions and short sounds, without a JS audio wrapper.
use nsh_core::{
    audio::{AudioEvent, PlayerSettings},
    element::{self as e, AudioPlayer, Sound},
};
use serde_json::{json, Value};
use std::{cell::RefCell, collections::HashMap, future::poll_fn, rc::Rc, time::Duration};

struct Player {
    player: AudioPlayer,
    waiting: bool,
}
#[derive(Default)]
struct State {
    next: u64,
    sounds: HashMap<String, Sound>,
    players: HashMap<String, Rc<RefCell<Player>>>,
}
#[derive(Default)]
struct AudioState(Rc<RefCell<State>>);

fn state() -> Rc<RefCell<State>> {
    e::global::<AudioState>().with_untracked(|state| state.0.clone())
}
fn name(args: &[Value], i: usize) -> Result<&str, String> {
    args.get(i)
        .and_then(Value::as_str)
        .ok_or_else(|| format!("Invalid audio argument {i}"))
}
fn number(args: &[Value], i: usize, default: f32) -> Result<f32, String> {
    match args.get(i) {
        None => Ok(default),
        Some(value) => value
            .as_f64()
            .map(|n| n as f32)
            .filter(|n| n.is_finite())
            .ok_or_else(|| format!("Invalid audio argument {i}")),
    }
}
fn settings(
    mut settings: PlayerSettings,
    options: Option<&Value>,
) -> Result<PlayerSettings, String> {
    if let Some(options) = options {
        let options = options
            .as_object()
            .ok_or("Audio settings must be an object")?;
        if let Some(value) = options.get("volume") {
            settings.volume = value
                .as_f64()
                .filter(|n| (0.0..=1.0).contains(n))
                .ok_or("Invalid volume")? as f32;
        }
        if let Some(value) = options.get("rate") {
            settings.rate = value
                .as_f64()
                .filter(|n| (0.5..=2.0).contains(n))
                .ok_or("Invalid playback rate")? as f32;
        }
        if let Some(value) = options.get("loop") {
            settings.looped = value.as_bool().ok_or("Invalid loop setting")?;
        }
    }
    Ok(settings)
}
fn event(value: AudioEvent) -> Value {
    let seconds = |duration: Duration| duration.as_secs_f64();
    match value {
        AudioEvent::Loaded {
            duration,
            bytes,
            truncated,
        } => {
            json!({"type":"loaded","duration":seconds(duration),"bytes":bytes,"truncated":truncated})
        }
        AudioEvent::Load { duration } => json!({"type":"load","duration":duration.map(seconds)}),
        AudioEvent::Playing => json!({"type":"playing"}),
        AudioEvent::Paused => json!({"type":"paused"}),
        AudioEvent::Progress { position, duration } => {
            json!({"type":"progress","position":seconds(position),"duration":duration.map(seconds)})
        }
        AudioEvent::Buffer { buffering } => json!({"type":"buffer","buffering":buffering}),
        AudioEvent::Ended => json!({"type":"ended"}),
        AudioEvent::Failed { error, message } => {
            json!({"type":"error","error":error.as_str(),"message":message})
        }
        _ => json!({"type":"unknown"}),
    }
}
fn source(value: &Value) -> Result<e::SoundSource, String> {
    match value {
        Value::String(url) => Ok(url.into()),
        _ => crate::nsh_bridge::decode_bytes(value)
            .map(Into::into)
            .ok_or_else(|| "Expected a sound URL, byte array or base64 object".into()),
    }
}

#[test]
fn sound_source_decodes_php_bytes() {
    for input in [json!({"base64":"AP8="}), json!([0, 255])] {
        let e::SoundSource::Bytes(data) = source(&input).unwrap() else {
            panic!("expected sound bytes for {input}");
        };
        // NSH compares ImageData by allocation identity.
        assert_eq!(data.bytes(), &[0, 255]);
    }
    assert!(source(&json!([256])).is_err());
    assert!(source(&json!({"base64":"!"})).is_err());
    assert_eq!(
        source(&json!("a.wav")).unwrap(),
        e::SoundSource::from("a.wav")
    );
}

pub(crate) async fn invoke(method: &str, args: &[Value]) -> Result<Value, String> {
    if method == "Sound.available" || method == "AudioPlayer.available" {
        return Ok(json!(e::audio_available().await));
    }
    let state = state();
    if method == "Sound.load" {
        let sound = e::load_sound(source(args.first().ok_or("Missing sound source")?)?)
            .await
            .map_err(|error| format!("{error:?}"))?;
        let duration = sound.duration().as_secs_f64();
        let mut state = state.borrow_mut();
        state.next += 1;
        let id = state.next.to_string();
        state.sounds.insert(id.clone(), sound);
        return Ok(json!({"id":id,"duration":duration}));
    }
    if method == "AudioPlayer.create" {
        let player = e::audio_player(name(args, 0)?, settings(Default::default(), args.get(1))?);
        let mut state = state.borrow_mut();
        state.next += 1;
        let id = state.next.to_string();
        state.players.insert(
            id.clone(),
            Rc::new(RefCell::new(Player {
                player,
                waiting: false,
            })),
        );
        return Ok(json!(id));
    }
    let id = name(args, 0)?;
    if method.starts_with("Sound.") {
        let sound = state
            .borrow()
            .sounds
            .get(id)
            .cloned()
            .ok_or("Unknown native sound")?;
        match method {
            "Sound.play" => sound.play(number(args, 1, 1.0)?, number(args, 2, 1.0)?),
            "Sound.stop" => sound.stop(),
            "Sound.duration" => return Ok(json!(sound.duration().as_secs_f64())),
            "Sound.dispose" => {
                state.borrow_mut().sounds.remove(id);
            }
            _ => return Err(format!("Unknown audio method '{method}'")),
        }
        return Ok(Value::Null);
    }
    let player = state
        .borrow()
        .players
        .get(id)
        .cloned()
        .ok_or("Unknown native audio player")?;
    match method {
        "AudioPlayer.play" => player.borrow().player.play(),
        "AudioPlayer.pause" => player.borrow().player.pause(),
        "AudioPlayer.preload" => player.borrow().player.preload(),
        "AudioPlayer.seek" => {
            let seconds = number(args, 1, 0.0)?;
            let position =
                Duration::try_from_secs_f32(seconds).map_err(|_| "Invalid seek position")?;
            player.borrow().player.seek(position);
        }
        "AudioPlayer.setSettings" => {
            let player = player.borrow();
            player
                .player
                .set_settings(settings(player.player.settings(), args.get(1))?);
        }
        "AudioPlayer.getSettings" => {
            let settings = player.borrow().player.settings();
            return Ok(
                json!({"volume":settings.volume,"rate":settings.rate,"loop":settings.looped}),
            );
        }
        "AudioPlayer.close" => {
            player.borrow().player.close();
            state.borrow_mut().players.remove(id);
        }
        "AudioPlayer.next" => {
            if player.borrow().waiting {
                return Err("An audio player read is already pending".into());
            }
            player.borrow_mut().waiting = true;
            struct Pending(Rc<RefCell<Player>>);
            impl Drop for Pending {
                fn drop(&mut self) {
                    self.0.borrow_mut().waiting = false;
                }
            }
            let _pending = Pending(player.clone());
            return Ok(poll_fn(|cx| player.borrow_mut().player.poll_next(cx))
                .await
                .map(event)
                .unwrap_or(Value::Null));
        }
        _ => return Err(format!("Unknown audio method '{method}'")),
    }
    Ok(Value::Null)
}
