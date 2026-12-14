#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
work="$root/.surface/android"
if [[ "${1:-}" == providers || "${1:-}" == checks ]]; then
    export SURFACE_ANDROID_EPHEMERAL=1
    mkdir -p "$work"
    bash "$root/tests/android-provider/build.sh" "$work/fixture.apk"
fi
sdk="${SURFACE_ANDROID_EMULATOR_SDK:-$work/emulator-sdk}"
port=5038
serial=emulator-5560
export ANDROID_HOME="$sdk" ANDROID_SDK_ROOT="$sdk"
export ANDROID_AVD_HOME="$work/avd" ANDROID_USER_HOME="$work/user-home"
export ANDROID_ADB_SERVER_PORT="$port" ADB_SERVER_PORT="$port"

[[ -x "$sdk/emulator/emulator" && -f "$ANDROID_AVD_HOME/SurfacePHP_MVP.ini" ]] || {
    echo "Run bash tests/setup-android-emulator.sh first." >&2
    exit 1
}
adb -P "$port" start-server
if adb -P "$port" devices | grep -q "^$serial[[:space:]]"; then
    echo "Private emulator already exists; run tests/android-gui.py against it directly." >&2
    exit 1
fi

partition=()
radio=()
camera=()
if [[ "${1:-}" == go || -n "${SURFACE_GO_TEST_APK:-}" ]]; then
    # Keep the scanner fixture independent of the runner's virtual scene and GPU.
    camera=(-camera-back emulated)
fi
if [[ "${1:-counter}" == ble ]]; then
    export NETSIM_HCI_PORT=17307
    radio=(-netsim-args --no-test-beacons)
fi
if [[ -n "${SURFACE_ANDROID_PARTITION_MB:-}" ]]; then
    partition=(-partition-size "$SURFACE_ANDROID_PARTITION_MB")
fi
data=""
if [[ "${SURFACE_ANDROID_EPHEMERAL:-0}" == 1 ]]; then
    data="$(mktemp -d "$work/emulator-data.XXXXXXXX")"
    partition+=(-data "$data/userdata-qemu.img" -cache "$data/cache.img")
fi
"$sdk/emulator/emulator" -avd SurfacePHP_MVP -port 5560 -no-window \
    -no-audio -no-boot-anim -gpu swiftshader_indirect -accel on -no-snapshot \
    "${partition[@]}" -no-metrics "${radio[@]}" "${camera[@]}" \
    > "$work/emulator.log" 2>&1 &
pid=$!
cleanup() {
    if kill -0 "$pid" 2>/dev/null; then
        adb -P "$port" -s "$serial" emu kill >/dev/null 2>&1 || kill "$pid" 2>/dev/null || true
        wait "$pid" || true
    fi
    if [[ -n "${data:-}" && "$data" == "$work"/emulator-data.???????? ]]; then
        rm -rf -- "$data"
    fi
}
trap cleanup EXIT
if ! timeout "${SURFACE_ANDROID_BOOT_TIMEOUT:-300}s" bash -c '
    until [[ "$(adb -P 5038 -s emulator-5560 shell getprop sys.boot_completed | tr -d "\r")" == 1 ]]; do
        kill -0 "$1" 2>/dev/null || exit 1
        sleep 2
    done
' bash "$pid"; then
    tail -80 "$work/emulator.log" >&2
    exit 1
fi
adb -P "$port" -s "$serial" shell wm dismiss-keyguard
if [[ -n "$data" && -n "${SURFACE_GO_TEST_APK:-}" ]]; then
    # Avoid overlapping Android window transitions with camera surface creation on SwiftShader.
    for scale in window_animation_scale transition_animation_scale animator_duration_scale; do
        adb -P "$port" -s "$serial" shell settings put global "$scale" 0
    done
fi
case "${1:-counter}" in
    accessibility)
        python3 "$root/tests/android-accessibility.py" "$serial" "$port" "${2:?Pass the Window APK}"
        ;;
    web-app)
        python3 "$root/tests/android-web.py" "$serial" "$port" "${2:?Pass the Web Mode APK}" "$work" "${3:-symfony}"
        ;;
    web-probe)
        device=(adb -P "$port" -s "$serial")
        "${device[@]}" install -r "${2:?Pass the web probe APK}"
        "${device[@]}" logcat -c
        "${device[@]}" shell am start -W -n dev.surfacephp.webprobe/.ProbeActivity
        timeout 30 "${device[@]}" logcat -m 1 -e 'PROBE (PASS|FAIL)' -s SurfaceWebProbe > "$work/web-probe.log"
        grep 'PROBE PASS' "$work/web-probe.log"
        for attempt in {1..20}; do
            "${device[@]}" exec-out screencap -p > "$work/web-probe.png"
            if tesseract "$work/web-probe.png" stdout --psm 11 2>/dev/null | grep -i '8.5.12'; then
                exit 0
            fi
            sleep 0.5
        done
        exit 1
        ;;
    checks)
        python3 "$root/tests/android-checks.py" "${2:?Pass the checks APK}" "$work/fixture.apk"
        ;;
    providers)
        python3 "$root/tests/android-providers.py" "${2:?Pass the intents APK}" "$work/fixture.apk"
        ;;
    intents)
        [[ -n "$data" ]] || { echo "Use SURFACE_ANDROID_EPHEMERAL=1 for the contacts fixture" >&2; exit 1; }
        python3 "$root/tests/android-intents.py" "$serial" "$port" "${2:?Pass the intents probe APK}"
        ;;
    ble)
        uv run --no-project --with bumble==0.0.236 "$root/tests/android-ble.py" \
            "$serial" "$port" "${2:?Pass the Android radio probe APK}"
        ;;
    adaptive|window)
        python3 "$root/tests/android-adaptive.py" "$port" "$serial" "${2:?Pass the example APK}" "$1"
        ;;
    counter)
        python "$root/tests/android-gui.py" --serial "$serial" --port "$port" --lifecycle \
            --apk "${2:-$root/dist/surface-android.apk}" --package "${3:-dev.surfacephp.app}"
        if [[ -n "${SURFACE_GO_TEST_APK:-}" ]]; then
            adb -P "$port" -s "$serial" shell am force-stop "${3:-dev.surfacephp.app}"
            python "$root/tests/android-go.py" --serial "$serial" --port "$port" \
                --apk "$SURFACE_GO_TEST_APK" --artifacts "$work/go-api-test"
        fi
        ;;
    todo)
        [[ $# -ge 2 ]] || { echo "Usage: $0 todo <apk> [package]" >&2; exit 2; }
        python "$root/tests/android-todo.py" --serial "$serial" --port "$port" \
            --apk "$2" --package "${3:-dev.surfacephp.app}" --reset-data
        ;;
    device)
        [[ $# -ge 2 ]] || { echo "Usage: $0 device <apk> [package]" >&2; exit 2; }
        python "$root/tests/android-device.py" --serial "$serial" --port "$port" \
            --apk "$2" --package "${3:-dev.surfacephp.device}"
        ;;
    native)
        [[ $# -ge 2 ]] || { echo "Usage: $0 native <apk> [package]" >&2; exit 2; }
        python "$root/tests/android-native.py" --serial "$serial" --port "$port" \
            --apk "$2" --package "${3:-dev.surfacephp.nativeapi}" \
            --artifacts "$work/native-api-test"
        ;;
    go)
        [[ $# -ge 2 ]] || { echo "Usage: $0 go <apk>" >&2; exit 2; }
        python "$root/tests/android-go.py" --serial "$serial" --port "$port" \
            --apk "$2" --artifacts "$work/go-api-test"
        ;;
    prebuilt)
        python "$root/tests/android-gui.py" --serial "$serial" --port "$port" --lifecycle \
            --apk "$root/dist/surface-prebuilt-plain.apk" --package dev.surfacephp.prebuiltplain \
            --artifacts "$work/prebuilt-plain-test"
        python "$root/tests/android-device.py" --serial "$serial" --port "$port" \
            --apk "$root/dist/surface-prebuilt-device.apk" --package dev.surfacephp.prebuiltdevice
        ;;
    *)
        echo "Unknown Android GUI test: $1" >&2
        exit 2
        ;;
esac
