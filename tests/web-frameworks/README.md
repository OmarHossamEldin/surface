# Real framework web fixtures

Run from the repository root:

```sh
tests/web-frameworks/prepare.sh
python3 tests/web-frameworks/verify.py
SURFACE_SDK=dist/surface-sdk-dev/surface python3 tests/web-frameworks/gui.py
```

Preparation copies the fixture sources into `.surface/web-framework-fixtures/{laravel,symfony}` and installs project-local Composer packages (no global installation). Requires Composer and the bundled `.surface/runtime/bin/php` CLI; `PHP_BIN` and `COMPOSER_BIN` can override the paths. Composer needs access to Packagist or a populated local cache.

Both apps use real framework bootstrap and routing, render their native Blade/Twig views at `/`, and handle `POST /increment` with a session counter and redirect. Laravel also exercises its standard web middleware and CSRF token. The verification uses a separate loopback PHP built-in server for each app, checks cookie persistence and session isolation, and shuts down each server. It does not require Surface web runtime.

Front controllers for subsequent Surface wrap/check tests:

- `.surface/web-framework-fixtures/laravel/public/index.php`
- `.surface/web-framework-fixtures/symfony/public/index.php`

Preparation also needs npm for Stimulus. The Symfony UX Live Component
controller comes from the locked Composer package. All scripts run locally.
The HTTP test rejects bad CSRF tokens, incorrect test passcodes and anonymous exports.

The Linux GUI probe needs Xwayland, xauth, Python Xlib, ImageMagick, Tesseract
and pdftotext. It builds standalone bundles in an isolated home, signs in as
the fixture user Alice (passcode `1234`), closes the GTK window, starts a new
process and submits a protected form. Both apps explicitly issue persistent
session cookies. It types three bursts into Livewire and Symfony UX inputs,
checks each server-rendered preview and verifies the save redirect.
The upload probe supplies 127-byte and 16 MiB files via `DataTransfer` to a
native multipart form and compares SHA-256 digests. It does not exercise the
OS picker. CSV bytes and extracted PDF text are checked in the private Downloads
directory. To test a local Web Mode build, set `SURFACE_WEB_TEST_BIN=target/debug/surface-web`.

For Android, run `bash platform/android/web/build-cli.sh x86_64` with the
Android r25c NDK, prepare the emulator, then run `bash tests/web-frameworks/android.sh symfony`
or `bash tests/web-frameworks/android.sh laravel`. Each invocation stages a clean
fixture, starts a disposable emulator and reads the Android accessibility tree
with OCR fallback. Downloads go through the system document picker.

The `web-probes` option in Native SDK verification launches test-only hosts
for macOS and iOS Simulator WKWebView and Windows WebView2 with the shared PHP router. These
probes check a plain PHP form, JavaScript, two CSRF-protected submissions,
cookies and redirects. They do not package desktop Web Mode applications.
Both source fixtures use intentionally public test-only secrets; do not deploy them.
