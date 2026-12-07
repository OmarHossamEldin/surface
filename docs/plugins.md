# SurfacePHP plugins

Official plugins are optional, MIT-licensed Composer packages. A package
contains a PHP API, its native implementation, and metadata identifying the
native plugin. Packages can have independent repositories, releases and
issue trackers. The first package is `surfacephp/device`.

The Device plugin is maintained independently. For local SDK development,
place its checkout at `plugins/device/` before running
`scripts/build-plugins.sh` or `tests/plugins.sh`.

```json
{
  "name": "surfacephp/device",
  "extra": {
    "surfacephp": {
      "plugin": "device"
    }
  }
}
```

The application developer installs only the packages they need. Packaging
discovers installed packages from Composer's installed metadata, and
includes only the corresponding native libraries. The project SDK and
native plugin artifacts are separate; an application that does not install
Device must not contain its native library.

## Application API

```php
use Surface\Device\Device;

$info = Device::info();
```

Plugin authors use the core `Surface\Native` bridge; application
developers normally use the typed PHP API of their selected plugin.

## Native ABI v1

Linux and Android plugins use a small C ABI. Every native plugin exposes:

```c
uint32_t surface_plugin_abi_version(void);
const char *surface_plugin_id(void);
char *surface_plugin_call(const char *operation, const char *json_payload);
void surface_plugin_free(char *response);
```

The response is UTF-8 JSON with either `{"ok":true,"value":...}` or
`{"ok":false,"error":"..."}`. Plugin-owned response memory is freed by the
plugin, and the host keeps the loaded library alive while using its
functions.

Native plugins are trusted application code, not a sandbox for arbitrary
downloaded code. The runtime loads explicitly packaged libraries from the
configured plugin directory. Android packages the relevant `.so` in each
ABI's native-library directory. Production distribution must use the
platform's signing and application permissions.

The host supports immediate responses and asynchronous request handles.
PHP uses the same `NativeRequest` interface on all platforms:

```php
use Surface\Biometrics\Biometrics;

Biometrics::authenticate()->then(
    fn (bool $authenticated) => $status->set($authenticated ? 'Authenticated' : 'Cancelled'),
    fn (Throwable $error) => $status->set($error->getMessage()),
);
```

The Android implementation registers only selected Composer plugin classes
and manifest permissions. iOS/tvOS link selected implementations statically.
Linux, Windows and macOS load packaged native libraries. See
[platform capabilities](plugin-platforms.md) for available operations and
verification status.
