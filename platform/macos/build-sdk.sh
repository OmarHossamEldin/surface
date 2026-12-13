#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
[[ "$(uname -s)" == Darwin ]] || { echo "Run on a macOS host with Xcode tools." >&2; exit 1; }
arch="$(uname -m)"
case "$arch" in
    arm64) target=aarch64-apple-darwin ;;
    x86_64) target=x86_64-apple-darwin ;;
    *) echo "Unsupported architecture: $arch" >&2; exit 1 ;;
esac
prefix="$root/.surface/macos/php-8.5.12/$arch/install"
[[ -x "$prefix/bin/php-config" && -f "$prefix/lib/libphp.dylib" ]] || {
    echo "Run platform/macos/build-php.sh first." >&2; exit 1;
}
destination="$root/dist/surface-sdk-macos-$arch"
[[ ! -e "$destination" ]] || { echo "Output already exists: $destination" >&2; exit 1; }
mkdir -p "$root/dist"
stage="$(mktemp -d "$root/dist/.macos-sdk.XXXXXX")"
trap 'rm -rf -- "$stage"' EXIT
bundle="$stage/Surface.app/Contents"
mkdir -p "$bundle/MacOS" "$bundle/Frameworks" "$bundle/Resources/sdk"
cd "$root"
export MACOSX_DEPLOYMENT_TARGET=14.0
export PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib"
cargo rustc --locked --release --target "$target" --bin surface -- \
    -C 'link-arg=-Wl,-rpath,@executable_path/../Frameworks'
install -m 755 "target/$target/release/surface" "$bundle/MacOS/surface.bin"
python3 scripts/build-desktop-core.py "$stage/surface-core.bin" --target "$target"
codesign --force --sign - "$stage/surface-core.bin"
install -m 755 "$prefix/lib/libphp.dylib" "$bundle/Frameworks/libphp.dylib"
install -m 755 "$prefix/bin/php" "$bundle/MacOS/php"
xcrun clang -arch "$arch" "$root/platform/macos/launcher.c" -o "$bundle/MacOS/surface"
python3 "$root/scripts/stage-php-sdk.py" "$root" "$bundle/Resources/sdk"
mkdir "$bundle/Resources/app"
cp "$root/templates/app.php" "$bundle/Resources/app/"
cp -R "$root/templates" "$stage/"
cp "$root/LICENSE" "$root/NSH-LICENSE" "$prefix/../PHP-LICENSE" "$stage/"
cp "$root/NSH-LICENSE" "$bundle/Resources/"
install -m 755 "$root/platform/macos/surface.sh" "$stage/surface"
install -m 644 "$root/platform/macos/package.py" "$stage/package.py"
install -m 644 "$root/scripts/stage-plugins.py" "$stage/stage-plugins.py"
install -m 644 "$root/scripts/native-features.py" "$stage/native-features.py"
install -m 644 "$root/scripts/watch-project.py" "$stage/watch-project.py"
install -m 644 "$root/scripts/update-sdk.py" "$stage/update-sdk.py"
install -m 644 "$root/scripts/preview-server.py" "$stage/preview-server.py"
install -m 644 "$root/scripts/preview-worker.php" "$stage/preview-worker.php"
python3 -c 'import tomllib; print(tomllib.load(open("Cargo.toml", "rb"))["package"]["version"])' > "$stage/sdk-version"
if [[ -d "$root/.surface/plugins/macos/$arch" ]]; then
    mkdir -p "$stage/plugins/macos/$arch"
    cp -R "$root/.surface/plugins/macos/$arch/." "$stage/plugins/macos/$arch/"
fi
install -m 644 "$root/platform/macos/Info.plist" "$bundle/Info.plist"
plutil -lint "$bundle/Info.plist"
for binary in "$bundle/MacOS/surface" "$bundle/MacOS/surface.bin" \
    "$bundle/MacOS/php" "$bundle/Frameworks/libphp.dylib"; do
    xcrun lipo "$binary" -verify_arch "$arch"
    # Minimal PHP must not accidentally pick up Homebrew/host libraries.
    if otool -L "$binary" | tail -n +2 | awk '{print $1}' |
        grep -Ev '^(/usr/lib/|/System/Library/|@rpath/libphp\.dylib$)' ; then
        echo "Non-portable dependency in $binary" >&2
        exit 1
    fi
    codesign --force --sign - "$binary"
done
codesign --force --sign - "$stage/Surface.app"
codesign --verify --deep --strict "$stage/Surface.app"
"$stage/surface" check "$root/templates"
"$bundle/MacOS/surface" --check
mv "$stage" "$destination"
trap - EXIT
echo "SDK installed at $destination/surface"
