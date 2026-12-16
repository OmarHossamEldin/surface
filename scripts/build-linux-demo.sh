#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
prefix="${SURFACE_PHP_PREFIX:-$root/.surface/runtime}"
profile="${SURFACE_PROFILE:-release}"
destination="$root/dist/surface-demo-$profile"

cd "$root"
if [[ ! -x "$prefix/bin/php-config" || ! -f "$prefix/lib/libphp.so" ]]; then
    echo "Build embedded PHP first: bash scripts/build-linux-runtime.sh" >&2
    exit 1
fi

[[ -s composer.lock ]] || { echo "Missing composer.lock" >&2; exit 1; }
composer install --no-dev --no-interaction --no-plugins --no-scripts
PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib" \
    bash scripts/cargo-linux.sh build --locked --profile "$profile"

mkdir -p "$destination/lib" "$destination/app"
if [[ "$profile" == dev ]]; then
    binary="$root/target/debug/surface"
else
    binary="$root/target/$profile/surface"
fi
install -m 755 "$binary" "$destination/surface.bin"
install -m 644 "$prefix/lib/libphp.so" "$destination/lib/libphp.so"
cp -a "$root/src" "$root/vendor" "$root/examples" "$destination/app/"
install -m 755 "$root/scripts/linux-launcher.sh" "$destination/surface"
install -m 644 "$root/LICENSE" "$destination/LICENSE"
php_license="${SURFACE_PHP_LICENSE:-$root/.surface/php-8.5.12/source/LICENSE}"
if [[ -f "$php_license" ]]; then
    install -m 644 "$php_license" "$destination/PHP-LICENSE"
fi

echo "Demo installed at $destination/surface"
