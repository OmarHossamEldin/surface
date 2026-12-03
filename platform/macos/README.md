# macOS native desktop (experimental)

Source-build and packaging scripts are prepared for a macOS host. They have
not been compiled or run on macOS; neither a GUI test nor an Apple-distributable
artifact exists yet.

## Build the SDK on a Mac

Install Apple Xcode command-line tools (`xcode-select --install`), Python 3,
Rust/Cargo and the native Rust target. Build on a native Apple Silicon or
Intel host (do not mix Rosetta and native toolchains), with the checkout path
free of whitespace.

```sh
rustup target add aarch64-apple-darwin  # Intel: x86_64-apple-darwin
bash platform/macos/build-php.sh
bash platform/macos/build-sdk.sh
```

PHP 8.5.12 is downloaded from php.net and its SHA-256 verified; alternatively
set `PHP_SOURCE_ARCHIVE` to that exact release archive. The build uses the
Apple SDK, a deployment target of macOS 12.0 (not yet tested), and a separate
prefix for each host architecture. It enables the Embed shared SAPI plus PHP
CLI with minimal built-in modules (including JSON, ctype and session). This
does not provide the full Linux SDK extension set (e.g. PDO/SQLite, curl, XML,
OpenSSL, mbstring, intl). It intentionally uses no Homebrew dependencies.
Makepad 1.0.0 and Rust dependencies come from the locked Cargo dependency graph.

The SDK is created at `dist/surface-sdk-macos-arm64` or
`dist/surface-sdk-macos-x86_64`. The template includes a native `.app`, PHP
CLI, `libphp.dylib`, SDK source, project template and Makepad resources.
The linker uses `@rpath/libphp.dylib` and
`@executable_path/../Frameworks`; the SDK builder checks the native architecture,
rejects non-system dylib dependencies and ad-hoc signs the native binaries
and bundle. There is no universal binary or cross-compilation workflow yet.

## Run, check and package

```sh
sdk="$PWD/dist/surface-sdk-macos-$(uname -m)"
"$sdk/surface" new /tmp/MyProject
"$sdk/surface" check /tmp/MyProject
"$sdk/surface" run /tmp/MyProject
SURFACE_MACOS_APP_ID=dev.example.myapp \
SURFACE_MACOS_LABEL="My App" \
    "$sdk/surface" build /tmp/MyProject /tmp/MyApp.app
open /tmp/MyApp.app
```

The SDK command can be used without a Rust toolchain or PHP installation after
building; creating an `.app` requires Python 3 and the macOS `codesign` tool.
Install Composer dependencies in the project beforehand. The packager copies
the project into `Contents/Resources/app`, omitting `.env` files, VCS state and
common build outputs, rejects symlinks, and signs the final app. Native Composer
plugins are currently unsupported by this packager.

The native launcher determines its bundle location at runtime, sets
`SURFACE_AUTOLOAD`, and launches the Rust runtime with the selected PHP entry
point. The template also contains a sample application. The packaged app is
read-only application content; do not store persistent state inside the bundle.
Local ad-hoc signing is for development. Developer ID signing, hardened runtime
and notarization are separate, untested distribution steps.

On macOS, verify the builder's headless checks succeed, then move the SDK
to a different directory and check again. Open the packaged app and confirm the
sample counter renders and changes from 0 to 2 after two clicks. Test on each
architecture before claiming native support.

## System WebKit feasibility

macOS has a system `WKWebView` in the WebKit framework. The existing
`runtime/web.rs` GUI path uses GTK and WebKitGTK and cannot display a macOS
window. A macOS implementation can use native AppKit `NSWindow`, `WKWebView`
and an ephemeral `WKWebsiteDataStore`, with the existing Rust backend
starting the packaged PHP CLI on loopback. Use `WKNavigationDelegate` to
restrict navigation to the authenticated local origin, disallow popups and
stop the backend when the app closes. Linux's `prctl` parent-death handling
also needs a macOS replacement for abnormal launcher exits. Web mode is not
implemented by this SDK.

## Upstream references

- PHP's [Embed SAPI configure](https://github.com/php/php-src/blob/php-8.5.12/sapi/embed/config.m4)
  and [Makefile.global](https://github.com/php/php-src/blob/php-8.5.12/build/Makefile.global)
  define the Darwin `libphp.dylib` target and install name.
- Makepad 1.0.0 [`build.rs`](https://docs.rs/crate/makepad-platform/1.0.0/source/build.rs)
  recognizes `MAKEPAD=apple_bundle`; its
  [`apple_resources.rs`](https://docs.rs/crate/makepad-platform/1.0.0/source/src/os/apple/apple_resources.rs)
  loads fonts and other resources via `NSBundle.resourcePath`.
- Apple documentation:
  [Placing content in a bundle](https://developer.apple.com/documentation/xcode/placing-content-in-a-bundle),
  [run-path dependent libraries](https://developer.apple.com/library/archive/documentation/DeveloperTools/Conceptual/DynamicLibraries/100-Articles/RunpathDependentLibraries.html),
  [WKWebView](https://developer.apple.com/documentation/webkit/wkwebview),
  [WKNavigationDelegate](https://developer.apple.com/documentation/webkit/wknavigationdelegate),
  [WKWebsiteDataStore](https://developer.apple.com/documentation/webkit/wkwebsitedatastore),
  and [notarizing macOS software](https://developer.apple.com/documentation/security/notarizing-macos-software-before-distribution).
