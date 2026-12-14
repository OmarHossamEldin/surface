use crate::{EventSink, Node, SurfaceEvent};
use nsh_core::{element as e, platform::Os, prelude::SharedString};
use serde_json::{json, Value};

pub fn mobile() -> bool {
    matches!(e::os(), Os::Ios | Os::Android)
}

fn validate(method: &str, args: &[Value]) -> Result<(), String> {
    let valid = match (method, args) {
        ("Screen.brightness", [level]) => {
            level.is_null() || level.as_f64().is_some_and(|n| (0.0..=1.0).contains(&n))
        }
        ("Screen.pictureInPicture", [w, h]) => {
            let (w, h) = (
                w.as_u64().unwrap_or_default(),
                h.as_u64().unwrap_or_default(),
            );
            (1..=16384).contains(&w) && (1..=16384).contains(&h) && w.max(h) * 100 <= w.min(h) * 239
        }
        ("Screen.gestureExclusion", [Value::Array(areas)]) => {
            areas.len() <= 32
                && areas.iter().all(|area| {
                    ["x", "y", "width", "height"].iter().all(|&key| {
                        area[key].as_f64().is_some_and(|n| {
                            (0.0..=65536.0).contains(&n) && (n > 0.0 || matches!(key, "x" | "y"))
                        })
                    })
                })
        }
        (
            "Screen.keepAwake"
            | "Screen.navigationBar"
            | "Screen.immersive"
            | "Screen.privacyShield"
            | "Screen.homeIndicatorAutoHidden"
            | "Screen.preventScreenshots",
            [Value::Bool(_)],
        ) => true,
        _ => false,
    };
    valid
        .then_some(())
        .ok_or_else(|| format!("Invalid arguments for {method}"))
}

pub async fn configure(method: &str, args: &[Value]) -> Result<(), String> {
    validate(method, args)?;
    #[cfg(target_os = "android")]
    {
        use std::ffi::CString;
        let operation = CString::new(&method[7..]).map_err(|e| e.to_string())?;
        let payload = CString::new(json!(args).to_string()).map_err(|e| e.to_string())?;
        e::run_on_main_thread(move || crate::android::command(&operation, &payload))
            .await
            .map_err(|error| format!("{error:?}"))?
    }
    #[cfg(not(target_os = "android"))]
    {
        #[cfg(target_os = "ios")]
        {
            extern "C" {
                fn surface_ios_keep_awake(enabled: bool);
                fn surface_ios_brightness(level: f64) -> bool;
                fn surface_ios_indicator(hidden: bool) -> bool;
                fn surface_ios_privacy(enabled: bool) -> bool;
            }
            let enabled = args[0] == true;
            let level = args[0].as_f64().unwrap_or(-1.0);
            let operation = method.to_owned();
            let applied = e::run_on_main_thread(move || unsafe {
                match operation.as_str() {
                    "Screen.keepAwake" => {
                        surface_ios_keep_awake(enabled);
                        true
                    }
                    "Screen.brightness" => surface_ios_brightness(level),
                    "Screen.homeIndicatorAutoHidden" => surface_ios_indicator(enabled),
                    "Screen.privacyShield" => surface_ios_privacy(enabled),
                    _ => false,
                }
            })
            .await
            .map_err(|error| format!("{error:?}"))?;
            if applied {
                return Ok(());
            }
        }
        Err(format!("{method} unavailable on this platform"))
    }
}

pub fn padding(snap: e::ReadSignal<Node>) -> Option<SharedString> {
    let (safe, avoid) = snap.with(|node| {
        (
            !node.props.contains_key("_surfaceSafeArea"),
            node.props.contains_key("_surfaceAvoidKeyboard"),
        )
    });
    // The keyboard and the home indicator overlap; never add their heights.
    let keyboard = if avoid { e::keyboard_height().0 } else { 0.0 };
    let bottom = if safe { e::safe_area().bottom.0 } else { 0.0 };
    let edges = "pt-[env(safe-area-inset-top)] pr-[env(safe-area-inset-right)] pl-[env(safe-area-inset-left)]";
    if keyboard > bottom {
        Some(format!("{} pb-[{keyboard}px]", if safe { edges } else { "" }).into())
    } else {
        safe.then(|| "pt-[env(safe-area-inset-top)] pr-[env(safe-area-inset-right)] pb-[env(safe-area-inset-bottom)] pl-[env(safe-area-inset-left)]".into())
    }
}

#[cfg(any(target_os = "android", test))]
fn folding_features(raw: &[i32], density: f32, regions: &mut Vec<Value>) -> Vec<Value> {
    let mut features = Vec::new();
    for chunk in raw.chunks_exact(6) {
        let [kind, state, x, y, width, height] = *chunk.first_chunk::<6>().unwrap();
        let hinge = kind == 2;
        let separating = hinge || state == 2;
        let mut bounds = json!({
            "x": x as f32 / density, "y": y as f32 / density,
            "width": width as f32 / density, "height": height as f32 / density
        });
        if separating {
            let mut region = bounds.clone();
            region["kind"] = if width > 0 && height > 0 {
                "occlusion"
            } else {
                "division"
            }
            .into();
            regions.push(region);
        }
        bounds["type"] = if hinge { "hinge" } else { "fold" }.into();
        bounds["state"] = if state == 2 { "halfOpened" } else { "flat" }.into();
        bounds["separating"] = separating.into();
        features.push(bounds);
    }
    features
}

pub fn dimensions() -> Value {
    let window = e::window();
    let insets = e::safe_area();
    let regions: Vec<_> = e::reserved_regions()
        .iter()
        .map(|r| {
            json!({
                "kind": r.kind.name(), "x": r.bounds.origin.x.0, "y": r.bounds.origin.y.0,
                "width": r.bounds.size.width.0, "height": r.bounds.size.height.0
            })
        })
        .collect();
    #[cfg(target_os = "android")]
    let (regions, features, multi, pip) = {
        let state = crate::android::window();
        let mut regions = regions;
        let features = folding_features(&state.folds, e::pixel_ratio(), &mut regions);
        (regions, features, state.multi, state.pip)
    };
    #[cfg(not(target_os = "android"))]
    let (features, multi, pip) = (Vec::<Value>::new(), false, false);
    json!({
        "width": window.width.0, "height": window.height.0,
        "scale": e::pixel_ratio(), "fontScale": e::font_scale(),
        "safeArea": {"top": insets.top.0, "right": insets.right.0,
            "bottom": insets.bottom.0, "left": insets.left.0},
        "reservedRegions": regions,
        "foldingFeatures": features,
        "tablet": e::idiom() == nsh_core::platform::Idiom::Pad,
        "multiWindow": multi, "pictureInPicture": pip,
        "horizontalSizeClass": e::horizontal_size_class().name(),
        "verticalSizeClass": e::vertical_size_class().name(),
        "keyboardHeight": e::keyboard_height().0, "keyboardDuration": e::keyboard_duration(),
        "lifecycle": e::lifecycle().name(), "dark": e::dark(), "rtl": e::layout_rtl(),
        "screenReader": e::screen_reader(), "reduceMotion": e::reduce_motion()
    })
}

#[test]
fn command_boundary_rejects_invalid_native_arguments() {
    assert!(validate("Screen.pictureInPicture", &[json!(16), json!(9)]).is_ok());
    assert!(validate("Screen.pictureInPicture", &[json!(0), json!(0)]).is_err());
    assert!(validate("Screen.brightness", &[json!(null)]).is_ok());
    assert!(validate("Screen.brightness", &[json!(1.1)]).is_err());
    assert!(validate("Screen.privacyShield", &[json!(1)]).is_err());
    assert!(validate(
        "Screen.gestureExclusion",
        &[json!([{"x":0,"y":2,"width":20,"height":0}])]
    )
    .is_err());
    assert!(validate("Screen.gestureExclusion", &[json!([])]).is_ok());
}

#[test]
fn fold_geometry_distinguishes_occlusion_crease_and_flat_display() {
    let mut regions = vec![];
    let features = folding_features(
        &[
            2, 1, 900, 0, 36, 1800, 1, 2, 0, 900, 1800, 0, 1, 1, 900, 0, 0, 1800,
        ],
        3.0,
        &mut regions,
    );
    assert_eq!(features[0]["type"], "hinge");
    assert_eq!(features[0]["width"], 12.0);
    assert_eq!(features[1]["state"], "halfOpened");
    assert_eq!(features[2]["separating"], false);
    assert_eq!(regions.len(), 2);
    assert_eq!(regions[0]["kind"], "occlusion");
    assert_eq!(regions[1]["kind"], "division");
    assert_eq!(regions[1]["y"], 300.0);
}

pub fn content_style(scale: f32) -> e::Style {
    let size = format!("{}%", 100.0 / scale);
    crate::nsh_bridge::json_style(json!({
        "width": size, "height": size, "flexShrink": 0,
        "transformOrigin": "top left", "transform": format!("scale({scale})")
    }))
    .expect("valid native scale style")
}

pub fn observe(snap: e::ReadSignal<Node>, sink: EventSink) -> e::Memo<f32> {
    let scale = e::computed(move || {
        if !snap.with(|n| n.props.contains_key("_surfaceAutoScale")) {
            return 1.0;
        }
        let area = e::safe_area();
        let width = e::window().width.0 - area.left.0 - area.right.0;
        (width / 390.0).clamp(0.8, 1.3)
    });
    #[cfg(target_os = "android")]
    let window = crate::android::observe_window();
    let watching = e::computed(move || snap.with(|n| n.props.contains_key("_surfaceWatchScreen")));
    #[cfg(target_os = "ios")]
    let windowed = {
        let active = e::signal(false);
        e::effect(move || {
            if !watching.get() {
                return;
            }
            let _ = e::window();
            extern "C" {
                fn surface_ios_windowed() -> bool;
            }
            e::spawn(async move {
                if let Ok(value) = e::run_on_main_thread(|| unsafe { surface_ios_windowed() }).await
                {
                    active.set(value);
                }
            });
        });
        active
    };
    let state = e::computed(move || {
        watching.get().then(|| {
            #[cfg(target_os = "android")]
            window.get();
            let mut data = dimensions();
            #[cfg(target_os = "ios")]
            {
                data["multiWindow"] = windowed.get().into();
            }
            data["uiScale"] = scale.get().into();
            data
        })
    });
    e::effect(move || {
        if let Some(data) = state.get() {
            e::untracked(|| {
                sink(SurfaceEvent {
                    id: String::new(),
                    name: "__screen",
                    value: Some(data),
                })
            });
        }
    });
    scale
}
