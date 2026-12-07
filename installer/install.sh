#!/bin/sh
set -eu

fail() {
    printf 'surface: %s\n' "$*" >&2
    exit 1
}

case "$(uname -s)" in
    Linux) system=linux ;;
    Darwin) system=macos ;;
    MINGW*|MSYS*|CYGWIN*) system=windows ;;
    *) fail "Unsupported operating system" ;;
esac
case "$(uname -m)" in
    x86_64|amd64|AMD64) arch=x64 ;;
    aarch64|arm64|ARM64) arch=arm64 ;;
    *) fail "Unsupported architecture" ;;
esac
target="$system-$arch"

for command in curl unzip awk grep mktemp; do
    command -v "$command" >/dev/null 2>&1 || fail "Missing required tool: $command"
done
if command -v sha256sum >/dev/null 2>&1; then
    checksum() { sha256sum "$1" | awk '{print $1}'; }
elif command -v shasum >/dev/null 2>&1; then
    checksum() { shasum -a 256 "$1" | awk '{print $1}'; }
else
    fail "A SHA-256 checksum tool is required"
fi

base="${SURFACE_RELEASE_BASE:-https://github.com/surfacephp/surface/releases/latest/download}"
base="${base%/}"
case "$base" in
    https://*) protocol='=https' ;;
    file://*) protocol='=file' ;;
    *) fail "Release URLs must use HTTPS" ;;
esac
fetch() {
    curl -fsSL --proto "$protocol" --proto-redir "$protocol" "$1" -o "$2"
}

destination="${SURFACE_INSTALL_DIR:-$HOME/.surfacephp/sdk}"
parent="$(dirname "$destination")"
mkdir -p "$parent"
parent="$(cd "$parent" && pwd -P)"
destination="$parent/$(basename "$destination")"
lock="$parent/.surface-install-lock"
mkdir "$lock" 2>/dev/null || fail "Another installation is in progress"
temporary=''
cleanup() {
    if [ -n "$temporary" ]; then
        rm -rf "$temporary"
    fi
    rmdir "$lock"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
[ ! -e "$destination" ] && [ ! -L "$destination" ] || fail "SDK directory already exists; use surface update"
temporary="$(mktemp -d "$parent/.surface-install.XXXXXX")"

fetch "$base/install-$target.txt" "$temporary/manifest"
IFS=' ' read -r version expected extra < "$temporary/manifest"
[ -z "$extra" ] || fail "Invalid release manifest"
printf '%s\n' "$version" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[A-Za-z0-9.-]+)?$' || fail "Invalid release version"
printf '%s\n' "$expected" | grep -Eq '^[a-f0-9]{64}$' || fail "Invalid release checksum"

printf 'Installing SurfacePHP %s for %s...\n' "$version" "$target"
fetch "$base/surface-sdk-$target.zip" "$temporary/sdk.zip"
[ "$(checksum "$temporary/sdk.zip")" = "$expected" ] || fail "SDK archive SHA-256 mismatch"

unzip -Z1 "$temporary/sdk.zip" > "$temporary/entries"
awk '
    /^\// || /[\\:]/ { exit 1 }
    {
        count = split($0, parts, "/")
        for (i = 1; i <= count; i++) {
            if (parts[i] == ".." || parts[i] == "." || (parts[i] == "" && i != count)) exit 1
        }
    }
' "$temporary/entries" || fail "Unsafe SDK archive path"
unzip -Z -l "$temporary/sdk.zip" > "$temporary/attributes"
if grep -Eq '^[lbcps][rwx-]{9}[[:space:]]' "$temporary/attributes"; then
    fail "SDK archive contains links or special files"
fi
mkdir "$temporary/extracted"
unzip -q "$temporary/sdk.zip" -d "$temporary/extracted"

sdk="$temporary/extracted"
if [ ! -f "$sdk/sdk-version" ]; then
    set -- "$sdk"/*
    [ "$#" -eq 1 ] && [ -d "$1" ] || fail "Invalid SDK archive layout"
    sdk="$1"
fi
case "$system" in
    windows) launcher=surface.cmd; runtime=surface-native.exe ;;
    macos) launcher=surface; runtime=Surface.app/Contents/MacOS/surface.bin ;;
    linux) launcher=surface; runtime=surface.bin ;;
esac
[ -f "$sdk/$launcher" ] && [ -f "$sdk/$runtime" ] && [ -f "$sdk/sdk-version" ] || fail "Incomplete SDK archive"
[ "$(cat "$sdk/sdk-version")" = "$version" ] || fail "SDK version mismatch"
printf '%s\n' "$base/release-index.json" > "$sdk/release-index-url"
[ ! -e "$destination" ] && [ ! -L "$destination" ] || fail "SDK directory already exists"
mv "$sdk" "$destination"
printf 'Installed SurfacePHP %s at %s\nAdd this directory to PATH, then run surface --version.\n' "$version" "$destination"
