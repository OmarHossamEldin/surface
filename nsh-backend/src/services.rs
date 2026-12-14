//! Native NSH services invoked asynchronously on the engine thread.
use crate::{EventSink, SurfaceEvent};
use nsh_core::element as e;
use serde_json::{json, Value};

pub const SERVICES: &[&str] = &[
    #[cfg(feature = "clipboard")] "Clipboard.readText",
    #[cfg(feature = "clipboard")] "Clipboard.writeText",
    #[cfg(feature = "clipboard")] "Clipboard.write",
    #[cfg(feature = "clipboard")] "Clipboard.hasText",
    #[cfg(feature = "clipboard")] "Clipboard.readImage",
    #[cfg(feature = "clipboard")] "Clipboard.writeImage",
    #[cfg(feature = "clipboard")] "Clipboard.hasImage",
    #[cfg(feature = "clipboard")] "Clipboard.readFiles",
    "AlertDialog.show", "Linking.openURL", "Keyboard.dismiss",
    #[cfg(feature = "haptics")] "Haptics.selection",
    #[cfg(feature = "haptics")] "Haptics.impact",
    #[cfg(feature = "haptics")] "Haptics.notification",
    "Accessibility.announce", "Accessibility.isScreenReaderEnabled",
    "Accessibility.isReduceMotionEnabled", "Appearance.getColorScheme",
    "Appearance.setColorScheme", "Platform.info", "Dimensions.get",
    "Screen.keepAwake", "Screen.navigationBar", "Screen.immersive",
    "Screen.brightness", "Screen.preventScreenshots", "Screen.privacyShield",
    "Screen.homeIndicatorAutoHidden", "Screen.pictureInPicture", "Screen.gestureExclusion",
    "Locale.get", "Locale.set", "Image.getSize", "WebView.isAvailable",
    #[cfg(feature = "files")] "FileDialog.open",
    #[cfg(feature = "files")] "FileDialog.save",
    #[cfg(feature = "files")] "FileDialog.openPath",
    #[cfg(feature = "files")] "FileDialog.revealPath",
    #[cfg(feature = "notifications")] "Notifications.getPermission",
    #[cfg(feature = "notifications")] "Notifications.requestPermission",
    #[cfg(feature = "notifications")] "Notifications.show",
    #[cfg(feature = "notifications")] "Notifications.close",
    #[cfg(feature = "notifications")] "Notifications.closeAll",
    #[cfg(feature = "notifications")] "Notifications.setBadge",
    "App.info", "App.dataDirectory",
    "Element.focus", "Element.blur", "Element.clearSelection", "Element.selectAll",
    "Element.setSelection", "Element.insertText", "Element.setAccessibilityFocus",
    "Element.scrollTo", "Element.scrollToEnd", "Element.scrollToOffset",
    "Element.measure", "Element.measureScrollPosition", "Element.textContent",
    "Element.reload", "Element.goBack", "Element.goForward", "Element.stopLoading",
    "Element.seek", "Element.transitionTime",
    "Component.call",
    "Class.new", "Class.call", "Class.static", "Class.get", "Class.set", "Class.dispose",
    "Canvas.render", "Canvas.hitTest", "Canvas.measureText",
    "Function.call", "Function.dispose",
    "Module.call", "Module.constant",
    "Scrollbar.setTheme", "Accessibility.setAccessibilityFocus",
    "Fps.setFpsEnabled", "Fps.setFpsMode", "Application.quit",
    "Application.setQuitMode", "Application.setQuitRequestOptions",
    "Application.cancelQuitRequest", "Application.restart",
    "BackHandler.exitApp",
    "Sound.available", "Sound.load", "Sound.play", "Sound.stop", "Sound.duration", "Sound.dispose",
    "AudioPlayer.available", "AudioPlayer.create", "AudioPlayer.play", "AudioPlayer.pause",
    "AudioPlayer.preload", "AudioPlayer.seek", "AudioPlayer.setSettings", "AudioPlayer.getSettings",
    "AudioPlayer.next", "AudioPlayer.close",
    "Animation.create", "Animation.dispose", "Animation.set", "Animation.stop",
    "Animation.value", "Animation.timing", "Animation.spring",
    "Animation.setOffset", "Animation.flattenOffset", "Animation.extractOffset",
    "Animation.decay", "Animation.keyframes",
    "Animation.derive",
    "Animation.compose", "Animation.startComposition", "Animation.stopComposition",
    "Animation.resetComposition", "Animation.disposeComposition",
    "Animation.motionPresets", "Animation.motionPlay", "Animation.motionStop",
    "Animation.motionReset", "Animation.motionDispose",
    "Element.scrollToIndex", "Element.zoomTo", "Element.reveal",
    "Theme.set", "Keyboard.getHeight", "Keyboard.getDuration",
    "Platform.lifecycle", "Platform.wakeCount", "Platform.shadersAvailable",
    "Image.prefetch", "WebView.inputAvailable", "WebView.evaluateAvailable",
    #[cfg(feature = "notifications")] "Notifications.nextPress",
    "App.nextOpenFiles", "Linking.nextURL",
    "Linking.getAppURL", "Linking.setAppURL", "Text.measure",
    #[cfg(feature = "camera")] "Camera.available",
    #[cfg(feature = "camera")] "Camera.takePhoto",
    #[cfg(feature = "location")] "Location.available",
    #[cfg(feature = "location")] "Location.authorization",
    #[cfg(feature = "location")] "Location.requestAuthorization",
    #[cfg(feature = "location")] "Location.current",
    #[cfg(feature = "location")] "Location.watch",
    #[cfg(feature = "location")] "Location.next",
    #[cfg(feature = "location")] "Location.stop",
    #[cfg(feature = "photos")] "Photos.access",
    #[cfg(feature = "photos")] "Photos.requestAccess",
    #[cfg(feature = "photos")] "Photos.recent",
    #[cfg(feature = "photos")] "Photos.thumbnail",
    #[cfg(feature = "photos")] "Photos.load",
    #[cfg(feature = "photos")] "Photos.loadPicked",
    #[cfg(feature = "photos")] "Photos.presentLimitedPicker",
    #[cfg(feature = "photos")] "Photos.pickerAvailable",
    #[cfg(feature = "photos")] "Photos.nextChange",
    #[cfg(feature = "push")] "Push.available",
    #[cfg(feature = "push")] "Push.register",
    #[cfg(feature = "push")] "Push.token",
    #[cfg(feature = "push")] "Push.getForegroundPresentation",
    #[cfg(feature = "push")] "Push.setForegroundPresentation",
    #[cfg(feature = "push")] "Push.getThreadPresentation",
    #[cfg(feature = "push")] "Push.setThreadPresentation",
    #[cfg(feature = "push")] "Push.closeThread",
    #[cfg(feature = "push")] "Push.nextEvent",
    #[cfg(feature = "push")] "Push.completeBackground",
    #[cfg(feature = "share")] "Share.available",
    #[cfg(feature = "share")] "Share.show",
    #[cfg(feature = "speech")] "Speech.available",
    #[cfg(feature = "speech")] "Speech.recognize",
    #[cfg(feature = "speech")] "Speech.next",
    #[cfg(feature = "speech")] "Speech.stop",
    #[cfg(feature = "speech")] "Speech.abort",
    #[cfg(feature = "files")] "Picker.pickImages",
    #[cfg(feature = "files")] "Picker.pickFiles",
    "AppSettings.available", "AppSettings.open",
    "ColorPicker.canPick", "ColorPicker.pick",
];

fn argument<'a>(args: &'a [Value], index: usize) -> Result<&'a Value, String> {
    args.get(index).ok_or_else(|| format!("Missing argument {}", index + 1))
}

fn string(args: &[Value], index: usize) -> Result<String, String> {
    argument(args, index)?.as_str().map(str::to_owned)
        .ok_or_else(|| format!("Argument {} must be a string", index + 1))
}

fn decoded<T: e::JsValue>(args: &[Value], index: usize) -> Result<T, String> {
    e::from_json(argument(args, index)?).map_err(|error| error.to_string())
}

fn native<T: e::JsValue>(value: T) -> Result<Value, String> {
    crate::nsh_bridge::native_json(&value)
}

#[cfg(any(feature = "files", feature = "notifications"))]
fn options(args: &[Value]) -> Result<&serde_json::Map<String, Value>, String> {
    argument(args, 0)?.as_object().ok_or_else(|| "Expected an options object".into())
}

fn number(args: &[Value], index: usize) -> Result<f64, String> {
    argument(args, index)?.as_f64().filter(|value| value.is_finite())
        .ok_or_else(|| format!("Argument {} must be a finite number", index + 1))
}

fn index(args: &[Value], position: usize) -> Result<u32, String> {
    argument(args, position)?.as_u64().and_then(|value| u32::try_from(value).ok())
        .ok_or_else(|| format!("Argument {} must be a non-negative integer", position + 1))
}

fn animated(args: &[Value], index: usize) -> Result<bool, String> {
    match args.get(index) {
        None => Ok(true),
        Some(value) => value.as_bool().ok_or_else(|| format!("Argument {} must be a boolean", index + 1)),
    }
}

async fn element_call(method: &str, args: &[Value]) -> Result<Value, String> {
    use nsh_core::geometry::{point, px};
    let handle = crate::refs::resolve(&string(args, 0)?)?;
    match method {
        "Element.focus" => handle.focus(),
        "Element.blur" => handle.blur(),
        "Element.clearSelection" => handle.clear_selection(),
        "Element.selectAll" => handle.select_all(),
        "Element.setSelection" => handle.set_selection(index(args, 1)?, index(args, 2)?),
        "Element.insertText" => handle.insert_text(string(args, 1)?),
        "Element.setAccessibilityFocus" => handle.set_accessibility_focus(),
        "Element.scrollTo" => handle.scroll_to(
            point(px(number(args, 1)? as f32), px(number(args, 2)? as f32)), animated(args, 3)?),
        "Element.scrollToEnd" => handle.scroll_to_end(animated(args, 1)?),
        "Element.scrollToOffset" => handle.scroll_to_offset(px(number(args, 1)? as f32), animated(args, 2)?),
        "Element.scrollToIndex" => handle.scroll_to_index(index(args, 1)?,
            nsh_core::geometry::percentage(number(args, 2)? as f32),
            px(number(args, 3)? as f32), animated(args, 4)?),
        "Element.zoomTo" => handle.zoom_to(number(args, 1)? as f32, None, animated(args, 2)?),
        "Element.reveal" => {
            let mut options = nsh_core::RevealOptions::default();
            if args.len() > 1 {
                options = options.vertical(decoded(args, 1)?);
            }
            if args.len() > 2 {
                options = options.horizontal(decoded(args, 2)?);
            }
            handle.reveal(options.animated(animated(args, 3)?));
        }
        "Element.measure" => return Ok(json!(handle.measure().await.map(|measurement| json!({
            "bounds": {
                "origin": {"x": measurement.frame.origin.x.0, "y": measurement.frame.origin.y.0},
                "size": {"width": measurement.frame.size.width.0, "height": measurement.frame.size.height.0},
            },
            "pagePosition": {"x": measurement.page.x.0, "y": measurement.page.y.0},
        })))),
        "Element.measureScrollPosition" => return Ok(json!(handle.measure_scroll_position().await
            .map(|position| json!({"index": position.index, "offset": position.offset.0})))),
        "Element.textContent" => return Ok(json!(handle.text_content().await)),
        "Element.reload" => handle.reload(),
        "Element.goBack" => handle.go_back(),
        "Element.goForward" => handle.go_forward(),
        "Element.stopLoading" => handle.stop_loading(),
        "Element.seek" => handle.seek(number(args, 1)?),
        "Element.transitionTime" => return Ok(json!(handle.transition_time().await.as_secs_f64())),
        _ => return Err(format!("Unsupported NSH element method '{method}'")),
    }
    Ok(Value::Null)
}

pub(crate) async fn invoke(method: &str, args: &[Value]) -> Result<Value, String> {
    if method.starts_with("Module.") {
        return crate::modules::invoke(method,args).await;
    }
    if method.starts_with("Sound.") || method.starts_with("AudioPlayer.") {
        return crate::audio::invoke(method,args).await;
    }
    if method.starts_with("Class.") {
        return crate::classes::invoke(method, args).await;
    }
    if method.starts_with("Function.") {
        return crate::callbacks::invoke(method,args);
    }
    if method.starts_with("Animation.") {
        return crate::animations::invoke(method, args).await;
    }
    if method.starts_with("Element.") {
        return element_call(method, args).await;
    }
    let value = match method {
        "Scrollbar.setTheme" => {
            nsh_base::set_scrollbar_theme(args.first().filter(|value| !value.is_null())
                .map(e::from_json).transpose().map_err(|error| error.to_string())?);
            Value::Null
        }
        "Accessibility.setAccessibilityFocus" => {
            let arg = argument(args, 0)?;
            let id = arg.as_str().or_else(|| arg.get("$nshRef").and_then(Value::as_str))
                .ok_or("Expected an NSH element reference")?;
            crate::refs::resolve(id)?.set_accessibility_focus();
            Value::Null
        }
        "Fps.setFpsEnabled" => { e::set_fps_enabled(decoded(args, 0)?); Value::Null }
        "Fps.setFpsMode" => { e::set_fps_mode(decoded(args, 0)?); Value::Null }
        "Application.quit" => { e::desktop::quit(); Value::Null }
        "Application.setQuitMode" => { e::desktop::set_quit_mode(decoded(args, 0)?); Value::Null }
        "Application.setQuitRequestOptions" => { e::desktop::set_quit_request_options(decoded(args, 0)?); Value::Null }
        "Application.cancelQuitRequest" => { e::desktop::cancel_quit_request(); Value::Null }
        "Application.restart" => { e::desktop::restart(); Value::Null }
        "BackHandler.exitApp" => {
            #[cfg(target_os = "android")]
            crate::android::exit_app()?;
            Value::Null
        }
        "Canvas.render" => return crate::canvas::render(args).await,
        "Canvas.hitTest" => return crate::canvas::hit_test(args),
        "Canvas.measureText" => {
            let metrics=e::text_metrics(&string(args,0)?,&string(args,1)?);
            json!({"width":metrics.width.0,"ascent":metrics.ascent.0,"descent":metrics.descent.0,"height":metrics.height.0})
        }
        "Component.call" => return crate::refs::component_call(
            &string(args, 0)?, &string(args, 1)?, &args[2..]),
        #[cfg(feature = "clipboard")]
        "Clipboard.readText" => json!(e::clipboard_text().await),
        #[cfg(feature = "clipboard")]
        "Clipboard.writeText" => return native(e::set_clipboard_text(string(args, 0)?).await),
        #[cfg(feature = "clipboard")]
        "Clipboard.write" => return native(e::set_clipboard_item(decoded(args, 0)?).await),
        #[cfg(feature = "clipboard")]
        "Clipboard.hasText" => json!(e::clipboard_has_text().await),
        #[cfg(feature = "clipboard")]
        "Clipboard.readImage" => return native(e::clipboard_image().await),
        #[cfg(feature = "clipboard")]
        "Clipboard.writeImage" => {
            e::set_clipboard_image(string(args, 0)?);
            Value::Null
        }
        #[cfg(feature = "clipboard")]
        "Clipboard.hasImage" => json!(e::clipboard_has_image().await),
        #[cfg(feature = "clipboard")]
        "Clipboard.readFiles" => json!(e::clipboard_files().await),
        "AlertDialog.show" => {
            let options: nsh_base::AlertDialogOptions = decoded(args, 0)?;
            return native(options.show().await?);
        }
        "Linking.openURL" => json!(e::open_url(string(args, 0)?).await),
        "Keyboard.dismiss" => { e::dismiss_keyboard(); Value::Null }
        #[cfg(feature = "haptics")]
        "Haptics.selection" => { e::haptic(nsh_core::Haptic::Selection); Value::Null }
        #[cfg(feature = "haptics")]
        "Haptics.impact" => {
            e::haptic(nsh_core::Haptic::Impact(decoded(args, 0)?));
            Value::Null
        }
        #[cfg(feature = "haptics")]
        "Haptics.notification" => {
            e::haptic(nsh_core::Haptic::Notification(decoded(args, 0)?));
            Value::Null
        }
        "Accessibility.announce" => {
            e::announce_for_accessibility(string(args, 0)?);
            Value::Null
        }
        "Accessibility.isScreenReaderEnabled" => json!(e::screen_reader()),
        "Accessibility.isReduceMotionEnabled" => json!(e::reduce_motion()),
        "Appearance.getColorScheme" => json!(if e::dark() { "dark" } else { "light" }),
        "Appearance.setColorScheme" => {
            let appearance = match string(args, 0)?.as_str() {
                "light" => nsh_core::platform::Appearance::Light,
                "dark" => nsh_core::platform::Appearance::Dark,
                "system" => nsh_core::platform::Appearance::System,
                _ => return Err("Expected light, dark or system".into()),
            };
            e::set_color_scheme(appearance);
            Value::Null
        }
        "Platform.info" => {
            let version = e::os_version();
            let info = json!({"os": e::os().name(), "version": [version.0, version.1],
                "desktop": e::is_desktop(), "locale": e::locale().as_str(),
                "pixelRatio": e::pixel_ratio(), "fontScale": e::font_scale(),
                "rtl": e::layout_rtl()});
            #[cfg(feature = "network")]
            let info = {
                let mut info = info;
                info["network"] = json!(format!("{:?}", e::network().kind));
                info
            };
            info
        }
        "Dimensions.get" => crate::screen::dimensions(),
        name if name.starts_with("Screen.") && SERVICES.contains(&name) => {
            crate::screen::configure(method, args).await?;
            Value::Null
        }
        "Locale.get" => json!(e::locale().as_str()),
        "Locale.set" => {
            let locale = match args.first() {
                None | Some(Value::Null) => None,
                _ => Some(nsh_core::platform::Locale::parse(&string(args, 0)?)
                    .ok_or("Invalid locale")?),
            };
            nsh_core::i18n::set_locale(locale);
            Value::Null
        }
        "Image.getSize" => return native(e::image_size(string(args, 0)?).await?),
        "WebView.isAvailable" => json!(e::web_view_available().await),
        #[cfg(feature = "files")]
        "FileDialog.open" => {
            let mut dialog = nsh_core::file_dialog::OpenDialog::default();
            if !args.is_empty() {
                let options = options(args)?;
                if options.get("folders").and_then(Value::as_bool).unwrap_or(false) {
                    dialog = nsh_core::file_dialog::OpenDialog::folders();
                }
                dialog.multiple = options.get("multiple").and_then(Value::as_bool).unwrap_or(false);
                dialog.title = options.get("title").and_then(Value::as_str).map(str::to_owned);
                dialog.directory = options.get("directory").and_then(Value::as_str).map(Into::into);
            }
            json!(e::pick_paths(dialog).await?)
        }
        #[cfg(feature = "files")]
        "FileDialog.save" => {
            let mut dialog = nsh_core::file_dialog::SaveDialog::new();
            if !args.is_empty() {
                let options = options(args)?;
                dialog.file_name = options.get("fileName").and_then(Value::as_str).map(str::to_owned);
                dialog.title = options.get("title").and_then(Value::as_str).map(str::to_owned);
                dialog.directory = options.get("directory").and_then(Value::as_str).map(Into::into);
            }
            json!(e::pick_save_path(dialog).await?)
        }
        #[cfg(feature = "files")]
        "FileDialog.openPath" => { e::open_path(string(args, 0)?).await?; Value::Null }
        #[cfg(feature = "files")]
        "FileDialog.revealPath" => { e::reveal_path(string(args, 0)?).await?; Value::Null }
        #[cfg(feature = "notifications")]
        "Notifications.getPermission" => json!(e::notification_permission().await.as_str()),
        #[cfg(feature = "notifications")]
        "Notifications.requestPermission" => json!(e::request_notification_permission().await.as_str()),
        #[cfg(feature = "notifications")]
        "Notifications.show" => {
            let opts = options(args)?;
            let required = |key| opts.get(key).and_then(Value::as_str)
                .ok_or_else(|| format!("Notification {key} must be a string"));
            let mut notification = nsh_core::notifications::Notification::new(
                required("id")?, required("title")?,
                opts.get("body").and_then(Value::as_str).unwrap_or_default(),
            );
            if let Some(silent) = opts.get("silent").and_then(Value::as_bool) {
                notification = notification.silent(silent);
            }
            if let Some(sound) = opts.get("sound").and_then(Value::as_str) {
                notification = notification.sound(sound);
            }
            json!(e::show_notification(notification).await)
        }
        #[cfg(feature = "notifications")]
        "Notifications.close" => { e::close_notification(string(args, 0)?); Value::Null }
        #[cfg(feature = "notifications")]
        "Notifications.closeAll" => { e::close_all_notifications(); Value::Null }
        #[cfg(feature = "notifications")]
        "Notifications.setBadge" => {
            let count = argument(args, 0)?.as_u64().and_then(|n| u32::try_from(n).ok())
                .ok_or("Badge count must be a non-negative integer")?;
            e::set_badge(count);
            Value::Null
        }
        "App.info" => e::app_info().map(|info| info.to_json()).unwrap_or(Value::Null),
        "App.dataDirectory" => json!(e::data_dir()),
        "Theme.set" => {
            let theme = match args.first() {
                None | Some(Value::Null) => nsh_base::tokens_of(None)?,
                Some(Value::String(json)) => nsh_base::tokens_of(Some(json))?,
                Some(value) => nsh_base::tokens_of(Some(&value.to_string()))?,
            };
            e::set_tokens(theme);
            Value::Null
        }
        "Keyboard.getHeight" => json!(e::keyboard_height().0),
        "Keyboard.getDuration" => json!(e::keyboard_duration()),
        "Platform.lifecycle" => json!(format!("{:?}", e::lifecycle()).to_lowercase()),
        "Platform.wakeCount" => json!(e::wake_count()),
        "Platform.shadersAvailable" => json!(e::shaders_available()),
        "Image.prefetch" => { e::prefetch_image(string(args, 0)?).await?; Value::Null }
        "WebView.inputAvailable" => json!(e::web_input_available().await),
        "WebView.evaluateAvailable" => json!(e::web_evaluate_available().await),
        #[cfg(feature = "notifications")]
        "Notifications.nextPress" => json!(e::next_notification_press().await),
        "App.nextOpenFiles" => json!(e::next_open_files().await),
        "Linking.nextURL" => json!(e::next_url_scheme_open().await),
        "Linking.getAppURL" => json!(e::app_url().await),
        "Linking.setAppURL" => { e::set_app_url(string(args, 0)?)?; Value::Null }
        "Text.measure" => json!(e::measure_text(&string(args, 0)?, &string(args, 1)?).0),
        "AppSettings.available" => json!(nsh_core::mobile::app_settings_available().await),
        "AppSettings.open" => json!(nsh_core::mobile::open_app_settings()
            .await
            .map_err(|error| error.to_string())?),
        "ColorPicker.canPick" => json!(e::can_pick_screen_color()),
        "ColorPicker.pick" => json!(e::pick_screen_color().await.map(|color| json!({
            "h":color.h,"s":color.s,"l":color.l,"a":color.a
        }))),
        #[cfg(any(feature = "files", feature = "camera", feature = "photos", feature = "location",
                  feature = "speech", feature = "share", feature = "push"))]
        _ => return crate::extra::invoke(method, args).await,
        #[cfg(not(any(feature = "files", feature = "camera", feature = "photos", feature = "location",
                      feature = "speech", feature = "share", feature = "push")))]
        _ => return Err(format!("Unsupported NSH service '{method}'")),
    };
    Ok(value)
}

pub fn dispatch_call(call: Value, sink: EventSink) {
    let Some(id) = call["id"].as_str().map(str::to_owned) else {
        eprintln!("Invalid NSH service request ID");
        return;
    };
    e::spawn(async move {
        let result = match (call["method"].as_str(), call["arguments"].as_array()) {
            (Some(method), Some(args)) => invoke(method, args).await,
            _ => Err("Invalid NSH service request".into()),
        };
        let value = match result {
            Ok(value) => json!({"id": id, "ok": true, "value": value}),
            Err(error) => json!({"id": id, "ok": false, "error": error}),
        };
        sink(SurfaceEvent {
            id: String::new(),
            name: "__service_result",
            value: Some(value),
        });
    });
}
