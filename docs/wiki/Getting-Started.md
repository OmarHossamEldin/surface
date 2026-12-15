# Getting Started

## Hello, SurfacePHP

A complete reactive native counter:

```php
use Surface\{App, Button, Column, Signal, Text};

$count = new Signal(0);
App::run(fn () => new Column('counter', [
    new Text('count', "Count: {$count->value}"),
    new Button('increment', 'Increment', fn () => $count->value++),
]), title: 'Counter', width: 720, height: 480);
```

## Quick start

From the prebuilt Linux SDK directory:

```sh
./surface init hello --native
./surface run hello
./surface build hello --platform linux --format appimage
```

For a Linux Native app that never uses `WebView`, run
`./surface build hello hello-native --without-webview` to omit WebKitGTK and
JavaScriptCore from startup. The default build retains WebView support.
Web and Hybrid apps require their web runtime. Optional NSH features need
`SURFACE_SOURCE_ROOT` for a custom WebView-free runner.

Linux Native Mode uses hardware acceleration by default. Use `surface run hello
--disable-gpu` for software rendering, or `surface build hello hello-cpu
--disable-gpu` to package that choice. This uses Cairo, skips GPU views and
shaders, and disables WebGL and accelerated WebView compositing. It does not
remove WebView from the bundle.

In an existing PHP website, run `surface init --web .` and
run `surface run .`. The source can also live in a separate directory.
The original frontend and PHP framework remain intact.

`surface run` watches source changes by default. Native applications
restart their embedded PHP runtime, web apps restart the local WebView
and PHP server, and Android rebuilds and reinstalls the application.
Use `surface run --no-reload` (Windows PowerShell: `-NoReload`) to run
once. Live reload uses the SDK's bundled PHP. Native desktop apps retain
JSON-compatible `Signal` values automatically, including direct changes
to `$signal->value`; persisted application data is retained on every
platform. Signals are matched by declaration and creation order, so edits
to an unrelated line do not reset them. Use `new Signal($value, key: 'name')`
for an explicit stable identity, or `key: false` to opt out. Objects,
incompatible declarations are not restored. Signals accept scalars, arrays,
objects and null; PHP resources are not valid signal values. Web and Android
reloads currently restart in-memory state.

## SDK updates

For release publishing, upload `installer/install.sh` as `install.sh`
alongside `release-index.json`, `surface-sdk-<target>.zip`, and
`install-<target>.txt` for each supported desktop target.
The text manifest contains the SDK version and lowercase SHA-256 checksum
separated by a space and terminated by a newline. The JSON index remains
the source for SDK updates. Update the repository URL in the installer
and README if the final repository slug differs.

```sh
surface update --check
surface update 0.9.9
surface update
surface update --rollback
```

`upgrade` is an alias for `update`. The updater selects the platform
archive from the configured release index, verifies its SHA-256 and SDK
version, and retains the preceding installation for rollback. Release
publishers configure `release-index-url` in the SDK (or
`SURFACE_RELEASE_INDEX` for development/testing). An index has schema `1`
and a `releases` array; each release contains a `version` and an
`artifacts` object keyed by `linux-x64`, `linux-arm64`, `macos-arm64`,
`macos-x64` or `windows-x64`, with `url` and `sha256` fields. Published
indexes and artifacts use HTTPS. The public release channel is not yet
configured.

Linux builds use a small overlay for NSH 0.9.0's GPU frame-clock bug:
`scripts/cargo-linux.sh` applies the version-pinned patch in a generated
`.surface` directory and keeps `Cargo.lock` and Cargo's upstream checkout
unchanged. Run `bash tests/run-gpu.sh` after building embedded PHP to verify
rendered GPU pixels, native props/events and shader animation.

## Linux SDK and application bundles

```sh
bash scripts/build-linux-runtime.sh
bash scripts/build-linux-sdk.sh
dist/surface-sdk-release/surface new hello
dist/surface-sdk-release/surface run hello
dist/surface-sdk-release/surface check hello
dist/surface-sdk-release/surface build hello
./hello.surface/surface
```

The generated app is plain PHP. Composer is optional; an installed
`vendor/` directory is included when bundling. `surface check` renders the
tree and dispatches up to two clicks to the first button, so only use it on
applications where those test actions are safe.

For an Android build from the same project, use the prebuilt Android
template bundled in the developer SDK. Android SDK 36 build tools and
the JDK are required; Python, Rust, Cargo and the NDK are not:

```sh
SURFACE_ANDROID_APP_ID=dev.example.hello \
SURFACE_ANDROID_LABEL='Hello' \
dist/surface-sdk-release/surface build hello ./hello.apk --platform android
```

The Android template must first be exported using
`scripts/build-android-sdk.sh`; see [Android build prerequisites](../../platform/android/README.md).
Contributors building the runtime from source still need Rust and the NDK.

The SDK and app bundles include the engine, PHP library and SDK. Running
them requires neither system PHP nor Composer or Rust, but still requires
compatible Linux C/C++ runtime, system libraries and graphics drivers.
PHP's transitive extension libraries are bundled, but cross-distribution
compatibility has not been validated. Review the
files you include in a project before distributing it; PHP source is not
obfuscated or compiled.

Linux packaging supports `--format appimage`, `flatpak`, `pacman`, `deb`
and `rpm`. Packaging tools and compatible host/runtime libraries are
required. See [Linux packaging](../../docs/linux-packaging.md).

The Linux runtime build includes SQLite/PDO, cURL, OpenSSL, mbstring,
intl, XML, ZIP, sodium and other common PHP extensions. Build prerequisites
include the development libraries for those extensions.

## Examples

```sh
dist/surface-sdk-release/surface run examples/todo
dist/surface-sdk-release/surface run examples/controls
dist/surface-sdk-release/surface run examples/finance
```

Todo demonstrates state, keyed lists, form inputs and persistent local
storage using the PHP `Storage` API. The same Todo project has passed
NSH interaction tests on Linux and Android x86_64.
Controls demonstrates navigation, sliders,
progress, text sizing and disabled buttons.
Ledger demonstrates a responsive finance dashboard, local persistence,
native Canvas charts and Android plugin integration through Surface Go.

## Web Mode

Existing PHP websites can run locally in a system WebView:

```sh
dist/surface-sdk-release/surface init --web /path/to/project
dist/surface-sdk-release/surface build /path/to/project
```

Linux Web Mode is verified with Laravel Blade, Symfony Twig and a plain
PHP JavaScript fixture. See [Web Mode](../../docs/web-mode.md).
