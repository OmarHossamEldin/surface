# SurfacePHP

**Native apps. Pure PHP. Everywhere.**

SurfacePHP is an experimental, framework-independent application platform
using Rust, Makepad and an embedded Zend Engine. Application code is PHP.
No Electron or WebView is used by the native renderer.

## 0.1.0 preview

| Platform | Native Mode | Web Mode |
| --- | --- | --- |
| Linux x86_64 | Verified | Verified (PHP, Laravel/Blade, Symfony/Twig) |
| Android ARM64 / x86_64 | Verified | Plain PHP verified on x86_64 |
| Windows x64 | Cross-compiled; execution pending | Planned |
| macOS | Build scripts; execution pending | Planned |
| iOS / iPadOS / tvOS | Build scripts; Xcode testing pending | Planned |

This is an early developer preview, not a production-ready cross-platform
release. Android uses development signing; store submission and
cross-distribution Linux compatibility have not been validated.

The Linux prototype supports a dynamic declarative component tree,
keyed native controls, persistent PHP state, and synchronous event dispatch.
Available components are Column, Row, Text, Button, Input, Checkbox,
Slider, Progress and Spacer. The SDK also includes navigation and a small
Reflection-based dependency injection container, plus app-private file and
JSON storage.
Native Mode has been interactively tested on Linux, Android 15 x86_64 and
a physical Android 16 ARM64 device.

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
./surface init hello
./surface run hello
./surface build hello --platform linux --format appimage
```

In an existing PHP website, run `surface init .`, select Web App, and
run `surface run .`. The source can also live in a separate directory.
The original frontend and PHP framework remain intact.

## Development

Requires Rust, Composer, a C compiler, Makepad system dependencies, and a
matching PHP development build with Embed SAPI enabled (`libphp.so`).

```sh
composer install
composer test
PHP_CONFIG=/path/to/php-config PHP_LIB_DIR=/path/to/lib cargo build
LD_LIBRARY_PATH=/path/to/lib target/debug/surface --check examples/counter.php
LD_LIBRARY_PATH=/path/to/lib target/debug/surface examples/counter.php
```

The build-time dependencies are for engine contributors. Prebuilt SDKs
can run without an installed PHP interpreter or Rust toolchain.

### Linux SDK and application bundles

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
template bundled in the developer SDK. Android SDK 36 build tools,
JDK and Python are required; Rust, Cargo and the NDK are not:

```sh
SURFACE_ANDROID_APP_ID=dev.example.hello \
SURFACE_ANDROID_LABEL='Hello' \
dist/surface-sdk-release/surface build hello ./hello.apk --platform android
```

The Android template must first be exported using
`scripts/build-android-sdk.sh`; see [Android build prerequisites](platform/android/README.md).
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
required. See [Linux packaging](docs/linux-packaging.md).

The Linux runtime build includes SQLite/PDO, cURL, OpenSSL, mbstring,
intl, XML, ZIP, sodium and other common PHP extensions. Build prerequisites
include the development libraries for those extensions.

### Examples

```sh
dist/surface-sdk-release/surface run examples/todo
dist/surface-sdk-release/surface run examples/controls
```

Todo demonstrates state, keyed lists, form inputs and persistent local
storage using the PHP `Storage` API. The same Todo project has passed
Android emulator interaction and process-restart persistence tests.
Controls demonstrates navigation, sliders,
progress, text sizing and disabled buttons.

### Verification

```sh
composer test
php tests/todo.php
bash tests/cli.sh dist/surface-sdk-release/surface
dist/surface-sdk-release/surface check tests/runtime
python tests/gui.py
```

The GUI test requires a Wayland session, Xwayland, Python Xlib, ImageMagick,
Tesseract and xauth. It runs real input events on a private X display and
isolated Todo storage; screenshots are saved under `.surface/gui-test/`.

The experimental Android APK can be tested on a separate local emulator:

```sh
bash tests/setup-android-emulator.sh
bash tests/run-android-emulator.sh
```

The setup downloads an Android 35 x86_64 image and emulator into
`.surface/android/`. It uses a separate AVD and ADB port, not a user's
existing emulator. KVM acceleration is required.

### Optional plugins

Native plugins are separate MIT Composer packages. Only installed plugins
are included in application bundles. The Device example is verified on
Linux and Android. See [plugin development](docs/plugins.md).

### Web Mode

Existing PHP websites can run locally in a system WebView:

```sh
dist/surface-sdk-release/surface wrap /path/to/project
dist/surface-sdk-release/surface build /path/to/project
```

Linux Web Mode is verified with Laravel Blade, Symfony Twig and a plain
PHP JavaScript fixture. See [Web Mode](docs/web-mode.md).

## Roadmap

- Extend UI components, styling, focus and accessibility
- Validate Windows, macOS, iOS and tvOS on their target platforms
- Expand Android Web Mode PHP extensions and framework compatibility
- Optional platform plugins, released independently
- Hybrid Native/WebView screens and developer live reload

MIT licensed; bundled dependencies remain under their own licenses.
