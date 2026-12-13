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

The Linux GUI probe builds standalone bundles, checks both session counters,
and clicks a Livewire 3 action in Laravel without losing the Blade counter.
Both source fixtures use intentionally public test-only secrets; do not deploy them.
