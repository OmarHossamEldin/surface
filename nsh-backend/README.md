# nsh-backend

SurfacePHP → native [NSH 0.9.0](https://github.com/longbridge/nsh) rendering, pinned
to upstream commit `24aaed6cad66d4456cbaae5145694dd9c1aafae0` (`rev`; no JS).

## Public interface (unchanged)

`Node`, `render`, `render_with_events`, `EventSink`, `no_events`, `SurfaceEvent`,
`Dispatcher`, `SurfaceRoot`, `SurfaceRootProps`, `root_from_snapshot`,
`root_from_node`, `root_with_dispatcher`, **`root_with_runtime`**,
**`root_with_runtime` `poll`** (`SurfaceRootProps::poll`), plus added
`component_names`, `component_catalog`, `error_element`. Existing counter /
control behavior and tests preserved.

## Generic `nsh` node

```json
{
  "type": "nsh",
  "props": {
    "component": "Button",
    "attributes": { "disabled": true },
    "class": "bg-blue-600 text-white",
    "events": ["press"],
    "style": { "opacity": 0.9 }
  },
  "children": [ /* regular nodes; a child may set props.slot for a named slot */ ]
}
```

- `component`: exact upstream NSH export name (case-sensitive). **Unknown
  components render a visible error element** + stderr; never silent empty.
  **Unsupported / unknown attributes are rejected visibly.**
- `attributes`: JSON; each key decoded with NSH's own `PropSpec::decode` →
  `Props::set`. Unknown props error. `class`/`children`/`style`/`testID` are
  host-level; `on*` ignored; `class` at `props.class`, not in `attributes`.
  `PropKind::Renderer` is supplied by PHP `renderers:` closures (serialized
  as `props.renderers` names); `PropKind::Items` requires a native list.
  `PropKind::Slot` is filled via child `props.slot`.
- `events`: optional subscribed upstream event names; when present only those
  emit; absent/null = all. Events → `SurfaceEvent{id,name,value}`; `name` is
  upstream static event name; `value` is JSON. A **fresh `JsonHost` per
  event** (no retained growing arena). Surface PHP `Surface\Nsh` has named
  `slots:` and serializes `props.slot`; `props.events` subscribes events.
- **Stable `.key(node.id)`. Default `testID` = stable node id** (override
  `testID`/`data.testid`).
- Native `style` + Tailwind `class`. Theme text default (`text-foreground`)
  when no text color; `nsh` `Image` native NSH URI (no `asset:` rewrite).
- Children rendered once (no double render); zero spacing/padding skipped when
  class present; theme text when no text-color.

## Coverage

- **All `nsh/base` `Component`s** by exact export name + **all `nsh/base/plot`
  components** (`Plot`,`Line`,`Area`,`Bar`,`Rule`,`Dot`,`Cell`,`Grid`,`Pie`,
  `Arc`,`RadialLine`,`RadialGrid`,`PlotAxis`,`PlotLabel`,`Sankey`,`Treemap`,
  `PlotAppearScope`) + `EmojiPicker` (`emoji-picker` feature).
- **nsh-core host primitives**: `View`, `Text`, `Input`, `Scroll`, `Svg`,
  `WebView`, `Video`, `Image`, `Screen`/`NavPage`, `Stack`/`NavStack`,
  `Modal`/`Dialog`, `Overlay`, `Window`, `GpuView`, `ShaderView`,
  `Native`, `InputAccessoryView`, `List`. `List` uses NSH's virtualized
  Rust cells with keyed PHP child nodes and optional header/footer/empty slots.
- Native `TabBar` and `nsh-extra` `PhotosPicker` are registered as well.
- All six official extra modules are linked through Rust and expose
  service calls, subject to their platform availability.
- `component_names()`; **`component_catalog()`** JSON `{name,kind,props,slots,
  events}` (no TS text). `component_names()` includes primitives + plot.

## SurfacePHP kinds added

`nsh`; `icon` (SVG `path`,`size`,`viewBox`); `spacer` `size`; `text`
`fontSize`; `image` `props.path`→`asset:/`, abs/URL/`asset:`/`data:`/`blob:`
preserved; `_surfaceColorScheme` root (`light`/`dark`/`system` →
`set_color_scheme`, on change only); `data`. `nsh` `Image`. `nsh` `Scroll`.

## Slots

Child `props.slot` (and `props.componentSlot`) matching upstream
`PropKind::Slot` → NSH `fill`. **PHP `Surface\Nsh` named `slots:` serialized
as child `props.slot`**; existing slot format preserved. Slots can't be passed
inside `attributes`. Parent implements PHP slots.

## Native classes, modules and drawing

`NshClass::create('ToastManager', then: ...)` constructs a native class
and returns its handle to the completion callback. Use `call`, `get`, `set`,
`staticCall` and `dispose`; pass the object's `handle` into other NSH APIs.
`Nsh::module()` and `Nsh::constant()` access registered module exports.
`Nsh::callback()` registers a PHP closure for native callback arguments.
Release it with `Nsh::releaseCallback()` when no longer needed.

`Canvas` accepts a `commands` attribute containing drawing operations.
`Canvas.render`, `Canvas.hitTest` and `Canvas.measureText` expose native
offscreen rendering and geometry queries.
The `animations` attribute binds named native animated values to opacity,
translation, scale and rotation; `Animation.*` controls these values.
`Animation.derive` exposes arithmetic and interpolation;
`Animation.compose` creates native sequence, parallel, stagger and loop
animations. Bind `animations: {"motion":"card"}` and call
`Animation.motionPlay` with `["card","fadeInUp"]` to play a motion preset.
Canvas coordinates and ShaderView uniforms accept `{"animation":"name"}`
where the native API supports animated numbers. GpuView's `props` accepts
the same bindings and forwards its `native` events to PHP. Rust hosts can
register a native renderer with
`surface_nsh_backend::register_gpu_renderer(name, nsh_gpu::renderer_source(factory))`.
See `examples/nsh-native.php` for an executable example.

On Linux, `bash tests/run-gpu.sh` runs the Rust renderer probe with the
real SurfacePHP PHP application and checks rendered pixels, JSON and
animated renderer props, events and animated shader uniforms. The SDK build
applies `platform/linux/nsh-gpu-window-clock.patch` to the pinned NSH
source: the original GPU scheduler used the hidden window-model-v2 host
clock instead of the visible application window.

`platform/linux/nsh-initial-appearance.patch` seeds the initial color scheme
from a running desktop portal (20 ms request timeout). GTK remains the fallback,
and NSH still watches subsequent preference changes. On Intel or AMD systems
with an inactive NVIDIA Vulkan driver installed, the desktop executable prefers
GSK's GL renderer to avoid probing the unused driver. Set `GSK_RENDERER` to
override this choice.

## Honest limitations

- The 39 registered Base renderer props use typed Rust renderer callbacks
  and isolated PHP subtrees, without a JS runtime.
- Component-specific `PropKind::Items` and some runtime operations still
  require adapters. Mounted element refs and their registered `Element.*` methods
  are exposed through `Nsh::ref()`. Components with registered
  `ComponentRef` APIs opt in with `componentRef: true` and use
  `Nsh::componentRef()`. `Nsh::call()` provides asynchronous native
  services, including theme changes.
- Native `data-*` not emitted; `testID` only (`data.testid`).
- Canvas exposes declarative drawing commands. `ShaderView` accepts shader
  source and uniforms; `GpuView` requires a registered renderer. NSH 0.9.0
  currently ignores `MountItem::GpuView` on Android and Windows.
- Generic leaf components retain their mounted owner across prop updates.
  Generic components with children or slots and core primitives still use
  dynamic reconstruction.

## Attribution

`JsonHost` JSON adapter adapted from upstream NSH
`nsh-core/src/element/json_host.rs` (Apache-2.0, NSH authors / Longbridge).
Full upstream license: `NSH-LICENSE` (repository root). See module docs in
`nsh_bridge.rs`.
