#[cfg(not(target_os = "android"))]
fn main() -> std::process::ExitCode {
    #[cfg(target_os = "linux")]
    configure_renderer();
    surface::desktop_main()
}

#[cfg(target_os = "linux")]
fn configure_renderer() {
    use std::{env, fs, path::Path};

    if env::var("SURFACE_DISABLE_GPU").as_deref() == Ok("1") {
        let mut disabled = env::var_os("GDK_DISABLE").unwrap_or_default();
        if !disabled.is_empty() {
            disabled.push(",");
        }
        disabled.push("gl,vulkan");
        env::set_var("GDK_DISABLE", disabled);
        env::set_var("GSK_RENDERER", "cairo");
        return;
    }

    // NSH handles a loaded NVIDIA driver. An installed but inactive ICD can
    // also stall Vulkan enumeration, even on a machine running only Mesa.
    if [
        "GSK_RENDERER",
        "VK_DRIVER_FILES",
        "VK_ICD_FILENAMES",
        "VK_LOADER_DRIVERS_SELECT",
        "VK_LOADER_DRIVERS_DISABLE",
        "GDK_DISABLE",
        "DRI_PRIME",
        "__NV_PRIME_RENDER_OFFLOAD",
    ]
    .iter()
    .any(|key| env::var_os(key).is_some())
        || !Path::new("/usr/share/vulkan/icd.d/nvidia_icd.json").is_file()
        || Path::new("/proc/driver/nvidia/version").exists()
        || Path::new("/dev/nvidiactl").exists()
    {
        return;
    }
    let Ok(devices) = fs::read_dir("/sys/class/drm") else {
        return;
    };
    let mut other_gpu = false;
    for device in devices.flatten() {
        let name = device.file_name();
        let Some(number) = name.to_str().and_then(|s| s.strip_prefix("card")) else {
            continue;
        };
        if number.parse::<u32>().is_err() {
            continue;
        }
        let Ok(vendor) = fs::read_to_string(device.path().join("device/vendor")) else {
            return;
        };
        match vendor.trim() {
            "0x10de" => return,
            "0x1002" | "0x8086" => other_gpu = true,
            _ => {}
        }
    }
    if other_gpu {
        // Before the PHP worker and GTK start; affects only this process and its children.
        env::set_var("GSK_RENDERER", "gl");
    }
}

#[cfg(target_os = "android")]
fn main() {}
