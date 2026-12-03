#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
if [[ $# -lt 1 || $# -gt 2 ]]; then
    echo "Usage: bash scripts/build-android-sdk.sh <source-built dual-ABI.apk> [SDK directory]" >&2
    exit 1
fi
apk="$(realpath -- "$1")"
sdk_root="$(realpath -m -- "${2:-$root/dist/surface-sdk-release}")"
destination="$sdk_root/android"
sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
ndk="${ANDROID_NDK_HOME:-$sdk/ndk/25.2.9519653}"
tools="$sdk/build-tools/36.0.0"
makepad="${MAKEPAD_SOURCE:-$root/.surface/android/makepad-1.0.0}"
commit=6a6466341c228c0f308a5992bd25ae9bbfed5a3c

[[ ! -e "$destination" && ! -L "$destination" ]] || {
    echo "Android template already exists: $destination (choose a fresh SDK directory)" >&2
    exit 1
}
[[ "$(git -C "$makepad" rev-parse HEAD)" == "$commit" ]] || {
    echo "MAKEPAD_SOURCE must be Makepad 1.0.0 ($commit)" >&2
    exit 1
}
"$tools/apksigner" verify --verbose "$apk"
"$tools/zipalign" -c 4 "$apk"
ANDROID_NDK_HOME="$ndk" python3 "$root/platform/android/verify-apk.py" "$apk"

mkdir -p -- "$sdk_root"
staging="$(mktemp -d "$sdk_root/.android-template.XXXXXX")"
trap 'rm -rf -- "$staging"' EXIT
python3 "$root/platform/android/export-template.py" "$apk" "$staging" \
    "$makepad/tools/cargo_makepad/src/android/res" "$root/platform/android/AndroidManifest.xml"
install -m 755 "$root/platform/android/build-prebuilt-apk.sh" "$staging/build-apk.sh"
install -m 644 "$root/platform/android/prepare-app.py" "$staging/prepare-app.py"
install -m 644 "$root/scripts/stage-plugins.py" "$staging/stage-plugins.py"
mv -T -- "$staging" "$destination"
trap - EXIT
echo "Android template installed at $destination"
