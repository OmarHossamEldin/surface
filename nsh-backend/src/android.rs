//! Android system commands handled by the current SurfaceActivity.
use nsh_core::element as e;
use std::ffi::{c_char, c_int, CStr};
use std::sync::LazyLock;
use tokio::sync::watch;

// The activity owns the Android listener. Keep only its latest window-local
// geometry; notifications can arrive before NSH mounts or during rotation.
#[derive(Default, Clone)]
pub(crate) struct WindowState {
    pub folds: Vec<i32>,
    pub multi: bool,
    pub pip: bool,
}

static WINDOW: LazyLock<watch::Sender<WindowState>> =
    LazyLock::new(|| watch::channel(WindowState::default()).0);

pub fn update_window_mode(multi: bool, pip: bool) {
    WINDOW.send_if_modified(|state| {
        let changed = (multi, pip) != (state.multi, state.pip);
        state.multi = multi;
        state.pip = pip;
        changed
    });
}

pub fn update_folds(data: Vec<i32>) {
    WINDOW.send_if_modified(|previous| {
        if previous.folds == data {
            return false;
        }
        previous.folds = data;
        true
    });
}

pub(crate) fn observe_window() -> e::ReadSignal<u64> {
    let revision = e::signal(0u64);
    let mut changes = WINDOW.subscribe();
    e::spawn(async move {
        while changes.changed().await.is_ok() {
            revision.update(|value| *value += 1);
        }
    });
    revision.read_only()
}

pub(crate) fn window() -> WindowState {
    WINDOW.borrow().clone()
}

extern "C" {
    fn surface_android_plugin_call(
        id: *const c_char,
        operation: *const c_char,
        payload: *const c_char,
        response: *mut *mut c_char,
    ) -> c_int;
    fn surface_android_plugin_free(response: *mut c_char);
}

pub(crate) fn exit_app() -> Result<(), String> {
    command(c"exitApp", c"{}")
}

pub(crate) fn command(operation: &CStr, payload: &CStr) -> Result<(), String> {
    let mut response = std::ptr::null_mut();
    let status = unsafe {
        surface_android_plugin_call(
            c"$surface.nsh".as_ptr(),
            operation.as_ptr(),
            payload.as_ptr(),
            &mut response,
        )
    };
    if status != 1 || response.is_null() {
        return Err("Android NSH host is unavailable".into());
    }
    let result = unsafe {
        let result =
            serde_json::from_slice::<serde_json::Value>(CStr::from_ptr(response).to_bytes());
        surface_android_plugin_free(response);
        result
    }
    .map_err(|error| error.to_string())?;
    if result["ok"] == true {
        Ok(())
    } else {
        Err(result["error"]
            .as_str()
            .unwrap_or("Android system command failed")
            .to_owned())
    }
}
