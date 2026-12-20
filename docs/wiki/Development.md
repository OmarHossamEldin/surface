# Engine development

For your first change, start with [Contributing](Contributing.md).
To build your own app, see [Getting started](Getting-Started.md).

The SDK uses Symfony DependencyInjection 8.2 (PSR-11), Monolog (PSR-3), Guzzle (PSR-18),
League Event (PSR-14), and Flysystem's local storage adapter. SurfacePHP
retains its existing public APIs and atomic, app-private storage writes.
Applications can supply their own PSR container, logger, event dispatcher and
preview HTTP client without depending on a PHP framework.

Source SDK builds require PHP 8.4.1+ and Composer; production SDKs and packaged apps
include the locked runtime dependencies, without PHPUnit or Composer.

Use Symfony's standalone `ContainerBuilder` to configure services,
aliases and autowiring, then compile it and pass it to `App::setContainer()`.
`App::container()` exposes the PSR-11 interface. The former custom
`Surface\Container` API has been removed in the developer preview.

## Development

Requires Rust, Composer, a C compiler, GTK 4 and WebKitGTK 6.0 on Linux, and a
matching PHP development build with Embed SAPI enabled (`libphp.so`).

```sh
git clone --recurse-submodules https://github.com/SurfacePHP/surface.git
cd surface
composer install
composer test
composer analyze
composer lint
composer format
composer fix
PHP_CONFIG=/path/to/php-config PHP_LIB_DIR=/path/to/lib bash scripts/cargo-linux.sh build
LD_LIBRARY_PATH=/path/to/lib target/debug/surface --check examples/counter.php
LD_LIBRARY_PATH=/path/to/lib target/debug/surface examples/counter.php
LD_LIBRARY_PATH=/path/to/lib target/debug/surface --nsh-api
```

The official plugins and Surface Go are separate repositories pinned as Git
submodules. After updating the SDK checkout, run `git submodule update --init --recursive`.
Access to the private repositories is required while development is private.

Mago provides static analysis, linting and PER-CS formatting.
`composer analyze` checks SDK types, `composer lint` checks code
and formatting, `composer format` rewrites formatting, and
`composer fix` applies safe lint fixes and formats the code.
`composer check` also runs PHPUnit.

The build-time dependencies are for engine contributors. Prebuilt SDKs
can run without an installed PHP interpreter or Rust toolchain.

## Verification

GitHub Actions runs the PHP checks on pushes and pull requests. Native SDK
verification runs on relevant pull requests or manually from the Actions tab:

| Workflow | Checks and artifacts |
| --- | --- |
| PHP tests | PHP 8.4/8.5, PHPUnit, Mago |
| Native SDK verification | Linux Rust tests, Xvfb, installer and standalone Web Mode bundle; Linux and Windows native windows, CLI and SDK archives |
| Apple native SDK smoke | macOS native window and iOS simulator smoke; macOS SDK archive |
| Android native verification | Both Android ABIs, emulator touch and lifecycle tests; optional Surface Go pairing and reload |

Each desktop job upgrades a disposable SDK with a simulated older version
from the generated ZIP, checks its native catalog and template, then rolls back.
SDK archives include a SHA-256 installer manifest and a target-specific release
index. They are private Actions artifacts, not published releases. To test the
optional Surface Go job, configure `SURFACE_REPO_READ_TOKEN` with read-only
Contents access to the SDK, Go, plugin-skeleton and all 34 plugin repositories. The standard
native jobs do not require cross-repository credentials. For private desktop
archives, manually run both desktop workflows with `private_plugins` enabled.
This builds separate native libraries and tests on-demand loading from a
clean SDK. Select PHP packages with Composer. Use `surface_go` for Android.

### Private preview installation

With `gh` authenticated to the private repository, use the [one-line installer](../../README.md#installation).
From a source checkout, the equivalent command is:

```sh
sh installer/install.sh --private
surface new hello
surface check hello
```

Linux and macOS use `~/.local/bin/surface`. For Windows x64 use Git Bash
and `~/.surfacephp/sdk/surface.cmd`. Download the next release to another
directory, then set `SURFACE_RELEASE_INDEX` to that directory's absolute
`file://` URL ending in `/release-index.json` before `surface update`.
Use `surface update --rollback` to restore the previous installation.

Android emulator-only retries can reuse APK artifacts from an earlier
successful build job by providing its run ID as `apk_run_id`. Leave it empty
for a fresh build and test run.

```sh
composer test
bash tests/cli.sh dist/surface-sdk-release/surface
dist/surface-sdk-release/surface check tests/runtime
php tests/gui.php
```

For the full Linux runtime, `SURFACE_CONTRACTS_ONLY=1 php tests/gui.php`
exercises native service return types, animation state changes, persistent
storage, denied filesystem access and rich editor class handles. Inspect
`.surface/gui-test/contracts.jsonl` for individual results. The headless
component mount suite and these calls do not cover every UI interaction.

The GUI test requires a Wayland session, Xwayland, Cargo, PHP 8.4+, ImageMagick,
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
