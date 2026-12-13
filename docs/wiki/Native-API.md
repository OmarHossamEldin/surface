# Native API

## NSH components

Use explicit width, height and flex utilities for native controls. NSH 0.9
ignores `appearance-none` and `appearance-auto`. Browser `field-sizing`
and CSS resize handles are not supported by the native renderer.

Styling is NSH Tailwind classes on the standard `class` node property; there is
no style-resolver layer. Use `Surface\Nsh` to render NSH components without
a dedicated SurfacePHP wrapper:

```php
use Surface\Nsh;
use Surface\Text;

new Nsh(
    'save',                     // stable node id
    'Button',                   // exact upstream NSH export name, case-sensitive
    attributes: ['disabled' => false],
    children: [new Text('save-label', 'Save')],
    class: 'rounded-md bg-blue-600 text-white px-4 py-2',
    handlers: ['press' => fn () => print('Saved')],
);
```

`component` is passed through verbatim; `attributes` is forwarded as a JSON
object; `class` is resolved by NSH; `children` and named `slots` contain
regular `Node`s; handlers receive the event JSON value. The runtime's
`--nsh-api` command lists available components and their props, slots and
events. See `docs/architecture.md` for the remaining restrictions on
native handles and component-specific imperative methods.

SurfacePHP targets NSH 0.9.0. Native navigation uses `NavStack`, `NavPage`
and `Dialog`; virtualized collections use `List`. NSH Tailwind
container queries, design-token arbitrary values and font smoothing
are available through native classes.

Use `sharedElement` or `sharedBounds` on native `View` nodes to identify
matching views across commits. `Dialog` supports the `autoFocus` attribute.

The runtime registers 118 components and 178 native service methods,
plus 120 component-specific methods exposed through component references.
The catalog also enumerates 50 native classes (212 members) and 35 modules
(211 functions). All 39 Base render callback properties
accept PHP closures. Use `surface --nsh-api` to inspect the API catalog.
Services are asynchronous:

```php
Nsh::call('Platform.info', then: function (mixed $value, ?string $error) {
    if ($error === null) {
        print($value['os']);
    }
});
```

`surface --nsh-api` also lists service names.

Native classes, module exports and callbacks are accessible from PHP:

```php
Nsh::module('Os', 'platform', then: fn ($platform) => print($platform));
NshClass::create('ToastManager', then: function ($manager, $error) {
    if ($error === null) {
        $manager->call('push', ['notice', ['text' => 'Hello']]);
        $manager->call('len', then: fn ($count) => print($count));
    }
});
```

Use `NshClass::dispose()` on handles that are no longer needed.
`examples/nsh-native.php` demonstrates Canvas, animated values and
Motion. See `nsh-backend/README.md` for animation and GPU bindings.

Use an element's PHP node ID to reference its currently mounted native view:

```php
Nsh::ref('search')->focus();
Nsh::ref('results')->scrollTo(0, 200);
Nsh::ref('search')->measure(fn ($bounds, $error) => print(json_encode($bounds)));
```

Other registered element methods are available through `NshRef::call()`.

For a component's own imperative API, opt into a component reference:

```php
new Nsh('editor', 'Editor',
    attributes: ['defaultValue' => 'Original'],
    class: 'h-64',
    componentRef: true,
);
Nsh::componentRef('editor')->call('setValue', ['Updated']);
Nsh::componentRef('editor')->call('value', then: fn ($value) => print($value));
```

The catalog lists the methods, parameters and return types of each component.
NSH attaches one reference to a host node: `componentRef: true` selects
the component API instead of the general element reference.

NSH's native virtualized list renders only the nearby rows:

```php
new Nsh('results', 'List',
    attributes: ['estimatedItemSize' => 40],
    children: array_map(fn ($i) => new Text("row-$i", "Row $i", class: 'h-10'), range(0, 999)),
    class: 'h-64',
);
Nsh::ref('results')->call('scrollToIndex', [900, 0, 0, false]);
```

To apply a shadcn/tweakcn JSON theme, use `Nsh::call('Theme.set', [$theme])`.
Pass `null` to restore the default theme.

All 39 registered Base render callback props accept PHP closures returning
a `Node`. For example, customize the code blocks in a native text view:

```php
new Nsh('markdown', 'TextView',
    attributes: ['markdown' => "```php\nHello\n```"],
    renderers: [
        'renderCodeBlock' => fn ($block) => new Text('code', $block['code']),
    ],
);
```

Callbacks receive the native JSON argument and, optionally, a second string
argument containing the mounted ID prefix. Their returned nodes can have
their own event handlers and are updated with application state.

### Optional native modules

The full runtime links six official `nsh-extra` modules through Rust: Camera,
Location, Photos, Push, Share and Speech. For a minimal source build, declare
the [runtime features](../plugins.md#optional-runtime-features) you use.
Installing a standalone plugin does not also enable its NSH equivalent.
NSH methods are exposed through
`Nsh::call()`; availability depends on the platform and system permissions.

```php
Nsh::call('Camera.available', then: fn ($available) => print((int) $available));
Nsh::call('Share.show', [['text' => 'Hello from SurfacePHP']]);
```

Picked files and photos return metadata and Base64 bytes. Location watches
and speech recognition return session IDs; call their `next` methods to
receive successive events and `stop` (or `Speech.abort`) to end a session.
Push registration on Android needs a push-service provider, and iOS requires
the appropriate signing entitlement. Availability checks do not start
recording or capture photos.

## Optional plugins

Native plugins are separate MIT Composer packages. Only installed plugins
are included in production application bundles.

Device, Clipboard, Files, Notifications, Network, Secure Storage, Camera,
Biometrics, Haptics, Location, Share, Permissions and QR Scanner are available as
independent packages. OS coverage varies; see
[platform capabilities](../../docs/plugin-platforms.md) and
[plugin development](../../docs/plugins.md).
