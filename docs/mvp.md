# SurfacePHP 0.1.0 — Linux MVP

## Local artifacts

- `dist/surface-sdk-release/surface`: developer CLI and embedded runtime.
- `dist/surface-todo-0.1.0/surface`: packaged native Todo application.

Run from the repository root:

```sh
dist/surface-sdk-release/surface new hello
dist/surface-sdk-release/surface run hello
dist/surface-sdk-release/surface build hello
./hello.surface/surface
```

## Acceptance results

- `cargo test --locked`: 3 passed, including an embedded PHP numeric event.
- `composer test`: SDK tests passed.
- `php tests/todo.php`: local task creation, completion and deletion persisted.
- `bash tests/cli.sh dist/surface-sdk-release/surface`: scaffold, headless
  counter events and bundling passed. The packaged program also passed with
  only `bash` and `dirname` in its PATH, without PHP, Composer or Rust.
- `dist/surface-sdk-release/surface check tests/runtime`: PHP 8.5.12 extension
  checks and in-memory PDO SQLite query passed inside the Rust process.
- `python tests/gui.py`: actual XTest keyboard and mouse input in an
  isolated Xwayland display added, completed and removed a task; each change
  was verified from persisted JSON. Navigation and slider dragging also
  passed, with the rendered volume changing from 35% to 83% and back
  navigation verified from rendered screenshots. Screenshots are under
  `.surface/gui-test/`. Cross-distribution testing remains open.

## Android experimental MVP

- `dist/surface-android-0.1.0-arm64-tested.apk`: signed APK for arm64-v8a and x86_64.
- `python tests/android-gui.py --serial emulator-5560 --port 5038`: Android
  15 x86_64 device installation and real touch events passed: Count 0 → 1 → 2.
- Real Android 16 ARM64 device (25080RABDG): installed via USB, EGL attached,
  user tapped the counter and screenshot showed `Count: 28`. Evidence:
  `.surface/android/phone-test/shader-fixed.png`.
- `dist/surface-todo-android.apk`: generic PHP project packaged with its own
  application ID and durable data directory. On Android 15 x86_64, real
  input, adding, completing, process restart, restoration, deletion and
  another restart passed. Screenshots: `.surface/android/todo-test/`.
- `dist/surface-android-counter-mvp.apk`: foreground/background test passed
  on Android 15 x86_64, preserving Count 2 across HOME/resume and rendering
  Count 3 after the next touch.
- See [`platform/android/README.md`](../platform/android/README.md).

## Optional native plugins

- `surfacephp/device`: independent MIT Composer package and native ABI v1.
- `bash tests/plugins.sh dist/surface-sdk-release/surface`: Composer plugin
  discovery, native Linux calls, standalone plugin packaging and omission
  from an application without the plugin passed.
- `dist/surface-device-android.apk`: contains exactly the selected Device
  plugin's ARM64 and x86_64 native libraries, no nested Rust build artifacts.
- Android 15 x86_64 emulator rendered `Platform: android`,
  `Architecture: x86_64`, `Family: unix`. Screenshot:
  `.surface/android/plugin-test/device.png`.

## Prebuilt Android SDK

- `dist/surface-sdk-release/android/` contains the reusable dual-ABI
  runtime template, not an example application or unused plugins.
- `surface build-android` built `dist/surface-prebuilt-plain.apk` and
  `dist/surface-prebuilt-device.apk` without invoking Rust, Cargo or NDK
  tools. The plain APK contains no plugin libraries; the Device APK
  contains only the selected Device plugin for each ABI.
- `bash tests/run-android-emulator.sh prebuilt` passed both APKs. The
  generated plain app rendered Count 0 → 1 → 2, preserved state on
  HOME/resume, then rendered Count 3. The Device app rendered Android
  native platform information.
- Prebuilt Device APK installed and launched on the physical Android 16
  ARM64 phone. The screen rendered `Platform: android`, `Architecture:
  aarch64`, `Family: unix`. Evidence:
  `.surface/android/phone-test/device-plugin.png`.

## Linux Web Mode

- `surface wrap <project>` detects Laravel, Symfony and plain PHP front
  controllers; `surface run`, `check` and `build` support the resulting
  configuration.
- `bash tests/web-cli.sh`: standalone packaging and execution passed with
  the bundled PHP CLI, including execution without system PHP in PATH.
- `python tests/web-gui.py`: real WebKitGTK window, static JavaScript,
  keyboard input, POST redirect and PHP session passed.
- `python tests/web-frameworks/gui.py`: real Laravel 12/Blade and Symfony
  7.4/Twig applications rendered Count 0 → 1 → 2 through WebView clicks.
- Inertia production assets and Android Web Mode require separate
  validation; native plugins are not yet exposed in Web Mode.
