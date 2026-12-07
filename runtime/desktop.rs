#[cfg(not(target_os = "android"))]
fn main() -> std::process::ExitCode {
    surface::desktop_main()
}

#[cfg(target_os = "android")]
fn main() {}
