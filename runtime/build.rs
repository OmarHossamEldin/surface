use std::{env, process::Command};

fn main() {
    if env::var("CARGO_CFG_TARGET_OS").as_deref() == Ok("android") {
        assert!(
            env::var_os("PHP_CONFIG").is_some() && env::var_os("PHP_LIB_DIR").is_some(),
            "Android builds require ABI-specific PHP_CONFIG and PHP_LIB_DIR"
        );
        println!("cargo:rustc-link-lib=dylib=log");
    }
    let mut build = cc::Build::new();
    build.file("runtime/php_bridge.c");
    if let Some(includes) = env::var_os("PHP_INCLUDE_DIRS") {
        for path in env::split_paths(&includes) {
            build.include(path);
        }
    } else {
        let config = env::var("PHP_CONFIG").unwrap_or_else(|_| "php-config".into());
        let includes = Command::new(&config)
            .arg("--includes")
            .output()
            .expect("php-config or PHP_INCLUDE_DIRS is required to build SurfacePHP");
        assert!(includes.status.success(), "php-config --includes failed");
        for flag in String::from_utf8(includes.stdout)
            .unwrap()
            .split_whitespace()
        {
            if let Some(path) = flag.strip_prefix("-I") {
                build.include(path);
            }
        }
    }
    build.compile("surface_php_bridge");

    if let Ok(path) = env::var("PHP_LIB_DIR") {
        println!("cargo:rustc-link-search=native={path}");
    }
    let kind = env::var("PHP_LINK_KIND").unwrap_or_else(|_| "dylib".into());
    assert!(
        matches!(kind.as_str(), "static" | "dylib"),
        "Invalid PHP_LINK_KIND"
    );
    let name = env::var("PHP_LINK_NAME").unwrap_or_else(|_| "php".into());
    println!("cargo:rustc-link-lib={kind}={name}");
    if let Ok(libs) = env::var("PHP_LINK_LIBS") {
        for library in libs.split_whitespace() {
            println!("cargo:rustc-link-lib={library}");
        }
    }
    println!("cargo:rerun-if-env-changed=PHP_CONFIG");
    println!("cargo:rerun-if-env-changed=PHP_LIB_DIR");
    println!("cargo:rerun-if-env-changed=PHP_INCLUDE_DIRS");
    println!("cargo:rerun-if-env-changed=PHP_LINK_KIND");
    println!("cargo:rerun-if-env-changed=PHP_LINK_NAME");
    println!("cargo:rerun-if-env-changed=PHP_LINK_LIBS");
    println!("cargo:rerun-if-changed=runtime/php_bridge.c");
}
