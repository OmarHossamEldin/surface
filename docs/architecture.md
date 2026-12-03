# SurfacePHP architecture

## Native application process

```text
Application PHP code → Surface PHP SDK → versioned UI snapshot
                  ↕                       ↓
           embedded Zend Engine ← C ABI ← Rust/Makepad event loop
                                          ↓
                                    GPU-drawn widgets
```

The application runs inside the same process as the native interface. There is
no HTTP service, JavaScript runtime or browser in the native mode. Application
state lives in PHP between events. The UI thread also owns the Zend request;
expensive application operations currently block the UI.

The PHP SDK is framework-independent with no mandatory Composer packages.
Composer can still load application dependencies. The runtime uses the regular
Zend implementation of PHP, not a PHP subset or transpiler.

## UI protocol

`App::snapshot()` returns JSON with a version, initial window configuration
and root node. Every node has a
globally unique, stable string ID, type, properties object and list of children.
The current protocol version is `1`.

`App::dispatch($id, $event, $value)` routes events to the previous tree's
callback and returns the next snapshot. Rust reconciles the keyed controls,
preserving native widget identity when the ID and type remain unchanged.

The initial transport is deliberately simple: JSON snapshots in-process and
typed PHP event arguments across the C ABI. Neither side is tied to a
particular HTTP or frontend framework. A future protocol can send incremental
updates once performance measurements justify it.

## MVP scope

- Linux desktop runtime with embedded Zend PHP and GPU interface.
- PHP SDK with declarative UI, state, callbacks, navigation and DI.
- CLI to create, run, check and bundle an application.
- Runtime and developer SDK bundles that do not require installed PHP, Rust or
  Composer to run.
- A practical local-first Todo example and automated SDK/CLI/runtime tests.

## Beyond the MVP

Windows and macOS need native build and packaging validation. Android has
an experimental dual-ABI APK with bundled PHP assets and verified x86_64
emulator interaction and physical ARM64 interaction. Broader lifecycle and
device coverage remain open. iOS and tvOS require compatible embedded PHP builds, lifecycle
integration, bundled assets and device tests.

An optional system WebView backend can host existing Laravel/Inertia sites
without Electron, but it is distinct from the native UI backend. Browser
support requires a PHP WebAssembly port and a separate integration with
Makepad WASM. Both are future targets.

Surface Go is a planned developer companion, not a feature of this release.
Mobile development builds and distribution must comply with platform rules.
