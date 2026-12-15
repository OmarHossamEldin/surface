# Hybrid and Web Mode — 0.4.1 development builds

Linux x64 supports a native PHP shell and a local PHP website in one window.
Use GTK 4 with WebKitGTK 6.0 for Hybrid. Standalone Web Mode uses GTK 3 and
WebKitGTK 4.1. Other platforms have not passed these hybrid checks.

```sh
surface init demo --hybrid
surface check demo
surface run demo
surface build demo demo.surface
./demo.surface/surface
```

The native `app.php` uses `Navigator` and renders a `Hybrid::view` on the
website route. The host starts a loopback PHP server for `public/index.php`.
Keep both entry points in one project. Use local absolute paths, including
the query string. Use distinct node IDs for separate WebViews.

```php
Hybrid::view('cart', '/cart?step=1', actions: [
    'done' => static fn() => $navigation->pop(),
]);
```

On the trusted local page, `window.nsh.postMessage('done')` invokes the
named callback. Other messages are ignored. Keep native back navigation
available. The Hybrid WebView is private; do not depend on cookies surviving
unmount or restart. Native signals participate in development reload.
The web backend is a separate PHP process and does not share PHP objects.

## Web Mode verification

Linux WebKitGTK and Android x86_64 WebView ran packaged Laravel Livewire
and Symfony UX fixtures, including login across restarts, multipart uploads
and authenticated CSV/PDF downloads. Android's Livewire 3 fixture opts into
`SURFACE_ANDROID_WEB_ALLOW_EVAL=1` for the Alpine expression evaluator.

[Windows WebView2, macOS WKWebView and iOS Simulator WKWebView](https://github.com/SurfacePHP/surface/actions/runs/49290717079)
ran a plain PHP form in test hosts. Each submitted twice through the shared
router and verified JavaScript, CSRF, redirects and session state. PHP ran
on the CI host. These probes do not establish standalone packaging support.

## Standalone Linux Web Mode

WebKit stores persistent cookies in an isolated profile under
`$XDG_DATA_HOME/surfacephp/web` (default `~/.local/share/surfacephp/web`).
The profile key is the canonical project path, so moving a bundle starts a
fresh profile. Session-only cookies still expire on close. To stay signed in,
the framework must issue a persistent cookie and retain its server-side session.
The private launch cookie is renewed on every start. The loopback port can
change; do not rely on origin-bound local storage surviving a restart.

The Linux PHP web server allows up to 64 MiB per uploaded file and 72 MiB
per POST including multipart overhead. Framework limits may be lower.
Use `Content-Disposition: attachment` for generated downloads.

## Server-side plugins

For an existing site use `surface wrap ./site --prepare`. Install the
plugin in the site's Composer project, then add `"native": ["device.info"]`
to `surface.web.json` in either mode. Load the SurfacePHP and project autoloaders
once in the PHP front controller:

```php
require_once getenv('SURFACE_AUTOLOAD');
require_once dirname(__DIR__) . '/vendor/autoload.php';
$platform = \Surface\Device\Device::info()['platform'];
```

The Linux launcher loads installed native libraries. The server uses a
private Unix socket with exact operation names, no wildcard and no public
HTTP dispatcher. Keep operation selection in trusted PHP. Use immediate
operations; Web Mode has no native UI tick loop for pending requests.
Limits: 1 MiB request, 8 MiB response including framing, 30 s read timeout.
Build frontend assets before packaging and configure writable framework
storage. Local `.env` files are excluded.

## Contracts

`surface --nsh-api` reports `protocol`. Snapshot, native plugin ABI, preview
and web socket messages are independently versioned at 1 (`Surface\Protocol`).
Composer plugins may declare integer `extra.surfacephp.abi` (default 1).
Dynamic libraries must export `surface_plugin_abi_version` returning 1.
Return either `{"ok":true,"value":null}` (any JSON value) or
`{"ok":false,"error":"message"}`. Do not combine `error` and `value`.
`composer check` compares public PHP signatures, including named arguments,
against `tests/fixtures/php-api-0.3.json`. Review changes before regenerating
with `php tests/php-contract.php --write`.
