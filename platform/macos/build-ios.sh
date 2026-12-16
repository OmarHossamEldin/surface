#!/usr/bin/env bash
set -euo pipefail
sdk="$(cd "$(dirname "$0")" && pwd -P)"
project="$(cd "$1" && pwd -P)"
target="${SURFACE_IOS_TARGET:-aarch64-apple-ios-sim}"
case "$target" in
    aarch64-apple-ios-sim|aarch64-apple-ios|x86_64-apple-ios) ;;
    *) echo "Unsupported iOS target: $target" >&2; exit 2 ;;
esac
"$sdk/Surface.app/Contents/MacOS/php" "$sdk/mobile.php" ios "$project"
for tool in xcrun rustup cargo composer php; do
    command -v "$tool" >/dev/null || { echo "Missing iOS build tool: $tool" >&2; exit 1; }
done
rustup target list --toolchain "${RUSTUP_TOOLCHAIN:-stable}" --installed | grep -Fxq "$target" || {
    echo "Install the Rust target: rustup target add $target" >&2; exit 1
}
cache="${XDG_CACHE_HOME:-$HOME/Library/Caches}/surfacephp/ios"
digest="$(shasum -a 256 "$sdk/ios-builder.tar.gz")"
builder="$cache/${digest%% *}"
mkdir -p "$builder"
if [[ ! -f "$builder/.ready" ]]; then
    tar -xzf "$sdk/ios-builder.tar.gz" -C "$builder"
    touch "$builder/.ready"
fi
prefix="$builder/.surface/apple/php-8.5.12/$target/${APPLE_DEPLOYMENT_TARGET:-17.0}/install-path"
if [[ -z "${APPLE_PHP_PREFIX:-}" && ( ! -s "$prefix" || ! -f "$(cat "$prefix")/lib/libphp.a" ) ]]; then
    export PHP_SOURCE_ARCHIVE="${PHP_SOURCE_ARCHIVE:-$cache/php-8.5.12.tar.xz}"
    if [[ ! -f "$PHP_SOURCE_ARCHIVE" ]]; then
        part="$(mktemp "$cache/php.XXXXXXXX")"
        trap 'rm -f "$part"' EXIT
        curl --proto '=https' -fsSL --retry 3 https://www.php.net/distributions/php-8.5.12.tar.xz -o "$part"
        echo "08bc2eba2a588654ade1357174aa646b761556c862dda0678345ee29ed481209  $part" | shasum -a 256 -c -
        mv "$part" "$PHP_SOURCE_ARCHIVE"
    fi
    bash "$builder/platform/apple/build-php.sh" "$target"
fi
export APPLE_APP_OUTPUT="${APPLE_APP_OUTPUT:-$project/dist/ios/$target}"
exec bash "$builder/platform/apple/build-app.sh" "$target" "$project"
