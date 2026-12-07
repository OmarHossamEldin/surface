# SurfacePHP architecture

## Native application process

```text
Application PHP code → Surface PHP SDK → versioned UI snapshot
                  ↕                       ↓
           embedded Zend Engine ← C ABI ← Rust/NSH event loop
                                          ↓
                                    NSH-drawn widgets
```

The application runs inside the same process as the native interface. There is
no HTTP service, JavaScript application runtime or browser in the native mode;
rendering is done by NSH. Application
state lives in PHP between events. The UI thread also owns the Zend request;
expensive application operations currently block the UI.

The PHP SDK is framework-independent with no mandatory Composer packages.
Composer can still load application dependencies. The runtime uses the regular
Zend implementation of PHP, not a PHP subset or transpiler.

## UI protocol

`App::snapshot()` returns JSON with a version, initial window configuration
and root node. Every node has a
globally unique, stable string ID, type, properties object and list of children.
Nodes may include an optional `data` object mapping native data-attribute names
without the `data-` prefix to string values. A snapshot may include an optional
application `colorScheme` (`light` or `dark`) set with `App::colorScheme(...)`;
if absent, native dark variants use the default light scheme. These fields
are additive; the protocol version remains `1`.

`App::dispatch($id, $event, $value)` routes events to the previous tree's
callback and returns the next snapshot. Rust/NSH reconciles the keyed controls,
preserving native widget identity when the ID and type remain unchanged.

The initial transport is deliberately simple: JSON snapshots in-process and
typed PHP event arguments across the C ABI. Neither side is tied to a
particular HTTP or frontend framework. A future protocol can send incremental
updates once performance measurements justify it.

## Styling: NSH Tailwind classes

Styling is NSH-native Tailwind classes on the standard `Node::$class`
property. Every node emits `props.class` (the raw class string) and the
runtime resolves it with NSH's Tailwind support. There is no style-resolver
layer, no `Surface\Style`/`SurfaceStyle`, and no direct native-widget API;
NSH components are rendered through `Surface\Nsh`. Application
color scheme is set with `App::colorScheme('light'|'dark'|null)` and emitted
as `colorScheme`.

## Generic NSH components (`Surface\Nsh`)

`Surface\Nsh` renders any upstream NSH component without a dedicated
SurfacePHP wrapper. Snapshot node:

```json
{
  "id": "stable-id",
  "type": "nsh",
  "props": {
    "component": "Button",
    "attributes": {},
    "events": ["press"],
    "class": "rounded-md bg-primary px-4 py-2"
  },
  "children": []
}
```

- `component`: exact upstream NSH export name, case-sensitive, passed through
  verbatim (not rewritten or namespaced by the PHP SDK).
- `attributes`: a JSON object of NSH props forwarded verbatim (`{}` when
  empty). `class`, `component` and `children` are reserved and rejected inside
  `attributes`; `class` is the standard `Node` property.
- `class`: standard `Node` property; NSH Tailwind class string.
- `children`: regular `Node` array (not raw strings).
- `slots`: named `Node` content for upstream NSH slots. Each slot is serialized
  as a child with a `props.slot` marker.
- `data`: standard optional native data attributes, unchanged.
- `handlers`: PHP closures keyed by NSH event name. Only the subscribed
  names are serialized as `props.events`. On `App::dispatch($id, $event, $value)`, `$event` is the NSH event
  name and `$value` is the event JSON value (`null`, bool, number, string, or
  array); the matching handler receives `$value`. Events without a registered
  handler raise `InvalidArgumentException`.

### Generic NSH callback limitations

The PHP SDK relays `(id, event-name, JSON value)` and supports asynchronous
native service calls. Run `surface --nsh-api` for the registered components,
props, slots, events and service names. The SDK does **not** expose:

- a complete schema for event payloads (depends on the NSH component and
  backend version);
- PHP-side component registration; only components already registered by the
  runtime/NSH backend can be named by `component`;
- prop `style`, `classList` merging, or animated values are passed through
  `attributes` only where the backend supports them;
- arbitrary prop types that are not JSON-serializable.

Whether a `Surface\Nsh` node renders and which `handlers` fire depends on the
Rust/NSH backend implementing `type: "nsh"`; the PHP SDK emits the format and
routes events, it does not guarantee runtime support for every upstream
component, event, slot, or prop. Unsupported runtime APIs are not synthesized
in PHP.

`Nsh::call($method, $arguments, $then)` queues a request for the NSH engine
thread. The optional callback receives `(mixed $value, ?string $error)` on
the persistent PHP worker thread. Each queued request has a unique ID and
each result consumes its callback. Service availability varies by platform.

Registered native classes are held by engine-scoped handles; `NshClass`
exposes class constructors, static and instance methods and properties.
`Nsh::module()` uses the registered module metadata and native operation
adapters. PHP callback handles cross the JSON boundary by ID; the closure
itself runs on the persistent PHP worker. Native values and compositions
animate on NSH's own animation graph, with named bindings on elements,
Canvas, ShaderView and GpuView.

`Nsh::ref($id)` addresses mounted elements through NSH's native `ElementRef`.
`focus`, `blur`, `measure`, and `scrollTo` have PHP convenience methods;
`call($method, $arguments, $then)` exposes the other registered `Element.*`
services. An absent or unmounted ID returns an asynchronous error. References
are scoped to their engine and follow the current mounted node with that ID.

Generic components with their own API can opt into `componentRef: true`.
`Nsh::componentRef($id)->call($method, $arguments, $then)` uses NSH's
`ComponentRef<C>` and its registered Rust method decoder, with no JS VM.
A component reference occupies NSH's single reference slot instead of the
element reference. Method metadata is included in `--nsh-api`.

`Nsh`'s `renderers:` argument maps native render-prop names to PHP closures
returning a `Node`. Rust supplies the corresponding typed NSH `Renderer<T>`.
The renderer request runs on the PHP worker and returns an isolated subtree,
without replacing the application snapshot or consuming pending services.
Each mounted subtree owns a distinct `@nsh:<instance>:` ID prefix; handlers
and nested renderers are resolved through that prefix, and removed when
NSH disposes the owner. The optional second closure argument is the prefix
for addressing rendered nodes via `Nsh::ref($prefix.'local-id')`.

Optional native module services are linked from `nsh-extra`. Location and
speech sessions are owned by the engine and have explicit next/stop methods,
with one outstanding read per session. Push and photo library observers
buffer events for one-shot `Push.nextEvent` and `Photos.nextChange` calls.
An active background push subscription may return a completion ID to pass
to `Push.completeBackground`; outstanding completions are released after
20 seconds. Native callbacks that must synchronously return to the OS
(such as a custom push presentation decider) remain Rust-only.

## MVP scope

- Linux desktop runtime with embedded Zend PHP and GPU interface.
- PHP SDK with declarative UI, state, callbacks, navigation and DI.
- CLI to create, run, check and bundle an application.
- Runtime and developer SDK bundles that do not require installed PHP, Rust or
  Composer to run.
- A practical local-first Todo example and automated SDK/CLI/runtime tests.

## Beyond the MVP

Windows passes the NSH cross-compilation check; linking and native execution
still need validation. Android has an experimental dual-ABI APK with bundled
PHP assets and verified x86_64 emulator interaction. Broader lifecycle and
device coverage remain open. macOS and iOS require Xcode SDKs and native
build and device tests. The pinned NSH version does not support tvOS.

An optional system WebView backend can host existing Laravel/Inertia sites
without Electron, but it is distinct from the native UI backend. Browser
support requires a PHP WebAssembly port and a separate integration with
an NSH WASM backend. Both are future targets.

Surface Go is a planned developer companion, not a feature of this release.
Mobile development builds and distribution must comply with platform rules.
