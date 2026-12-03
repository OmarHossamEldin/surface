#[cfg(not(target_os = "android"))]
fn main() {
    surface::desktop_main();
}

#[cfg(target_os = "android")]
fn main() {}
