#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
prefix="${SURFACE_PHP_PREFIX:-$root/.surface/runtime}"
profile="${SURFACE_PROFILE:-release}"
[[ "$profile" =~ ^[[:alnum:]_-]+$ ]] || { echo "Invalid SDK profile" >&2; exit 1; }
destination="$root/dist/surface-sdk-$profile"
cache="$(realpath -m -- "${SURFACE_PLUGIN_CACHE:-$root/.surface/plugins}")"

if [[ ! -x "$prefix/bin/php-config" || ! -x "$prefix/bin/php" || ! -f "$prefix/lib/libphp.so" ]]; then
    echo "Build embedded PHP first: bash scripts/build-linux-runtime.sh" >&2
    exit 1
fi
cd -- "$root"
PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib" \
    bash scripts/cargo-linux.sh build --locked --profile "$profile"

binary="$root/target/$profile/surface"
if [[ "$profile" == dev ]]; then
    binary="$root/target/debug/surface"
fi

mkdir -p "$root/dist"
output="$destination"
destination="$(mktemp -d "$root/dist/.sdk.XXXXXXXX")"
trap 'rm -rf -- "$destination"' EXIT
mkdir -p "$destination/lib" "$destination/sdk"
install -m 755 "$binary" "$destination/surface.bin"
install -m 755 "$(dirname "$binary")/surface-web" "$destination/surface-web.bin"
PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib" \
    python3 scripts/build-desktop-core.py "$destination/surface-core.bin" --profile "$profile"
PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib" \
    python3 scripts/build-desktop-core.py "$destination/surface-native.bin" --profile "$profile" --without-webview
install -m 755 "$prefix/bin/php" "$destination/php.bin"
install -m 644 "$prefix/lib/libphp.so" "$destination/lib/libphp.so"
bash "$root/scripts/bundle-php-deps.sh" "$prefix/bin/php" "$destination/lib" php-cli-dependencies.txt
bash "$root/scripts/bundle-php-deps.sh" "$prefix/lib/libphp.so" "$destination/lib"
if [[ "$profile" == release ]]; then
    strip --strip-unneeded "$destination/surface.bin" "$destination/surface-core.bin" \
        "$destination/surface-native.bin" "$destination/surface-web.bin" "$destination/lib/libphp.so"
    strip --strip-debug "$destination/php.bin"
fi
python3 "$root/scripts/stage-php-sdk.py" "$root" "$destination/sdk"
install -m 644 "$root/runtime/web-router.php" "$destination/sdk/web-router.php"
cp -a "$root/templates" "$destination/"
install -m 755 "$root/scripts/surface-cli.sh" "$destination/surface"
install -m 755 "$root/scripts/app-launcher.sh" "$destination/app-launcher.sh"
install -m 644 "$root/scripts/stage-plugins.py" "$destination/stage-plugins.py"
install -m 644 "$root/scripts/native-features.py" "$destination/native-features.py"
install -m 644 "$root/scripts/wrap-web.py" "$destination/wrap-web.py"
install -m 644 "$root/scripts/init-project.py" "$destination/init-project.py"
install -m 644 "$root/scripts/watch-project.py" "$destination/watch-project.py"
install -m 644 "$root/scripts/update-sdk.py" "$destination/update-sdk.py"
install -m 644 "$root/scripts/preview-server.py" "$destination/preview-server.py"
install -m 644 "$root/scripts/preview-worker.php" "$destination/preview-worker.php"
python3 -c 'import tomllib; print(tomllib.load(open("Cargo.toml", "rb"))["package"]["version"])' > "$destination/sdk-version"
if [[ -d "$root/platform/linux" ]]; then
    cp -a "$root/platform/linux" "$destination/"
fi
if [[ -d "$cache" ]]; then
    mkdir -p "$destination/plugins"
    cp -a "$cache/." "$destination/plugins/"
fi
install -m 644 "$root/LICENSE" "$destination/LICENSE"
install -m 644 "$root/NSH-LICENSE" "$destination/NSH-LICENSE"
php_license="${SURFACE_PHP_LICENSE:-$root/.surface/php-8.5.12/source/LICENSE}"
if [[ -f "$php_license" ]]; then
    install -m 644 "$php_license" "$destination/PHP-LICENSE"
fi
chmod 755 "$destination"
rm -rf -- "$output"
mv -- "$destination" "$output"
trap - EXIT
echo "SDK installed at $output/surface"
