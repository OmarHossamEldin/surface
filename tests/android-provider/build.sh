#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
tools="$sdk/build-tools/36.0.0"
jar="$sdk/platforms/android-36/android.jar"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir "$work/classes"
javac --release 11 -classpath "$jar" -d "$work/classes" ./*.java \
    ../../platform/android/SurfacePlugin.java ../../plugins/nfc/android/Nfc.java \
    ../../plugins/native-maps/android/NativeMaps.java
mapfile -d '' classes < <(find "$work/classes" -name '*.class' -print0)
"$tools/d8" --lib "$jar" --min-api 33 --output "$work" "${classes[@]}"
"$tools/aapt" package -M AndroidManifest.xml -I "$jar" -F "$work/app.apk"
(cd "$work" && "$tools/aapt" add app.apk classes.dex)
keytool -genkeypair -keystore "$work/test.jks" -storepass android -keypass android \
    -alias fixture -keyalg RSA -dname CN=Fixture -validity 1
"$tools/apksigner" sign --ks "$work/test.jks" --ks-pass pass:android --out "$1" "$work/app.apk"
