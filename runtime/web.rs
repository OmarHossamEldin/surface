//! Linux system-WebKit launcher for existing PHP front-controller apps.
#[cfg(target_os = "linux")]
mod native_plugins;
#[cfg(target_os = "linux")]
mod web_plugins;
use libloading::Library;
use serde::Deserialize;
use std::{
    env,
    ffi::{c_char, c_int, c_void, CStr, CString},
    fs::{self, File},
    io::{Read, Write},
    net::{TcpListener, TcpStream},
    path::{Path, PathBuf},
    process::{Child, Command},
    thread,
    time::{Duration, Instant},
};

type Result<T> = std::result::Result<T, Box<dyn std::error::Error>>;

#[derive(Deserialize)]
struct Config {
    mode: String,
    public: PathBuf,
    entry: PathBuf,
    title: String,
    #[serde(default)]
    native: std::collections::BTreeSet<String>,
}

struct Backend {
    child: Child,
    host: String,
    token: String,
    #[cfg(target_os = "linux")]
    _bridge: Option<web_plugins::Bridge>,
}

impl Drop for Backend {
    fn drop(&mut self) {
        let _ = self.child.kill();
        let _ = self.child.wait();
    }
}

fn launch_path(token: &str) -> String {
    format!("/__surface_launch/{token}")
}

fn random_token() -> Result<String> {
    let mut bytes = [0u8; 32];
    File::open("/dev/urandom")?.read_exact(&mut bytes)?;
    Ok(bytes.iter().map(|b| format!("{b:02x}")).collect())
}

fn within(base: &Path, relative: &Path) -> Result<PathBuf> {
    if relative.is_absolute() {
        return Err("config paths must be relative".into());
    }
    let path = base.join(relative).canonicalize()?;
    if !path.starts_with(base) {
        return Err("config path escapes its directory".into());
    }
    Ok(path)
}

fn start_backend(project: &Path, config: &Config) -> Result<Backend> {
    let public = within(project, &config.public)?;
    let entry = within(&public, &config.entry)?;
    if !public.is_dir()
        || !entry.is_file()
        || entry.extension().and_then(|s| s.to_str()) != Some("php")
    {
        return Err("public must be a directory and entry a PHP file inside it".into());
    }
    let php = PathBuf::from(env::var_os("SURFACE_PHP_BIN").ok_or("SURFACE_PHP_BIN is required")?)
        .canonicalize()?;
    let router =
        PathBuf::from(env::var_os("SURFACE_WEB_ROUTER").ok_or("SURFACE_WEB_ROUTER is required")?)
            .canonicalize()?;
    // PHP cannot inherit a listening socket; retry if another process takes the port.
    for _ in 0..5 {
        let socket = TcpListener::bind("127.0.0.1:0")?;
        let host = socket.local_addr()?.to_string();
        let token = random_token()?;
        let mut command = Command::new(&php);
        command.env_remove("SURFACE_WEB_SOCKET");
        #[cfg(target_os = "linux")]
        let bridge = if config.native.is_empty() {
            None
        } else {
            let bridge = web_plugins::Bridge::start(config.native.clone())?;
            command.env("SURFACE_WEB_SOCKET", &bridge.socket);
            Some(bridge)
        };
        command
            .arg("-n")
            .args(["-d", "upload_max_filesize=64M", "-d", "post_max_size=72M"])
            .arg("-S")
            .arg(&host)
            .arg("-t")
            .arg(&public)
            .arg(&router)
            .current_dir(project)
            .env_remove("SURFACE_RELOAD_STATE_FILE")
            .env_remove("SURFACE_HYBRID_URL")
            .env_remove("PHP_CLI_SERVER_WORKERS")
            .env("SURFACE_WEB_HOST", &host)
            .env("SURFACE_WEB_TOKEN", &token)
            .env("SURFACE_WEB_PUBLIC", &public)
            .env("SURFACE_WEB_ENTRY", &entry);
        #[cfg(target_os = "linux")]
        parent_death_signal(&mut command);
        drop(socket);
        let mut backend = Backend {
            child: command.spawn()?,
            host,
            token,
            #[cfg(target_os = "linux")]
            _bridge: bridge,
        };
        let deadline = Instant::now() + Duration::from_secs(5);
        while Instant::now() < deadline {
            if backend.child.try_wait()?.is_some() {
                break;
            }
            if TcpStream::connect(&backend.host).is_ok() {
                return Ok(backend);
            }
            thread::sleep(Duration::from_millis(30));
        }
    }
    Err("PHP server failed to start".into())
}

#[cfg(target_os = "linux")]
fn parent_death_signal(command: &mut Command) {
    use std::os::unix::process::CommandExt;
    extern "C" {
        fn prctl(option: c_int, ...) -> c_int;
        fn getppid() -> c_int;
    }
    let parent = std::process::id() as c_int;
    unsafe {
        command.pre_exec(move || {
            // PR_SET_PDEATHSIG, SIGKILL: also stop PHP if the launcher is killed.
            if prctl(1, 9 as c_int, 0usize, 0usize, 0usize) != 0 {
                return Err(std::io::Error::last_os_error());
            }
            if getppid() != parent {
                return Err(std::io::Error::other("launcher exited"));
            }
            Ok(())
        });
    }
}

fn request(backend: &Backend, path: &str, cookie: Option<&str>) -> Result<String> {
    let mut stream = TcpStream::connect(&backend.host)?;
    stream.set_read_timeout(Some(Duration::from_secs(15)))?;
    stream.set_write_timeout(Some(Duration::from_secs(5)))?;
    let mut message = format!(
        "GET {path} HTTP/1.1\r\nHost: {}\r\nConnection: close\r\n",
        backend.host
    );
    if let Some(cookie) = cookie {
        message.push_str(&format!("Cookie: {cookie}\r\n"));
    }
    message.push_str("\r\n");
    stream.write_all(message.as_bytes())?;
    // Only inspect response headers; application body may be binary or large.
    let mut header = Vec::new();
    let mut byte = [0u8; 1];
    while header.len() < 64 * 1024 && stream.read(&mut byte)? != 0 {
        header.push(byte[0]);
        if header.ends_with(b"\r\n\r\n") {
            return Ok(String::from_utf8_lossy(&header).into_owned());
        }
    }
    Err("incomplete HTTP response headers".into())
}

fn status(headers: &str) -> Result<u16> {
    Ok(headers
        .lines()
        .next()
        .ok_or("missing status")?
        .split_whitespace()
        .nth(1)
        .ok_or("missing status code")?
        .parse()?)
}

fn check(backend: &Backend) -> Result<()> {
    if status(&request(backend, "/", None)?)? != 403 {
        return Err("unauthenticated request was not denied".into());
    }
    let headers = request(backend, &launch_path(&backend.token), None)?;
    if status(&headers)? != 303 {
        return Err("launch handshake failed".into());
    }
    let cookie = headers
        .lines()
        .find_map(|line| {
            let (key, value) = line.split_once(':')?;
            key.eq_ignore_ascii_case("set-cookie")
                .then(|| value.trim().split(';').next().unwrap_or(""))
        })
        .ok_or("missing launch cookie")?;
    let code = status(&request(backend, "/", Some(cookie))?)?;
    if !(200..400).contains(&code) {
        return Err(format!("application returned HTTP {code}").into());
    }
    println!("Surface web check passed (HTTP {code})");
    Ok(())
}

type Ptr = *mut c_void;
type GetPtr = unsafe extern "C" fn(Ptr) -> Ptr;
type DecisionIgnore = unsafe extern "C" fn(Ptr);

struct Navigation {
    origin: String,
    action: GetPtr,
    request: GetPtr,
    uri: unsafe extern "C" fn(Ptr) -> *const c_char,
    ignore: DecisionIgnore,
}

fn own_origin(uri: &str, origin: &str) -> bool {
    uri == origin
        || uri
            .strip_prefix(origin)
            .is_some_and(|tail| tail.starts_with('/'))
}

unsafe extern "C" fn policy(_: Ptr, decision: Ptr, kind: c_int, data: Ptr) -> c_int {
    let nav = &*(data as *const Navigation);
    // Navigation and new-window decisions; response decisions are left to WebKit.
    if kind == 1 {
        (nav.ignore)(decision);
        return 1;
    }
    if kind != 0 {
        return 0;
    }
    let action = (nav.action)(decision);
    let request = if action.is_null() {
        std::ptr::null_mut()
    } else {
        (nav.request)(action)
    };
    let uri = if request.is_null() {
        std::ptr::null()
    } else {
        (nav.uri)(request)
    };
    if !uri.is_null()
        && CStr::from_ptr(uri)
            .to_str()
            .is_ok_and(|uri| own_origin(uri, &nav.origin))
    {
        return 0;
    }
    (nav.ignore)(decision);
    1
}

unsafe extern "C" fn destroyed(_: Ptr, data: Ptr) {
    let quit: unsafe extern "C" fn() = *(data as *const unsafe extern "C" fn());
    quit();
}

unsafe fn symbol<T: Copy>(library: &Library, name: &[u8]) -> Result<T> {
    Ok(*library.get::<T>(name)?)
}

// Loopback cookies are not scoped to a port. Never share a cookie jar
// between applications, even if they have the same title or cookie name.
unsafe fn web_context(webkit: &Library, gobject: &Library, project: &Path) -> Result<Ptr> {
    #[cfg(unix)]
    use std::os::unix::fs::DirBuilderExt;
    let data = env::var_os("XDG_DATA_HOME")
        .map(PathBuf::from)
        .filter(|p| p.is_absolute())
        .or_else(|| env::var_os("HOME").map(|home| PathBuf::from(home).join(".local/share")))
        .ok_or("missing application data directory")?;
    let digest: unsafe extern "C" fn(c_int, *const u8, isize) -> *mut c_char =
        symbol(gobject, b"g_compute_checksum_for_data")?;
    let free: unsafe extern "C" fn(*mut c_char) = symbol(gobject, b"g_free")?;
    let path = project.as_os_str().as_encoded_bytes();
    let hash = digest(2, path.as_ptr(), path.len() as isize); // G_CHECKSUM_SHA256
    if hash.is_null() {
        return Err("cannot identify WebKit profile".into());
    }
    let profile = data
        .join("surfacephp/web")
        .join(CStr::from_ptr(hash).to_string_lossy().as_ref());
    free(hash);
    let mut builder = fs::DirBuilder::new();
    #[cfg(unix)]
    builder.mode(0o700);
    builder.recursive(true).create(&profile)?;
    let base = CString::new(profile.as_os_str().as_encoded_bytes())?;
    let cache = CString::new(profile.join("cache").as_os_str().as_encoded_bytes())?;
    let cookies = CString::new(
        profile
            .join("cookies.sqlite")
            .as_os_str()
            .as_encoded_bytes(),
    )?;
    let manager: unsafe extern "C" fn(*const c_char, ...) -> Ptr =
        symbol(webkit, b"webkit_website_data_manager_new")?;
    let create: GetPtr = symbol(webkit, b"webkit_web_context_new_with_website_data_manager")?;
    let cookie_manager: GetPtr = symbol(webkit, b"webkit_web_context_get_cookie_manager")?;
    let persist: unsafe extern "C" fn(Ptr, *const c_char, c_int) =
        symbol(webkit, b"webkit_cookie_manager_set_persistent_storage")?;
    let unref: unsafe extern "C" fn(Ptr) = symbol(gobject, b"g_object_unref")?;
    let store = manager(
        c"base-data-directory".as_ptr(),
        base.as_ptr(),
        c"base-cache-directory".as_ptr(),
        cache.as_ptr(),
        std::ptr::null::<c_char>(),
    );
    if store.is_null() {
        return Err("cannot create WebKit storage".into());
    }
    let context = create(store);
    unref(store);
    if context.is_null() {
        return Err("cannot create WebKit context".into());
    }
    persist(cookie_manager(context), cookies.as_ptr(), 1); // WEBKIT_COOKIE_PERSISTENT_STORAGE_SQLITE
    Ok(context)
}

fn window(backend: &Backend, title: &str, project: &Path) -> Result<()> {
    let title = CString::new(title)?;
    let url = CString::new(format!(
        "http://{}{}",
        backend.host,
        launch_path(&backend.token)
    ))?;
    unsafe {
        // GTK's main loop can return while WebKit's VBlankMonitor and other
        // workers are still running. Keep their code mapped until process exit.
        use std::mem::ManuallyDrop;
        let gtk = ManuallyDrop::new(Library::new("libgtk-3.so.0")?);
        let webkit = ManuallyDrop::new(Library::new("libwebkit2gtk-4.1.so.0")?);
        let gobject = ManuallyDrop::new(Library::new("libgobject-2.0.so.0")?);
        let init: unsafe extern "C" fn(Ptr, Ptr) -> c_int = symbol(&gtk, b"gtk_init_check")?;
        if init(std::ptr::null_mut(), std::ptr::null_mut()) == 0 {
            return Err("GTK display unavailable (use --check for headless checks)".into());
        }
        let new_window: unsafe extern "C" fn(c_int) -> Ptr = symbol(&gtk, b"gtk_window_new")?;
        let set_title: unsafe extern "C" fn(Ptr, *const c_char) =
            symbol(&gtk, b"gtk_window_set_title")?;
        let set_size: unsafe extern "C" fn(Ptr, c_int, c_int) =
            symbol(&gtk, b"gtk_window_set_default_size")?;
        let new_view: GetPtr = symbol(&webkit, b"webkit_web_view_new_with_context")?;
        let unref: unsafe extern "C" fn(Ptr) = symbol(&gobject, b"g_object_unref")?;
        let load: unsafe extern "C" fn(Ptr, *const c_char) =
            symbol(&webkit, b"webkit_web_view_load_uri")?;
        let add: unsafe extern "C" fn(Ptr, Ptr) = symbol(&gtk, b"gtk_container_add")?;
        let show: unsafe extern "C" fn(Ptr) = symbol(&gtk, b"gtk_widget_show_all")?;
        let main: unsafe extern "C" fn() = symbol(&gtk, b"gtk_main")?;
        let quit: unsafe extern "C" fn() = symbol(&gtk, b"gtk_main_quit")?;
        let connect: unsafe extern "C" fn(
            Ptr,
            *const c_char,
            Ptr,
            Ptr,
            Ptr,
            c_int,
        ) -> std::ffi::c_ulong = symbol(&gobject, b"g_signal_connect_data")?;
        let mut nav = Navigation {
            origin: format!("http://{}", backend.host),
            action: symbol(
                &webkit,
                b"webkit_navigation_policy_decision_get_navigation_action",
            )?,
            request: symbol(&webkit, b"webkit_navigation_action_get_request")?,
            uri: symbol(&webkit, b"webkit_uri_request_get_uri")?,
            ignore: symbol(&webkit, b"webkit_policy_decision_ignore")?,
        };
        let window = new_window(0);
        let context = web_context(&webkit, &gobject, project)?;
        let view = new_view(context);
        unref(context);
        if window.is_null() || view.is_null() {
            return Err("could not create GTK window or WebKit view".into());
        }
        set_title(window, title.as_ptr());
        set_size(window, 1100, 760);
        connect(
            window,
            c"destroy".as_ptr(),
            destroyed as *const () as Ptr,
            &quit as *const _ as Ptr,
            std::ptr::null_mut(),
            0,
        );
        connect(
            view,
            c"decide-policy".as_ptr(),
            policy as *const () as Ptr,
            &mut nav as *mut _ as Ptr,
            std::ptr::null_mut(),
            0,
        );
        add(window, view);
        load(view, url.as_ptr());
        show(window);
        main();
    }
    Ok(())
}

fn run() -> Result<()> {
    let mut project = None;
    let mut headless = false;
    for arg in env::args_os().skip(1) {
        if arg == "--check" && !headless {
            headless = true;
        } else if project.is_none() && !arg.to_string_lossy().starts_with('-') {
            project = Some(PathBuf::from(arg));
        } else {
            return Err("usage: surface-web [--check] <project>".into());
        }
    }
    let project = project
        .ok_or("usage: surface-web [--check] <project>")?
        .canonicalize()?;
    let config_path = env::var_os("SURFACE_WEB_CONFIG")
        .map(PathBuf::from)
        .unwrap_or_else(|| project.join("surface.web.json"));
    let config: Config = serde_json::from_slice(&fs::read(config_path)?)?;
    if !matches!(config.mode.as_str(), "web" | "hybrid") {
        return Err("surface.web.json mode must be web or hybrid".into());
    }
    let backend = start_backend(&project, &config)?;
    if config.mode == "hybrid" {
        let entry = within(&project, Path::new("app.php"))?;
        let mut runner = Command::new(env::current_exe()?.with_file_name("surface.bin"));
        runner.current_dir(&project).env(
            "SURFACE_HYBRID_URL",
            format!("http://{}{}", backend.host, launch_path(&backend.token)),
        );
        if headless {
            check(&backend)?;
            runner.arg("--check");
        }
        #[cfg(target_os = "linux")]
        parent_death_signal(&mut runner);
        let status = runner.arg(entry).status()?;
        if !status.success() {
            return Err(format!("Native hybrid host stopped: {status}").into());
        }
        return Ok(());
    }
    if headless {
        check(&backend)
    } else {
        window(&backend, &config.title, &project)
    }
}

fn main() {
    if let Err(error) = run() {
        eprintln!("surface-web: {error}");
        std::process::exit(1);
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    #[ignore = "requires SURFACE_PHP_BIN and SURFACE_WEB_ROUTER"]
    fn backend_http() {
        let project = env::temp_dir().join(format!("surface-web-test-{}", random_token().unwrap()));
        struct Temp(PathBuf);
        impl Drop for Temp {
            fn drop(&mut self) {
                let _ = fs::remove_dir_all(&self.0);
            }
        }
        fs::create_dir(&project).unwrap();
        let project = Temp(project);
        fs::create_dir(project.0.join("public")).unwrap();
        fs::write(project.0.join("public/test.js"), "console.log('ok');").unwrap();
        fs::write(
            project.0.join("public/index.php"),
            r#"<?php
if ($_SERVER['SCRIPT_NAME'] !== '/index.php') { http_response_code(500); exit; }
session_start();
if ($_SERVER['REQUEST_METHOD'] === 'POST') { $_SESSION['value'] = $_POST['value']; }
echo $_SESSION['value'] ?? 'initial';
"#,
        )
        .unwrap();
        let config = Config {
            mode: "web".into(),
            public: "public".into(),
            entry: "index.php".into(),
            title: "Test".into(),
            native: Default::default(),
        };
        let backend = start_backend(&project.0, &config).unwrap();
        check(&backend).unwrap();
        for target in [
            "%2F%2Fexample.org",
            "%2F%5Cexample.org",
            "%2F%0A",
            "https://example.org",
        ] {
            let path = format!("{}?to={target}", launch_path(&backend.token));
            assert_eq!(
                status(&request(&backend, &path, None).unwrap()).unwrap(),
                400
            );
        }
        let headers = request(&backend, &launch_path(&backend.token), None).unwrap();
        let gate = headers
            .lines()
            .find_map(|line| {
                line.strip_prefix("Set-Cookie: ")
                    .map(|value| value.split(';').next().unwrap())
            })
            .unwrap();
        let exchange = |message: String| {
            let mut stream = TcpStream::connect(&backend.host).unwrap();
            stream
                .set_read_timeout(Some(Duration::from_secs(5)))
                .unwrap();
            stream.write_all(message.as_bytes()).unwrap();
            let mut result = String::new();
            stream.read_to_string(&mut result).unwrap();
            result
        };
        let bad_host = exchange(format!(
            "GET / HTTP/1.1\r\nHost: localhost\r\nCookie: {gate}\r\nConnection: close\r\n\r\n"
        ));
        assert_eq!(status(&bad_host).unwrap(), 403);
        let asset = exchange(format!(
            "GET /test.js HTTP/1.1\r\nHost: {}\r\nCookie: {gate}\r\nConnection: close\r\n\r\n",
            backend.host
        ));
        assert_eq!(status(&asset).unwrap(), 200);
        assert!(asset.ends_with("console.log('ok');"));
        let post = exchange(format!("POST /form?q=1 HTTP/1.1\r\nHost: {}\r\nCookie: {gate}\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: 11\r\nConnection: close\r\n\r\nvalue=hello", backend.host));
        assert_eq!(status(&post).unwrap(), 200);
        assert!(post.ends_with("hello"));
        let session = post
            .lines()
            .find_map(|line| {
                line.strip_prefix("Set-Cookie: PHPSESSID=")
                    .map(|value| value.split(';').next().unwrap())
            })
            .unwrap();
        let next = exchange(format!("GET /other HTTP/1.1\r\nHost: {}\r\nCookie: {gate}; PHPSESSID={session}\r\nConnection: close\r\n\r\n", backend.host));
        assert!(next.ends_with("hello"));
    }

    #[test]
    fn navigation_is_origin_scoped() {
        let origin = "http://127.0.0.1:12345";
        assert!(own_origin(origin, origin));
        assert!(own_origin(&format!("{origin}/page?q=1"), origin));
        assert!(!own_origin("http://127.0.0.1:12346/", origin));
        assert!(!own_origin(&format!("{origin}@example.com/"), origin));
        assert!(!own_origin("https://example.com/", origin));
    }

    #[test]
    fn tokens_are_random() {
        let token = random_token().unwrap();
        assert_eq!(token.len(), 64);
        assert_ne!(token, random_token().unwrap());
    }
}
