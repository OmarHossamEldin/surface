#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
prefix="${SURFACE_PHP_PREFIX:-$root/.surface/runtime}"
profile="${SURFACE_PROFILE:-release}"
destination="$root/dist/surface-sdk-$profile"
cache="$(realpath -m -- "${SURFACE_PLUGIN_CACHE:-$root/.surface/plugins}")"

if [[ ! -x "$prefix/bin/php-config" || ! -x "$prefix/bin/php" || ! -f "$prefix/lib/libphp.so" ]]; then
    echo "Build embedded PHP first: bash scripts/build-linux-runtime.sh" >&2
    exit 1
fi
cd -- "$root"
PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib" \
    cargo build --locked --profile "$profile"

binary="$root/target/$profile/surface"
if [[ "$profile" == dev ]]; then
    binary="$root/target/debug/surface"
fi

mkdir -p "$destination/lib" "$destination/sdk"
install -m 755 "$binary" "$destination/surface.bin"
install -m 755 "$(dirname "$binary")/surface-web" "$destination/surface-web.bin"
install -m 755 "$prefix/bin/php" "$destination/php.bin"
install -m 644 "$prefix/lib/libphp.so" "$destination/lib/libphp.so"
bash "$root/scripts/bundle-php-deps.sh" "$prefix/bin/php" "$destination/lib" php-cli-dependencies.txt
bash "$root/scripts/bundle-php-deps.sh" "$prefix/lib/libphp.so" "$destination/lib"
if [[ "$profile" == release ]]; then
    strip --strip-unneeded "$destination/surface.bin" "$destination/surface-web.bin" "$destination/lib/libphp.so"
    strip --strip-debug "$destination/php.bin"
fi
cp -a "$root/src" "$root/autoload.php" "$destination/sdk/"
cargo metadata --locked --format-version 1 | python3 -c '
import json, pathlib, shutil, sys
destination = pathlib.Path(sys.argv[1])
for package in json.load(sys.stdin)["packages"]:
    if not package["name"].startswith("makepad-"):
        continue
    resources = pathlib.Path(package["manifest_path"]).parent / "resources"
    if resources.is_dir():
        shutil.copytree(resources, destination / package["name"].replace("-", "_") / "resources", dirs_exist_ok=True)
' "$destination/makepad-resources"
install -m 644 "$root/runtime/web-router.php" "$destination/sdk/web-router.php"
cp -a "$root/templates" "$destination/"
install -m 755 "$root/scripts/surface-cli.sh" "$destination/surface"
install -m 755 "$root/scripts/app-launcher.sh" "$destination/app-launcher.sh"
install -m 644 "$root/scripts/stage-plugins.py" "$destination/stage-plugins.py"
install -m 644 "$root/scripts/wrap-web.py" "$destination/wrap-web.py"
install -m 644 "$root/scripts/init-project.py" "$destination/init-project.py"
if [[ -d "$root/platform/linux" ]]; then
    cp -a "$root/platform/linux" "$destination/"
fi
if [[ -d "$cache" ]]; then
    mkdir -p "$destination/plugins"
    cp -a "$cache/." "$destination/plugins/"
fi
install -m 644 "$root/LICENSE" "$destination/LICENSE"
php_license="${SURFACE_PHP_LICENSE:-$root/.surface/php-8.5.12/source/LICENSE}"
if [[ -f "$php_license" ]]; then
    install -m 644 "$php_license" "$destination/PHP-LICENSE"
fi
echo "SDK installed at $destination/surface"
