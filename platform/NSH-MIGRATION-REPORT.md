# NSH migration report — platform packaging (platform/ + scripts/)

Historical report for the initial migration to the 0.8.0 development
revision. The current dependency pin is the official v0.9.0 release
(`24aaed6cad66d4456cbaae5145694dd9c1aafae0`).

Scope: packaging/build scripts only. **No edits** to root `Cargo.toml`, `Cargo.lock`,
`runtime/`, or `nsh-backend/`. Runtime API coordination is in §4.

## 1. What changed (Makepad → NSH)

- **Android** (`platform/android/*`, `scripts/build-android-sdk.sh`)
  - No Makepad clone, no `MAKEPAD_SOURCE`, no `makepad-platform` patching, no
    `MAKEPAD=use_gles_3`, no `assets/makepad/...`, no `Makepad-LICENSE`, no
    `dev.makepad.android`, no `libmakepad.so`, no `MakepadActivity`, no
    `Java_dev_makepad_android_MakepadNative_activityOnCreate`, no `switchActivity`.
  - Removed `makepad-android-lifecycle.patch`, `makepad-android-glsl.patch`,
    `makepad-x86_64.patch`.
  - `SurfaceActivity` now extends `android.app.Activity`, hosts `com.longbridge.nsh.NshView`,
    extracts the PHP app, installs the native plugin host, then starts SurfacePHP
    on NSH (§4.1). Existing uncommitted native-plugin-host work is preserved.
  - Added `platform/android/SurfaceBridge.java` (package `com.longbridge.nsh`) to read
    package-private `NshView.handle` and call package-private `NshView.ownSystemBars`.
  - **NSH Android, not Makepad**: pinned `nsh-platform-android` rev
    `1a0f0f66d708900e28e244221ee148e597ca2c87`; clones NSH (not Makepad) or `NSH_SOURCE`;
    Java from `crates/nsh-platform-android/java/com/longbridge/nsh`; **no Makepad `res`**;
    native lib **`libnsh.so`** per ABI + `libphp.so`. JNI verified (§4.1).
  - Removed Android Makepad `res` copying; `export-template.py`/`build-prebuilt-apk.sh`
    carry no `assets/makepad`, `Makepad-LICENSE`, `libmakepad.so`.
- **iOS/iPadOS/tvOS** (`platform/apple/*`)
  - Removed `MAKEPAD=apple_bundle`, Makepad `makepad/<crate>/resources` staging,
    `cargo metadata` Makepad resource copy, `gui::app_main()`, Makepad `apple_sim`
    notes, and the `cargo metadata | prepare-app.py` pipe. `prepare-app.py` no
    longer reads stdin. Packaging stages `surface` + `surface-app/...` + PHP-less
    static PHP; `Info.plist` unchanged; `cargo build --bin surface`.
- **macOS** (`platform/macos/*`)
  - Removed `MAKEPAD=apple_bundle MAKEPAD_PACKAGE_DIR=.`, `makepad-*` resource copy,
    `cargo metadata` Makepad pipeline. No `SURFACE_MAKEPAD_PACKAGE_DIR`.
- **Windows** (`platform/windows/*`)
  - Removed `SURFACE_MAKEPAD_PACKAGE_DIR`, `makepad-resources`, `makepad-*` crate
    resource copy, `$root/resources`→`makepad-resources`, and now-unused
    `cargo metadata`. `surface-app.exe` packaging unchanged. No `SURFACE_MAKEPAD_PACKAGE_DIR`.
- **Linux** (`platform/linux/*`, `scripts/*`)
  - No Makepad remained; preserved parent edits removing `makepad-resources`
    (`scripts/build-linux-sdk.sh`, `scripts/surface-cli.sh`, `scripts/app-launcher.sh`).
- **READMEs** updated to NSH; no script builds or references Makepad.

## 2. No silent Makepad builds

`grep -ri makepad platform/ scripts/` → only negative statements and no
`makepad-*.patch`. `scripts/build-android-sdk.sh`, `platform/android/build-apk.sh`
clone only `https://github.com/longbridge/nsh`. Android builds **`cargo rustc ... --crate-type cdylib`**
with no `patch.crates-io.makepad-platform`; it then **fails explicitly** if `libnsh.so`
is not produced or required JNI is missing. `cargo`'s own `--locked`/graph errors
surface; nothing falls back to Makepad.

## 3. NSH version

SurfacePHP `Cargo.toml` pins `nsh`/`nsh-platform-{linux,macos,windows,ios,android}`
rev `1a0f0f66d708900e28e244221ee148e597ca2c87`; NSH crate `0.8.0`.
Packaging uses the same rev. `nsh_app_root` (`nsh-platform-android::root!`) is
**`#[cfg(feature="dev")]`-only and is NOT relied on** (system note). The workable
release contract is public `nsh::run_root(handle, root)` (§4.1).

## 4. Runtime API to coordinate (report; not implemented here)

### 4.1 Android — NSH `nsh-platform-android` + SurfacePHP JNI (libnsh.so)

Upstream NSH Android (rev `1a0f0f6`) facts:

- Crate `nsh-platform-android`, lib name **`nsh`**, `crate-type=["cdylib","rlib"]`;
  app is packaged as **`libnsh.so`**; `com.longbridge.nsh.Native` `System.loadLibrary("nsh")`.
- Java package `com.longbridge.nsh`; `NshView(Context)`; `NshView.handle` is
  **package-private `long`** (hence `SurfaceBridge` in that package).
- `Native.runRust(long)` → `Java_com_longbridge_nsh_Native_runRust`; NSH
  `nsh_platform_android::main!($root)` emits it; **`main!` needs no `nsh_app_root`.**
- `nsh_platform_android::run_root(handle: jlong, root: nsh_engine::Root)` public;
  `set_runtime(handle, Option<tokio::runtime::Handle>)` public; call on UI thread,
  view alive; `JNI_OnLoad` initializes. `root!`/`nsh_app_root` is **dev-only**.
- `nsh_platform_android::app!`/`ui_sets!`, `set_ui_sets`, `components!`.
- `NshView.runRustApp(String dir)` (Contract B alt) sets `assetApk=dir+"/assets/"`
  then `Native.runRust`. Package-private `assetDir`/`assetApk`; **no public asset
  setter**. Assets: SurfacePHP relies on **absolute image paths**; NSH `asset:/...`
  not used. (See system note.)
- `nsh-platform-android` has no Makepad resource tree; minSdk 26 (SurfacePHP keeps 33);
  targetSdk 35 upstream (SurfacePHP keeps 36); `android:extractNativeLibs="true"`.

**Chosen contract (Contract A; matches parent), packaging verifies it:**

Java (implemented in `platform/android`, package `dev.surfacephp.app`):
```java
private native void nativeInstallPluginHost(boolean install);   // existing SurfacePHP
private native boolean startSurface(long handle, String entryPath); // -> see JNI
// view = new NshView(...); setContentView(view);
// nativeInstallPluginHost(true);            // before PHP/NSH
// boolean ok = startSurface(SurfaceBridge.handleOf(view), extractedAppPhp);
// throw on failure; PHP app extracted BEFORE NSH render thread starts.
```
JNI symbol `Java_dev_surfacephp_app_SurfaceActivity_startSurface`
`(JNIEnv*, jobject /*SurfaceActivity*/, jlong handle, jstring entryPath) -> jboolean`
in **`libnsh.so`**. Runtime should: install/already-installed plugin host, then
`surface_php_start(entry)`, `nsh::run_root(handle, root)`; **return false / throw on
failure**; never assume `nsh_app_root`. Also keep
`Java_dev_surfacephp_app_SurfaceActivity_nativeInstallPluginHost`.
Parent `Cargo.toml` already has `[target.'cfg(target_os="android")'.dependencies] nsh = { package="nsh-platform-android", ... }`;
runtime must expose the symbol and build the `surface` lib as `cdylib` named `nsh`
(currently `surface` emits `libsurface.so`; packaging renames it to `libnsh.so`,
but **JNI symbols must exist inside** — packaging does not inject them).
**Packaging verification** (`platform/android/build-apk.sh`, `verify-apk.py`) requires
`JNI_OnLoad`, `Java_com_longbridge_nsh_Native_create`, `nativeInstallPluginHost`,
`startSurface`, and `libnsh.so→libphp.so`, and fails explicitly otherwise.
**Contract B** (`view.runRustApp(dir)` → `Native.runRust` + `Java_..._runRust`, entry
via a prior native `nativePrepareApp`) is upstream-native; packaging can be switched
to it once runtime chooses it. `com.longbridge.nsh` app id stays `dev.surfacephp.app`.

**Currently blocked (explicit, not silent):** root Cargo pins `nsh` but SurfacePHP
`runtime/` does not yet implement the Android `surface_php_start`+`nsh::run_root`
glue / `Java_..._startSurface`, and emits `libsurface.so`. The Android script no
longer builds Makepad; it fails at `cargo`/symbol verification with a precise message.
Also `nsh-core` is currently duplicated (root pins `nsh-platform-*` rev `1a0f0f6`
while `nsh-backend` uses unpinned `nsh-core`; `cargo check --locked` can't re-lock).
**Required to finish Android:** runtime provide `libnsh.so` + above JNI; unify
`nsh-core` rev for `nsh-backend`; NDK + Android SDK 36 + a target device. 

### 4.2 iOS / iPadOS / tvOS — NSH `nsh-platform-ios`

`nsh_platform_ios::run_app(AppSource::Rust(root), AppOptions) -> !`
**must be called on the main thread** before other UIKit use; no desktop args; drives
`UIApplication::main(None, Some(&delegate), mtm)`; NSH `AppDelegate`; `AppSource::Rust`;
**no Makepad `gui::app_main`, no `MAKEPAD=apple_bundle`, no Makepad resource tree,
no `apple_sim`.** `AppOptions{trace, asset_base, support_dir, cache, fps, host}`.
`tvOS` needs Rust nightly `build-std` + `tvOS` SDK (unchanged).
SurfacePHP `surface` bin reads `<exe-dir>/surface-app/app/main.php`, `SURFACE_DATA_DIR`,
static PHP; bundle read-only. **Packaging no longer stages Makepad resources.**
Runtime already calls `nsh_platform_ios::run_app`; nothing further for packaging,
but full migration needs macOS + Xcode to build/verify (not runnable on this Linux host).
**No Makepad; explicit platform requirement: macOS host + Xcode SDK + `nsh-platform-ios`.**

### 4.3 macOS — NSH `nsh-platform-macos`

`nsh_platform_macos::run_app(AppSource::Rust, AppOptions) -> ExitCode`
**must be called on main thread**; NSH owns `NSApplication`, delegate, window;
`AppOptions{app_id, title, size, icon, ...}`. `nsh-macos-app` release runner exists.
**No `MAKEPAD=apple_bundle`, `MAKEPAD_PACKAGE_DIR`, `makepad-*` resources, no
`SURFACE_MAKEPAD_PACKAGE_DIR`.** App bundle needs `CFBundleExecutable`, `CFBundleIdentifier`,
`CFBundleName`, `CFBundlePackageType=APPL`, `LSMinimumSystemVersion`, rpath `@executable_path/../Frameworks`;
SurfacePHP uses `surface` launcher → `surface.bin`. Runtime already calls `nsh_platform_macos::run_app`.
**Packaging migrated; full verification needs a macOS host + Xcode.** `SURFACE_APP_ID` set.

### 4.4 Windows — NSH `nsh-platform-windows`

`nsh_platform_windows::run_app(AppSource::Rust, AppOptions) -> ExitCode`; `AppOptions{app_id,
title, size, icon, ...}`; Win32/Direct3D; no `windows_subsystem` change here.
`surface-app` packaged app `packaged_windows_main` (`app`, `app-id`, `app-name`, `sdk`, `ext`, `php.ini`).
**No `SURFACE_MAKEPAD_PACKAGE_DIR`, no `makepad-resources`.** Runtime already calls
`nsh_platform_windows::run_app`. **Packaging migrated; full verification needs a
Windows host + MSVC + `nsh-platform-windows`.** 

### 4.5 Linux — NSH `nsh-platform-linux`

`nsh_platform_linux::run_app(AppSource::Rust, AppOptions{app_id,title,size,...})`.
No renderer resources; parent already removed `makepad-resources`. 

## 5. Feasibility / not fully verifiable on this host

- **Syntax checks passed**: `bash -n` on all owned shell scripts; `python3 -m py_compile`
  on owned Python; **Java** `javac --release 8` of `SurfaceActivity`, `SurfacePlugin`,
  `SurfaceBridge` + NSH `com.longbridge.nsh` against Android 36 `android.jar` (only
  upstream `--release 8` obsolescence warnings).
- **No PowerShell** on host → PS1 syntax not executed.
- **Real builds not run end-to-end**: parent runtime/root manifest currently don't
  produce a buildable `nsh`-linked `libnsh.so` (§4.1) and the repo has no NDK; Apple
  needs macOS/Xcode; Windows needs Windows/MSVC. No `makepad` fallback exists; nothing
  pretends to build Makepad. Where a platform can't complete, scripts **fail explicitly**
  with the precise missing requirement (see §4.1 symbol check + `NSH_SOURCE`/`NSH_ANDROID_*`/PHP/`ANDROID_*` checks).
- **`Cargo.lock` note:** parent pinned `nsh-platform-*` to rev `1a0f0f6`; `nsh-backend`
  uses unpinned `nsh-core`, so two `nsh-core` copies exist and `cargo check --locked`
  cannot re-lock. Lock was re-synced; no `makepad` remains. Runtime/root manifest changes
  for §4.1 are left to the parent/runtime owner.
