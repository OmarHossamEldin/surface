# Getting Started

## Install the CLI

Choose one installation method.

### curl

Use Bash on Linux x64 or macOS Apple Silicon, or [Git Bash](https://gitforwindows.org/) on Windows x64:

```sh
curl -fsSL https://surfacephp.com/install | bash
```

On Linux and macOS, add `~/.local/bin` to your `PATH` if needed.
On Windows, open a new PowerShell, Command Prompt or Git Bash window after
installation. The runtime requires the [Visual C++ x64 Redistributable](https://aka.ms/vs/17/release/vc_redist.x64.exe).

### Composer

With PHP 8.4.1+, Composer and Bash (Git Bash on Windows), run:

```sh
composer global require surfacephp/surface
```

If `surface` is not found, add the directory printed by
`composer global config bin-dir --absolute` to your `PATH`.

### Verify the installation

Run `surface --version` after either method. On first use the command downloads
SurfacePHP for your platform, verifies the checksum and saves it locally.
PHP and the native engine are included.

To work in the local dashboard, run `surface studio`. See
[Surface Studio](Surface-Studio.md) for project import and remote builds.

## Create your first app

```sh
surface new hello
surface run hello
```

The starter app opens in a desktop window. Edit the PHP source inside `hello`
and save to reload it. To start with an existing PHP site instead, see
[Web Mode](Hybrid.md).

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

## Package for Linux

Run this from the directory that contains `hello`:

```sh
surface build hello --platform linux --format appimage
```

For a Linux Native app that never uses `WebView`, run
`surface build hello hello-native --without-webview` to omit WebKitGTK and
JavaScriptCore from startup. The default build retains WebView support.
Web and Hybrid apps require their web runtime. Optional NSH features need
`SURFACE_SOURCE_ROOT` for a custom WebView-free runner.

Linux Native Mode uses hardware acceleration by default. Use `surface run hello
--disable-gpu` for software rendering, or `surface build hello hello-cpu
--disable-gpu` to package that choice. This uses Cairo, skips GPU views and
shaders, and disables WebGL and accelerated WebView compositing. It does not
remove WebView from the bundle.

## Live reload

`surface run` watches source changes by default. Native applications
restart their embedded PHP runtime, web apps restart the local WebView
and PHP server, and Android rebuilds and reinstalls the application.
Use `surface run --no-reload` (Windows PowerShell: `-NoReload`) to run
once. Native desktop apps retain
JSON-compatible `Signal` values automatically, including direct changes
to `$signal->value`; persisted application data is retained on every
platform. Signals are matched by declaration and creation order, so edits
to an unrelated line do not reset them. Use `new Signal($value, key: 'name')`
for an explicit stable identity, or `key: false` to opt out. Objects,
incompatible declarations are not restored. Signals accept scalars, arrays,
objects and null; PHP resources are not valid signal values. Web and Android
reloads currently restart in-memory state.

## Update SurfacePHP

```sh
surface update --check
surface update
```

To restore the previous version, run `surface update --rollback`.
`upgrade` is an alias for `update`.

## Build a standalone app on Linux

```sh
surface check hello
surface build hello
./hello.surface/surface
```

The generated app is plain PHP. Composer is optional; an installed
`vendor/` directory is included when bundling. `surface check` renders the
tree and dispatches up to two clicks to the first button, so only use it on
applications where those test actions are safe.

The bundle includes PHP and the engine. Your users don't need to install
SurfacePHP, PHP or Composer. They still need compatible system libraries and
graphics drivers. Review the files you include before distributing the app:
PHP source is not obfuscated or compiled.

Linux packaging supports `--format appimage`, `flatpak`, `pacman`, `deb`
and `rpm`. See [Linux packaging](../../docs/linux-packaging.md).

## Android

To preview your app on a phone, use [Surface Go](Surface-Go.md).
To build an APK on Linux, you need a SurfacePHP installation with the
Android template, Android SDK 36 build tools and a JDK:

```sh
SURFACE_ANDROID_APP_ID=dev.example.hello \
SURFACE_ANDROID_LABEL='Hello' \
surface build hello ./hello.apk --platform android
```

## Examples

To try the [examples](https://github.com/SurfacePHP/surface/tree/main/examples),
run these commands from the root of a SurfacePHP checkout:

```sh
surface run examples/todo
surface run examples/controls
surface run examples/finance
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
surface init --web /path/to/project
surface build /path/to/project
```

Linux Web Mode is verified with Laravel Blade, Symfony Twig and a plain
PHP JavaScript fixture. See [Web Mode](../../docs/web-mode.md).
