# Roadmap

SurfacePHP is a framework-agnostic PHP application SDK with an embedded Zend
Engine, an NSH native renderer and a system-WebView-based Web Mode.

Versions below are planned milestones, not published releases or delivery dates.
The SDK, Surface Go and independent Composer plugins use their own version numbers.
Platform support is declared only after its release checks pass.

## 0.1.0 — Developer preview (current)

- [x] Embedded PHP runtime and native NSH UI.
- [x] Reactive signals, callbacks, native services and state-preserving live reload.
- [x] Linux desktop validation, Windows native smoke test and Android emulator validation.
- [x] Web Mode with initial PHP, Laravel and Symfony compatibility.
- [x] Surface Go Android pairing and twelve independent native plugins.
- [x] PHPUnit and Mago checks.
- [x] Separate private source repositories.

## 0.2.0 — SDK distribution

- [ ] Reproducible SDK archives with embedded PHP and locked runtime dependencies.
- [ ] Versioned release manifests, checksums, installer and updater.
- [ ] Fresh-machine installation, upgrade, downgrade and rollback validation.
- [ ] Versioned CLI documentation and release notes.
- [ ] Private release artifacts and a repeatable release pipeline.

**Release gate:** install and run the sample application without system PHP,
Composer or Rust on every advertised SDK target.

## 0.3.0 — Platform foundations

- [ ] Native macOS build and execution on Apple hardware or CI.
- [ ] iOS simulator and physical-device validation.
- [ ] Windows packaging, native rendering, live reload and updater validation.
- [ ] Android ARM64 physical-device validation and lifecycle regression tests.
- [ ] Resolve GPU rendering limitations on supported targets or document them.
- [ ] Platform-specific signing and packaging workflows.

**Release gate:** maintained build and runtime checks for Linux, Windows, macOS,
Android and iOS. Unsupported capabilities remain explicitly marked experimental.

## 0.4.0 — Web Mode and hybrid applications

- [ ] Laravel Blade/Livewire, Symfony Twig and JavaScript frontend compatibility.
- [ ] Consistent local PHP backend lifecycle, routing and development reload.
- [ ] Documented PHP bridge for native capabilities in Web Mode.
- [ ] Native/Web composition, navigation and application lifecycle integration.
- [ ] Desktop and mobile WebView compatibility and packaged application tests.

**Release gate:** representative existing PHP applications run from packaged
builds without requiring an external web server.

## 0.5.0 — Plugin ecosystem

- [ ] Stable plugin manifest, Composer discovery and native build contract.
- [ ] Versioned releases for all twelve official plugins.
- [ ] Capability matrix, permissions, cancellation and error contracts.
- [ ] Physical-device tests for camera, biometrics, location and large files.
- [ ] Plugin authoring guide and independent compatibility tests.
- [ ] Packagist publication when the repositories become public.

**Release gate:** a third-party Composer plugin can be installed, built and used
through documented APIs on its supported platforms.

## 0.6.0 — Surface Go

- [ ] Reliable Android pairing, reconnection and state-preserving reload.
- [ ] iOS development client and supported built-in plugin set.
- [ ] Clear SDK/client compatibility checks and update messaging.
- [ ] Development diagnostics and native plugin result feedback.
- [ ] Signed distribution builds and installation documentation.

**Release gate:** developers can preview projects on supported physical devices
without rebuilding the client for ordinary PHP changes.

## 0.9.0 — Public beta

- [ ] Public repositories, documentation, SDK artifacts and Composer packages.
- [ ] Native API coverage, accessibility, keyboard navigation and performance testing.
- [ ] Security review of runtime boundaries, preview transport, storage and updates.
- [ ] Cross-platform regression suite and documented limitations.
- [ ] Migration guide and release-candidate process before stable promotion.

**Release gate:** published beta artifacts and documented compatibility, with
no unresolved release-blocking defects.

## 1.0.0 — Stable

- [ ] Stable PHP API, CLI, native protocol and plugin compatibility contract.
- [ ] Signed production distribution workflows for supported targets.
- [ ] Verified installation, updates, packaging and representative applications.
- [ ] Maintained release notes, support matrix and upgrade policy.
- [ ] Final release-candidate validation and security findings resolved.

**Release gate:** all advertised stable features pass their acceptance checks.

## After 1.0

Priorities include additional native APIs, accessibility improvements, ecosystem
growth and tvOS support when a suitable upstream runner becomes available.
