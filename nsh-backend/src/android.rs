//! Android's NSH back handler is private to the platform Java package.
use std::ffi::{c_char, c_int, CStr};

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
    let mut response = std::ptr::null_mut();
    let status = unsafe {
        surface_android_plugin_call(
            c"$surface.nsh".as_ptr(),
            c"exitApp".as_ptr(),
            c"{}".as_ptr(),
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
            .unwrap_or("Android exit failed")
            .to_owned())
    }
}
