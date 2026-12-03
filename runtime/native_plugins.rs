use serde_json::{json, Value};
use std::{
    ffi::{c_char, CStr, CString},
    panic::{catch_unwind, AssertUnwindSafe},
    path::{Path, PathBuf},
    sync::OnceLock,
};

static PLUGIN_DIRECTORY: OnceLock<Option<PathBuf>> = OnceLock::new();

pub(crate) fn configure() {
    PLUGIN_DIRECTORY.get_or_init(|| std::env::var_os("SURFACE_PLUGIN_DIR").map(PathBuf::from));
}

fn error(message: &str) -> Value {
    json!({"ok": false, "error": message})
}

fn valid_id(id: &str) -> bool {
    !id.is_empty()
        && id.len() <= 64
        && id.as_bytes()[0].is_ascii_lowercase()
        && id
            .bytes()
            .all(|b| b.is_ascii_lowercase() || b.is_ascii_digit() || b == b'_')
}

fn valid_operation(operation: &str) -> bool {
    !operation.is_empty()
        && operation.len() <= 128
        && operation.as_bytes()[0].is_ascii_alphabetic()
        && operation
            .bytes()
            .all(|b| b.is_ascii_alphanumeric() || matches!(b, b'_' | b'-' | b'.'))
}

fn dispatch(plugin: &[u8], operation: &[u8], payload: &[u8], directory: Option<&Path>) -> Value {
    let (Ok(plugin), Ok(operation), Ok(payload)) = (
        std::str::from_utf8(plugin),
        std::str::from_utf8(operation),
        std::str::from_utf8(payload),
    ) else {
        return error("Native plugin arguments must be UTF-8");
    };
    if !valid_id(plugin) {
        return error("Invalid native plugin id");
    }
    if !valid_operation(operation) {
        return error("Invalid native plugin operation");
    }
    if serde_json::from_str::<Value>(payload).is_err() {
        return error("Invalid native plugin JSON payload");
    }
    let Ok(payload) = CString::new(payload) else {
        return error("Invalid native plugin JSON payload");
    };
    let operation = CString::new(operation).unwrap();
    let Some(directory) = directory else {
        return error("Native plugin unavailable: SURFACE_PLUGIN_DIR is not configured");
    };
    load_call(directory, plugin, &operation, &payload).unwrap_or_else(error)
}

#[cfg(any(target_os = "linux", target_os = "android", target_os = "macos", target_os = "windows"))]
fn load_call(
    directory: &Path,
    id: &str,
    operation: &CStr,
    payload: &CStr,
) -> Result<Value, &'static str> {
    use libloading::Library;
    use std::{cell::RefCell, collections::HashMap, path::PathBuf, rc::Rc};

    type Version = unsafe extern "C-unwind" fn() -> u32;
    type Id = unsafe extern "C-unwind" fn() -> *const c_char;
    type Call = unsafe extern "C-unwind" fn(*const c_char, *const c_char) -> *mut c_char;
    type Free = unsafe extern "C-unwind" fn(*mut c_char);

    struct Plugin {
        _library: Library,
        id: String,
        call: Call,
        free: Free,
    }
    thread_local! {
        static PLUGINS: RefCell<HashMap<PathBuf, Rc<Plugin>>> = RefCell::new(HashMap::new());
    }
    struct ResultBuffer(*mut c_char, Free);
    impl Drop for ResultBuffer {
        fn drop(&mut self) {
            // Do not double-panic if an unwind-capable plugin's destructor fails.
            let _ = catch_unwind(AssertUnwindSafe(|| unsafe { (self.1)(self.0) }));
        }
    }

    if !directory.is_absolute() {
        return Err("Native plugin directory must be absolute");
    }
    let directory = directory
        .canonicalize()
        .map_err(|_| "Native plugin directory unavailable")?;
    let filename = format!("{}surface_plugin_{id}{}", std::env::consts::DLL_PREFIX, std::env::consts::DLL_SUFFIX);
    let path = directory
        .join(filename)
        .canonicalize()
        .map_err(|_| "Native plugin unavailable")?;
    if path.parent() != Some(directory.as_path()) || !path.is_file() {
        return Err("Native plugin path is outside its packaged directory");
    }
    let cached = PLUGINS.with(|plugins| plugins.borrow().get(&path).cloned());
    let plugin = if let Some(plugin) = cached {
        if plugin.id != id {
            return Err("Native plugin id mismatch");
        }
        plugin
    } else {
        // Only trusted, packaged libraries may be loaded; native code executes in-process.
        let library =
            unsafe { Library::new(&path) }.map_err(|_| "Native plugin could not be loaded")?;
        let plugin = unsafe {
            let version = *library
                .get::<Version>(b"surface_plugin_abi_version\0")
                .map_err(|_| "Native plugin ABI symbol missing")?;
            let identity = *library
                .get::<Id>(b"surface_plugin_id\0")
                .map_err(|_| "Native plugin id symbol missing")?;
            let call = *library
                .get::<Call>(b"surface_plugin_call\0")
                .map_err(|_| "Native plugin call symbol missing")?;
            let free = *library
                .get::<Free>(b"surface_plugin_free\0")
                .map_err(|_| "Native plugin free symbol missing")?;
            if version() != 1 {
                return Err("Unsupported native plugin ABI version");
            }
            let identity = identity();
            if identity.is_null() || CStr::from_ptr(identity).to_str().ok() != Some(id) {
                return Err("Native plugin id mismatch");
            }
            Rc::new(Plugin {
                _library: library,
                id: id.to_owned(),
                call,
                free,
            })
        };
        PLUGINS.with(|plugins| plugins.borrow_mut().insert(path, plugin.clone()));
        plugin
    };
    let raw = unsafe { (plugin.call)(operation.as_ptr(), payload.as_ptr()) };
    if raw.is_null() {
        return Err("Native plugin returned no result");
    }
    let result = ResultBuffer(raw, plugin.free);
    let response = unsafe { CStr::from_ptr(result.0) }
        .to_str()
        .map_err(|_| "Native plugin result is not UTF-8")?;
    let value: Value =
        serde_json::from_str(response).map_err(|_| "Invalid native plugin JSON result")?;
    match value.get("ok").and_then(Value::as_bool) {
        Some(true) if value.get("value").is_some() => Ok(value),
        Some(false) if value.get("error").and_then(Value::as_str).is_some() => Ok(value),
        _ => Err("Invalid native plugin result envelope"),
    }
}

#[cfg(not(any(target_os = "linux", target_os = "android", target_os = "macos", target_os = "windows")))]
fn load_call(_: &Path, _: &str, _: &CStr, _: &CStr) -> Result<Value, &'static str> {
    Err("Native plugins are unsupported on this platform")
}

#[no_mangle]
unsafe extern "C" fn surface_native_dispatch(
    plugin: *const c_char,
    plugin_len: usize,
    operation: *const c_char,
    operation_len: usize,
    payload: *const c_char,
    payload_len: usize,
) -> *mut c_char {
    let result = catch_unwind(AssertUnwindSafe(|| {
        if plugin.is_null() || operation.is_null() || payload.is_null() {
            return error("Missing native plugin arguments");
        }
        let directory = PLUGIN_DIRECTORY.get().and_then(Option::as_deref);
        let bytes = |ptr: *const c_char, len| std::slice::from_raw_parts(ptr.cast::<u8>(), len);
        dispatch(
            bytes(plugin, plugin_len),
            bytes(operation, operation_len),
            bytes(payload, payload_len),
            directory,
        )
    }))
    .unwrap_or_else(|_| error("Native plugin panicked"));
    CString::new(result.to_string())
        .map(CString::into_raw)
        .unwrap_or(std::ptr::null_mut())
}

#[no_mangle]
unsafe extern "C" fn surface_native_result_free(result: *mut c_char) {
    if !result.is_null() {
        drop(CString::from_raw(result));
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn unavailable_and_invalid() {
        for (id, op, payload, message) in [
            (
                b"missing".as_slice(),
                b"get".as_slice(),
                b"{}".as_slice(),
                "Native plugin unavailable",
            ),
            (b"../bad", b"get", b"{}", "Invalid native plugin id"),
            (b"demo", b"bad/op", b"{}", "Invalid native plugin operation"),
            (b"demo", b"get", b"{", "Invalid native plugin JSON payload"),
            (
                b"demo",
                b"get",
                b"\xff",
                "Native plugin arguments must be UTF-8",
            ),
            (b"demo\0", b"get", b"{}", "Invalid native plugin id"),
        ] {
            let value = dispatch(id, op, payload, None);
            assert_eq!(value["ok"], false);
            assert!(value["error"].as_str().unwrap().starts_with(message));
        }
    }

    #[cfg(target_os = "linux")]
    #[test]
    fn packaged_plugin_abi_and_results() {
        use std::{fs, process::Command};
        let directory = std::env::temp_dir().join(format!(
            "surface-plugin-test-{}-{}",
            std::process::id(),
            std::time::SystemTime::now()
                .duration_since(std::time::UNIX_EPOCH)
                .unwrap()
                .as_nanos()
        ));
        fs::create_dir(&directory).unwrap();
        struct Cleanup(PathBuf);
        impl Drop for Cleanup {
            fn drop(&mut self) {
                let _ = fs::remove_dir_all(&self.0);
            }
        }
        let _cleanup = Cleanup(directory.clone());
        let source = Path::new(env!("CARGO_MANIFEST_DIR")).join("runtime/tests/native_plugin.c");
        for (name, version, identity) in [
            ("demo", "1", "demo"),
            ("old", "2", "old"),
            ("wrong", "1", "other"),
        ] {
            let status = Command::new("cc")
                .args([
                    "-shared",
                    "-fPIC",
                    &format!("-DABI_VERSION={version}"),
                    &format!("-DPLUGIN_ID=\"{identity}\""),
                ])
                .arg(&source)
                .arg("-o")
                .arg(directory.join(format!("libsurface_plugin_{name}.so")))
                .status()
                .unwrap();
            assert!(status.success());
        }
        let call = |id: &str, operation: &str| {
            dispatch(
                id.as_bytes(),
                operation.as_bytes(),
                b"{\"test\":true}",
                Some(&directory),
            )
        };
        assert_eq!(
            call("demo", "echo"),
            json!({"ok": true, "value": {"test": true}})
        );
        assert_eq!(call("demo", "count"), json!({"ok": true, "value": 1}));
        assert_eq!(call("demo", "count"), json!({"ok": true, "value": 2}));
        assert_eq!(call("demo", "fail"), error("fixture error"));
        for operation in ["null", "badJson", "badEnvelope", "badUtf8"] {
            assert_eq!(call("demo", operation)["ok"], false);
        }
        assert_eq!(
            call("old", "echo"),
            error("Unsupported native plugin ABI version")
        );
        assert_eq!(call("wrong", "echo"), error("Native plugin id mismatch"));
        assert_eq!(call("missing", "echo"), error("Native plugin unavailable"));
        std::os::unix::fs::symlink(
            directory.join("libsurface_plugin_demo.so"),
            directory.join("libsurface_plugin_alias.so"),
        )
        .unwrap();
        assert_eq!(call("alias", "echo"), error("Native plugin id mismatch"));
    }
}
