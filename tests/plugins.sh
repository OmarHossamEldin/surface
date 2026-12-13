#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
sdk="${1:-$root/dist/surface-sdk-release/surface}"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT

composer install --working-dir="$root/examples/device" --no-dev --no-interaction
"$sdk" check "$root/examples/device" | grep -F 'Platform: linux'
"$sdk" build "$root/examples/device" "$work/device"
[[ -f "$work/device/lib/plugins/libsurface_plugin_device.so" ]]
[[ ! -d "$work/device/app/vendor/surfacephp/device/target" ]]
"$work/device/surface" --check | grep -F 'Platform: linux'
mkdir -p "$work/site/public"
cp -a "$root/examples/device/vendor" "$work/site/"
cat > "$work/site/surface.web.json" <<'JSON'
{"mode":"web","title":"Device","entry":"index.php","public":"public","native":["device.info"]}
JSON
cat > "$work/site/public/index.php" <<'PHP'
<?php
require getenv('SURFACE_AUTOLOAD');
require dirname(__DIR__).'/vendor/autoload.php';
$info = Surface\Device\Device::info();
try {
    Surface\Native::call('device', 'forbidden');
} catch (Surface\NativePluginException $e) {
    if ($info['platform'] === 'linux' && str_contains($e->getMessage(), 'not enabled')) {
        file_put_contents(dirname(__DIR__).'/verified', 'linux');
    }
}
PHP
"$sdk" check "$work/site"
test "$(cat "$work/site/verified")" = linux
rm "$work/site/verified"
"$sdk" build "$work/site" "$work/web-device"
"$work/web-device/surface" --check
test "$(cat "$work/web-device/app/verified")" = linux
mkdir "$work/empty-cache"
if SURFACE_PLUGIN_CACHE="$work/empty-cache" "$sdk" check "$root/examples/device"; then
    echo "Missing installed native plugin should fail before application startup" >&2
    exit 1
fi

"$sdk" new "$work/without-plugin"
"$sdk" build "$work/without-plugin" "$work/plain"
if find "$work/plain" -name 'libsurface_plugin_*.so' -print -quit | grep -q .; then
    echo "Unused plugin was included in a plain application" >&2
    exit 1
fi
"$work/plain/surface" --check | grep -F 'Count: 2'
echo "Optional plugin packaging tests passed"
