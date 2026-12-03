# Apple mobile native apps (iOS / tvOS)

**Experimental build recipe:** the scripts and bundle staging have been checked on Linux; no Apple SDK build, simulator boot, device installation, or interaction test has been performed. Run the documented native validation before claiming support.

Linux checks: Bash syntax, `php-config` library flag translation, iOS demo and tvOS project staging with Makepad 1.0.0 Cargo metadata, plist inspection, PHP entry syntax, and the staged counter entries through the existing Linux `surface --check` runtime (counts 0, 1, 2).

Requirements: a macOS host with Xcode selected (`xcode-select -p`), the appropriate installed SDK and simulator runtime, Rust/rustup, Python 3, and the official PHP 8.5.12 `.tar.xz` release. The scripts install nothing globally. The archive is SHA-256 verified.

```sh
export PHP_SOURCE_ARCHIVE=/absolute/path/php-8.5.12.tar.xz
rustup target add aarch64-apple-ios-sim
platform/apple/build-php.sh aarch64-apple-ios-sim
platform/apple/build-app.sh aarch64-apple-ios-sim /absolute/path/project
```

Omit the project argument to package `examples/counter.php`. A custom project must have an `app.php`; its local files and Composer vendor directory are packaged. Review the project contents before distribution.

| Rust target | SDK | Architecture |
| --- | --- | --- |
| `aarch64-apple-ios-sim` | `iphonesimulator` | Apple Silicon simulator |
| `x86_64-apple-ios` | `iphonesimulator` | Intel simulator |
| `aarch64-apple-ios` | `iphoneos` | iPhone/iPad |
| `aarch64-apple-tvos-sim` | `appletvsimulator` | Apple Silicon simulator |
| `x86_64-apple-tvos` | `appletvsimulator` | Intel simulator |
| `aarch64-apple-tvos` | `appletvos` | Apple TV |

tvOS may require nightly with the `rust-src` component and Cargo `-Z build-std=std` (the app script selects that fallback when rustup has no installed target library). For example:

```sh
rustup toolchain install nightly --component rust-src
platform/apple/build-php.sh aarch64-apple-tvos-sim
RUSTUP_TOOLCHAIN=nightly platform/apple/build-app.sh aarch64-apple-tvos-sim
```

The default minimum OS is 17.0; set `APPLE_DEPLOYMENT_TARGET` identically for both builds to override it. PHP uses the SDK's clang target with an explicit deployment version and SDK root, static embed SAPI, a minimal extension set, and no PCRE/OPcache JIT or huge-code pages. The build links an SDK-specific embed smoke executable before publishing the install path. It has not been run. Each build creates a new source/install directory under `.surface/apple`, avoiding stale cross-architecture headers and archives.

The Rust build receives `PHP_LINK_KIND=static`, `PHP_LINK_NAME=php`, `PHP_LIB_DIR`, `PHP_CONFIG`, and `PHP_LINK_LIBS` derived from `php-config --libs`. Unexpected flags cause a clear failure rather than silently dropping linker dependencies. An external PHP installation can be selected with `APPLE_PHP_PREFIX` if it was compiled for the same SDK, architecture and OS version.

## Bundle and launch

`build-app.sh` prints the generated `.app` path under `dist/apple/<target>/build.*/`. It contains:

```
SurfacePHP.app/
    Info.plist
    surface
    surface-app/app/main.php
    surface-app/src/
    surface-app/autoload.php
    makepad/makepad_widgets/resources/
    makepad/makepad_fonts_emoji/resources/
    ...
```

Makepad's device resource loader reads `<NSBundle.resourcePath>/makepad/<underscore_crate>/resources/...`. The published Makepad 1.0.0 also has a special `apple_sim` cfg for ARM64 simulator builds and loads resources from the host Cargo source tree on those builds; keep the Cargo sources available when testing the simulator. This is not a portable simulator bundle guarantee.

Simulator bundles are ad-hoc signed. Select and boot a simulator first:

```sh
xcrun simctl list devices booted
xcrun simctl install booted /absolute/path/SurfacePHP.app
xcrun simctl launch --console booted dev.surfacephp.app
```

For devices, set `SURFACE_APPLE_APP_ID` (a bundle ID registered for the correct platform), `APPLE_SIGN_IDENTITY`, `APPLE_PROVISIONING_PROFILE`, and `APPLE_ENTITLEMENTS` matching that profile before building. Device bundles without these signing inputs are unsigned. A signed app can be installed with Xcode's Devices and Simulators window on a provisioned device. No production distribution or App Store archive is generated.

Test that the counter renders, increments twice, resumes after backgrounding, and cold-launches again. For tvOS, also test focus/navigation and remote Select (Makepad's existence of a tvOS UIKit backend does not establish SurfacePHP's remote UI behavior). Inspect the binary using `vtool -show-build` and `otool -L`; it must be built for the selected SDK and must not depend on a dynamic PHP library.

## Lifecycle and sandbox

Mobile startup must call Makepad's `gui::app_main()` without desktop arguments; it drives UIKit's `UIApplicationMain`. Surface loads the PHP entry beside the executable. The bundle is read-only; applications should use `SURFACE_DATA_DIR` for writes (`~/Library/Application Support/SurfacePHP` on iOS; `~/Library/Caches/SurfacePHP` on tvOS, where the OS can purge files). Backgrounding is not a guaranteed shutdown notification. PHP state is in-memory during a process lifetime and applications must persist important data explicitly. No runtime JIT, downloaded executable PHP code, arbitrary child processes, or standalone dynamically loaded plugin libraries are supported by this recipe. App Store distribution requires separate review of the bundled interpreted code, entitlements, privacy manifests, icons, launch assets and platform interaction.

## Primary references

- Makepad [1.0.0 Apple toolchain/commands](https://github.com/makepad/makepad/blob/1.0.0/tools/cargo_makepad/src/apple/mod.rs) and [Cargo build, packaging, resource layout](https://github.com/makepad/makepad/blob/1.0.0/tools/cargo_makepad/src/apple/compile.rs): upstream `cargo makepad apple ios|tvos run-sim|run-device` builds a target and stages a bundle; its tvOS branch uses `build-std`. We perform equivalent Cargo and bundle stages directly to add PHP resources before signing.
- Published Makepad crate [build.rs](https://docs.rs/crate/makepad-platform/1.0.0/source/build.rs), [iOS backend](https://docs.rs/crate/makepad-platform/1.0.0/source/src/os/apple/ios/ios.rs), [tvOS backend](https://docs.rs/crate/makepad-platform/1.0.0/source/src/os/apple/tvos/tvos.rs), [bundle resource loader](https://docs.rs/crate/makepad-platform/1.0.0/source/src/os/apple/apple_resources.rs), and [app macro](https://docs.rs/crate/makepad-platform/1.0.0/source/src/app_main.rs).
- PHP [8.5.12 embed SAPI configuration](https://github.com/php/php-src/blob/php-8.5.12/sapi/embed/config.m4), [configure checks including Mach-O fibers](https://github.com/php/php-src/blob/php-8.5.12/configure.ac), and [release source](https://www.php.net/distributions/php-8.5.12.tar.xz).
- Rust [iOS support](https://doc.rust-lang.org/rustc/platform-support/apple-ios.html) and [tvOS support](https://doc.rust-lang.org/rustc/platform-support/apple-tvos.html).
- Apple [bundle structures](https://developer.apple.com/library/archive/documentation/CoreFoundation/Conceptual/CFBundles/BundleTypes/BundleTypes.html), [app lifecycle](https://developer.apple.com/documentation/uikit/managing-your-app-s-life-cycle), [tvOS storage](https://developer.apple.com/library/archive/documentation/General/Conceptual/AppleTV_PG/), and [App Review Guidelines](https://developer.apple.com/app-store/review/guidelines/).
