#!/usr/bin/env bash
set -euo pipefail
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
tools="$sdk/build-tools/36.0.0"
jar="$sdk/platforms/android-36/android.jar"
ndk="${ANDROID_NDK_HOME:-$sdk/ndk/25.2.9519653}"
cli="${1:?Usage: build-probe-apk.sh <x86_64 CLI executable> <output APK>}"
output="$(realpath -m -- "${2:?Supply output APK}")"
stage="$(mktemp -d "${TMPDIR:-/tmp/opencode}/surface-web-probe.XXXXXX")"
trap 'rm -rf -- "$stage"' EXIT
mkdir -p "$stage"/{assets,classes,dex,lib/x86_64}
cp -r "$here/probe/public" "$here/probe/router.php" "$stage/assets/"
install -m 755 "$cli" "$stage/lib/x86_64/libsurface_php_cli.so"
"$ndk/toolchains/llvm/prebuilt/linux-x86_64/bin/llvm-strip" --strip-unneeded "$stage/lib/x86_64/libsurface_php_cli.so"
javac --release 8 -classpath "$jar" -d "$stage/classes" "$here/probe/ProbeActivity.java"
"$tools/d8" --lib "$jar" --min-api 33 --output "$stage/dex" "$stage/classes/dev/surfacephp/webprobe/ProbeActivity.class"
"$tools/aapt" package -f -I "$jar" -S "$here/probe/res" -M "$here/probe/AndroidManifest.xml" -A "$stage/assets" -F "$stage/unaligned.apk"
python3 - "$stage" <<'PY'
from pathlib import Path
import sys, zipfile
root = Path(sys.argv[1])
with zipfile.ZipFile(root / 'unaligned.apk', 'a', compression=zipfile.ZIP_DEFLATED) as z:
    z.write(root / 'dex/classes.dex', 'classes.dex')
    binary = root / 'lib/x86_64/libsurface_php_cli.so'
    z.write(binary, binary.relative_to(root))
PY
keytool -genkeypair -keystore "$stage/debug.keystore" -storepass android -keypass android -alias androiddebugkey -keyalg RSA -keysize 2048 -validity 30 -dname 'CN=SurfacePHP Isolated Probe'
"$tools/zipalign" -f 4 "$stage/unaligned.apk" "$stage/aligned.apk"
"$tools/apksigner" sign --ks "$stage/debug.keystore" --ks-pass pass:android --out "$output" "$stage/aligned.apk"
"$tools/apksigner" verify --verbose "$output"
