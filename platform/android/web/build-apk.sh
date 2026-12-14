#!/usr/bin/env bash
set -euo pipefail
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../../.." && pwd)"
project="$(realpath -- "${1:?Usage: build-apk.sh <project> <output.apk> [ABI ...]}")"
output="$(realpath -m -- "${2:?Supply output APK}")"
shift 2
: "${SURFACE_ANDROID_APP_ID:?Supply Android application ID}"
: "${SURFACE_ANDROID_LABEL:?Supply Android application label}"
sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
tools="$sdk/build-tools/36.0.0"
jar="$sdk/platforms/android-36/android.jar"
ndk="${ANDROID_NDK_HOME:-$sdk/ndk/25.2.9519653}"
cli_root="${SURFACE_ANDROID_WEB_CLI_ROOT:-${TMPDIR:-/tmp/opencode}/surfacephp-web-php}"
stage="$(mktemp -d "${TMPDIR:-/tmp/opencode}/surface-web-apk.XXXXXX")"
trap 'rm -rf -- "$stage"' EXIT
mkdir -p "$stage"/{assets,classes,dex,lib}
python3 "$here/stage-project.py" "$project" "$output" "$stage" "$SURFACE_ANDROID_APP_ID" "$SURFACE_ANDROID_LABEL"
cp "${SURFACE_ANDROID_WEB_ROUTER:-$root/runtime/web-router.php}" "$stage/assets/web-router.php"
cp "$here/router.php" "$stage/assets/router.php"
if [[ "${SURFACE_ANDROID_WEB_ALLOW_EVAL:-0}" == 1 ]]; then
    # Livewire 3's bundled Alpine compiles directive expressions at runtime.
    sed -i "s/script-src 'self' 'unsafe-inline'/script-src 'self' 'unsafe-inline' 'unsafe-eval'/" "$stage/assets/router.php"
fi
abis=("$@")
if [[ ${#abis[@]} -eq 0 ]]; then abis=(arm64-v8a x86_64); fi
for abi in "${abis[@]}"; do
    case "$abi" in arm64-v8a|x86_64) ;; *) echo "Unsupported ABI: $abi" >&2; exit 1;; esac
    binary="$cli_root/$abi/install/lib/libsurface_php_cli.so"
    for license in "$cli_root/$abi/install/licenses/"*.txt; do
        if [[ -f "$license" ]]; then cp "$license" "$stage/assets/"; fi
    done
    ANDROID_NDK_HOME="$ndk" python3 "${SURFACE_ANDROID_WEB_VERIFY:-$root/platform/android/verify-php-symbols.py}" "$abi" "$binary"
    install -Dm755 "$binary" "$stage/lib/$abi/libsurface_php_cli.so"
    "$ndk/toolchains/llvm/prebuilt/linux-x86_64/bin/llvm-strip" --strip-unneeded "$stage/lib/$abi/libsurface_php_cli.so"
done
javac --release 8 -classpath "$jar" -d "$stage/classes" "$here/WebActivity.java"
mapfile -d '' classes < <(find "$stage/classes" -name '*.class' -print0)
"$tools/d8" --lib "$jar" --min-api 33 --output "$stage/dex" "${classes[@]}"
"$tools/aapt" package -f -I "$jar" -S "$here/res" -M "$stage/AndroidManifest.xml" -A "$stage/assets" -F "$stage/unaligned.apk"
python3 - "$stage" <<'PY'
from pathlib import Path
import sys, zipfile
root = Path(sys.argv[1])
with zipfile.ZipFile(root / 'unaligned.apk', 'a', compression=zipfile.ZIP_DEFLATED) as z:
    for binary in (root / 'lib').rglob('*.so'):
        z.write(binary, binary.relative_to(root))
    for dex in (root / 'dex').glob('*.dex'):
        z.write(dex, dex.name)
PY
keystore="${SURFACE_ANDROID_KEYSTORE:-$HOME/.android/debug.keystore}"
if [[ ! -f "$keystore" ]]; then
    mkdir -p "$(dirname "$keystore")"
    keytool -genkeypair -keystore "$keystore" -storepass android -keypass android -alias androiddebugkey -keyalg RSA -keysize 2048 -validity 10000 -dname 'CN=SurfacePHP Debug'
fi
mkdir -p "$(dirname "$output")"
"$tools/zipalign" -f 4 "$stage/unaligned.apk" "$stage/aligned.apk"
"$tools/apksigner" sign --ks "$keystore" --ks-pass pass:android --key-pass pass:android --ks-key-alias androiddebugkey --out "$output" "$stage/aligned.apk"
"$tools/apksigner" verify --verbose "$output"
echo "APK: $output"
