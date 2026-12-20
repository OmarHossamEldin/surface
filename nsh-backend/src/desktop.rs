//! Desktop APIs that are not exported by the NSH module registry.
use crate::nsh_bridge::native_json;
use nsh_core::{
    desktop as d,
    element::{self as e, desktop as ui},
};
use serde_json::{json, Value};
use std::{cell::RefCell, collections::HashMap, rc::Rc};

#[derive(Default)]
struct Windows(Rc<RefCell<HashMap<String, Rc<ui::WindowRef>>>>);

pub(crate) fn mount(id: &str) {
    let window = Rc::new(ui::current_window());
    if window.is_main() {
        return;
    }
    let id = id.to_owned();
    let windows = e::global::<Windows>().with_untracked(|w| w.0.clone());
    windows.borrow_mut().insert(id.clone(), window.clone());
    e::cleanup(move || {
        let mut windows = windows.borrow_mut();
        if windows.get(&id).is_some_and(|w| Rc::ptr_eq(w, &window)) {
            windows.remove(&id);
        }
    });
}

fn decode<T: e::Arg>(value: &Value) -> Result<T, String> {
    use e::JsHost;
    let host = crate::nsh_bridge::JsonHost::with_call(std::slice::from_ref(value), None);
    T::from_js(e::JsIn::new(&host, host.arg(0))).map_err(|err| err.to_string())
}

fn menu(items: &Value, depth: usize) -> Result<Vec<ui::MenuItem>, String> {
    if depth > 32 {
        return Err("Menu nesting exceeds 32".into());
    }
    items
        .as_array()
        .ok_or("Expected menu items")?
        .iter()
        .map(|item| {
            if item == "separator" {
                return Ok(ui::MenuItem::separator());
            }
            let label = item["label"].as_str();
            let mut entry = if let Some(items) = item.get("items") {
                ui::MenuItem::submenu(
                    label.ok_or("Missing submenu label")?,
                    menu(items, depth + 1)?,
                )
            } else if let Some(role) = item.get("role") {
                let entry = ui::MenuItem::role(decode(role)?);
                if let Some(label) = label {
                    entry.label(label)
                } else {
                    entry
                }
            } else {
                ui::MenuItem::new(label.ok_or("Missing menu label")?)
            };
            if let Some(cb) = item.get("onSelect") {
                let cb: e::Callback = decode(cb)?;
                entry = entry.on_select(move || cb.post(()));
            }
            if let Some(key) = item["shortcut"].as_str() {
                d::Shortcut::parse(key, false).map_err(|e| e.to_string())?;
                entry = entry.shortcut(key);
            }
            if let Some(icon) = item["icon"].as_str() {
                entry = entry.icon(icon.to_owned());
            }
            if let Some(symbol) = item["symbol"].as_str() {
                entry = entry.symbol(symbol);
            }
            if let Some(subtitle) = item["subtitle"].as_str() {
                entry = entry.subtitle(subtitle);
            }
            if let Some(v) = item.get("checked") {
                entry = entry.checked(decode(v)?);
            }
            if let Some(v) = item.get("disabled") {
                entry = entry.disabled(decode(v)?);
            }
            if let Some(v) = item.get("destructive") {
                entry = entry.destructive(decode(v)?);
            }
            if let Some(v) = item.get("inline") {
                entry = entry.inline(decode(v)?);
            }
            Ok(entry)
        })
        .collect()
}

fn describe(item: &d::MenuItem) -> Value {
    match item {
        d::MenuItem::Separator => json!("separator"),
        d::MenuItem::Action(a) => json!({"id":a.id,"label":a.label,"checked":a.checked,
            "disabled":!a.enabled,"symbol":a.symbol,"destructive":a.destructive,
            "role":native_json(&a.role).ok(),"shortcut":a.shortcut.as_ref().map(|s|s.label())}),
        d::MenuItem::Submenu {
            label,
            enabled,
            items,
            symbol,
            inline,
            ..
        } => json!({"label":label,
            "disabled":!enabled,"symbol":symbol,"inline":inline,"items":items.iter().map(describe).collect::<Vec<_>>()}),
    }
}

fn tray(value: &Value) -> Result<ui::Tray, String> {
    let options = value.as_object().ok_or("Expected tray options")?;
    let mut tray = ui::tray();
    if let Some(icon) = value["icon"].as_str() {
        tray = tray.icon(icon.to_owned());
    }
    if let Some(tooltip) = value["tooltip"].as_str() {
        tray = tray.tooltip(tooltip);
    }
    if let Some(title) = value["title"].as_str() {
        tray = tray.title([d::TrayTitleRun::new(title)]);
    }
    if let Some(placement) = options.get("titlePlacement") {
        tray = tray.title_placement(decode(placement)?);
    }
    if let Some(items) = options.get("menu") {
        tray = tray.menu(menu(items, 0)?);
    }
    if let Some(cb) = options.get("onClick") {
        let cb: e::Callback<Value> = decode(cb)?;
        tray =
            tray.on_click(move |event| cb.post(json!({"bounds":native_json(&event.bounds).ok()})));
    }
    Ok(tray)
}

pub(crate) async fn invoke(method: &str, args: &[Value]) -> Result<Value, String> {
    let arg = |i: usize| {
        args.get(i)
            .ok_or_else(|| format!("Missing argument {}", i + 1))
    };
    if method.starts_with("Window.") {
        let id = arg(0)?.as_str().ok_or("Expected window ID")?;
        let w = if id == "main" {
            Rc::new(ui::main_window())
        } else {
            e::global::<Windows>()
                .with_untracked(|windows| windows.0.borrow().get(id).cloned())
                .ok_or_else(|| format!("Window '{id}' is not mounted"))?
        };
        match method {
            "Window.state" => return native_json(&w.state()),
            "Window.titleBar" => return native_json(&w.title_bar()),
            "Window.set" => w.set(decode(arg(1)?)?),
            "Window.show" => w.show(),
            "Window.hide" => w.hide(),
            "Window.focus" => w.focus(),
            "Window.close" => w.close(),
            "Window.minimize" => w.minimize(),
            "Window.restore" => w.restore(),
            "Window.setMode" => w.set_mode(decode(arg(1)?)?),
            "Window.setBounds" => w.set_bounds(decode(arg(1)?)?),
            "Window.setPlacement" => w.set_placement(decode(arg(1)?)?),
            "Window.center" => w.center(
                args.get(1)
                    .filter(|v| !v.is_null())
                    .map(decode)
                    .transpose()?,
            ),
            "Window.requestAttention" => w.request_attention(decode(arg(1)?)?),
            _ => return Err(format!("Unknown window operation {method}")),
        }
        return Ok(Value::Null);
    }
    match method {
        "Desktop.launch" => return Ok(ui::launch().to_json()),
        "Desktop.setDockMenu" => ui::set_dock_menu(if arg(0)?.is_null() {
            None
        } else {
            Some(menu(arg(0)?, 0)?)
        }),
        "Desktop.displays" => return native_json(&ui::displays()),
        "Desktop.display" => return native_json(&ui::display(decode(arg(0)?)?)),
        "Desktop.setMenuBar" => ui::set_menu_bar(decode(arg(0)?)?),
        "Desktop.performMenuRole" => ui::perform_menu_role(decode(arg(0)?)?),
        "Desktop.applicationMenu" => {
            return Ok(Value::Array(
                ui::application_menu().iter().map(describe).collect(),
            ))
        }
        "Desktop.setApplicationMenu" => ui::set_application_menu(if arg(0)?.is_null() {
            None
        } else {
            Some(menu(arg(0)?, 0)?)
        }),
        "Desktop.popupMenu" => {
            let items = menu(arg(0)?, 0)?;
            if let Some(at) = args.get(1) {
                ui::popup_menu_at(items, decode(at)?).await
            } else {
                ui::popup_menu(items).await
            }
        }
        "Desktop.setTray" => ui::set_tray(if arg(0)?.is_null() {
            None
        } else {
            Some(tray(arg(0)?)?)
        }),
        "Desktop.launchAtLogin" => return Ok(json!(ui::launch_at_login().await)),
        "Desktop.setLaunchAtLogin" => ui::set_launch_at_login(decode(arg(0)?)?)
            .await
            .map_err(|e| format!("{e:?}"))?,
        "Desktop.registerGlobalShortcut" => {
            let cb: e::Callback = decode(arg(1)?)?;
            return Ok(json!(
                ui::register_global_shortcut(
                    arg(0)?.as_str().ok_or("Expected shortcut")?,
                    move || cb.post(())
                )
                .await
            ));
        }
        "Desktop.unregisterGlobalShortcut" => {
            ui::unregister_global_shortcut(arg(0)?.as_str().ok_or("Expected shortcut")?)
        }
        "Desktop.unregisterAllGlobalShortcuts" => ui::unregister_all_global_shortcuts(),
        _ => return Err(format!("Unknown desktop operation {method}")),
    }
    Ok(Value::Null)
}
