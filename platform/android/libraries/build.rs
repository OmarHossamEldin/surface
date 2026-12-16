use std::{env, fs, path::PathBuf};

fn main() {
    // These are private nsh-cli modules, not a public Rust crate. Compile
    // them unchanged from the same pinned checkout as the Android runtime.
    println!("cargo:rerun-if-env-changed=NSH_SOURCE");
    let source = PathBuf::from(env::var_os("NSH_SOURCE").expect("Set NSH_SOURCE"))
        .canonicalize()
        .unwrap()
        .join("crates/nsh-cli/src/android");
    let mut modules = String::new();
    for name in [
        "class_file",
        "libraries",
        "library_manifest",
        "library_resources",
    ] {
        let file = source.join(format!("{name}.rs"));
        println!("cargo:rerun-if-changed={}", file.display());
        modules.push_str(&format!("#[path = {file:?}] mod {name};\n"));
    }
    fs::write(
        PathBuf::from(env::var_os("OUT_DIR").unwrap()).join("modules.rs"),
        modules,
    )
    .unwrap();
}
