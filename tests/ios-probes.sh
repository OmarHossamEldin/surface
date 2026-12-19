#!/bin/bash
set -euo pipefail
dir=$(mktemp -d)
app="$dir/Probe.app"
mkdir "$app"
id=dev.surfacephp.probes
sim=$(xcrun simctl list devices available -j | python3 -c 'import json,sys;print(next(d["udid"] for group in json.load(sys.stdin)["devices"].values() for d in group if d["name"].startswith("iPhone")))')
xcrun simctl boot "$sim"
trap 'xcrun simctl shutdown "$sim" || true' EXIT
src=()
for name in background-tasks camera force-update location screenshots shortcuts biometrics; do
    rev=$(awk -v n="$name" '$1==n{print $2}' tests/desktop-plugins.lock)
    curl -fsSL --retry 3 "https://raw.githubusercontent.com/SurfacePHP/$name/$rev/native/apple-mobile/Plugin.m" -o "$dir/$name.m"
    src+=("$dir/$name.m")
done
python3 - "$app" "$id" <<'PY'
import plistlib,sys
with open(sys.argv[1]+"/Info.plist","wb") as f:
    plistlib.dump(dict(CFBundleIdentifier=sys.argv[2],CFBundleName="Probe",CFBundleVersion="17",
        CFBundleShortVersionString="1.0",CFBundlePackageType="APPL",CFBundleExecutable="Probe",
        MinimumOSVersion="17.0",UIDeviceFamily=[1],UILaunchScreen={},
        NSCameraUsageDescription="Test camera availability",NSFaceIDUsageDescription="Test biometrics",
        NSLocationWhenInUseUsageDescription="Check a simulated location"),f)
PY
xcrun --sdk iphonesimulator clang -target "$(uname -m)-apple-ios17.0-simulator" \
    -isysroot "$(xcrun --sdk iphonesimulator --show-sdk-path)" -fobjc-arc -fblocks \
    -Iplatform/apple/plugins platform/apple/plugins/SurfaceApplePlugin.m tests/ios-probes.m "${src[@]}" \
    -framework UIKit -framework CoreGraphics -framework Foundation -framework BackgroundTasks -framework UserNotifications \
    -framework AVFoundation -framework CoreLocation -framework LocalAuthentication -o "$app/Probe"
codesign --force --sign - "$app"
xcrun simctl bootstatus "$sim" -b
xcrun simctl install "$sim" "$app"
xcrun simctl privacy "$sim" grant location "$id"
xcrun simctl location "$sim" set 52.5200,13.4050
xcrun simctl launch "$sim" "$id"
result="$(xcrun simctl get_app_container "$sim" "$id" data)/Documents/result"
for i in {1..100}; do
    if [[ -f "$result" ]]; then
        cat "$result"
        grep -qx PASS "$result"
        exit
    fi
    sleep 1
done
xcrun simctl spawn "$sim" log show --last 2m --predicate 'process == "Probe"' | tail -30
exit 1
