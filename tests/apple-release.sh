#!/usr/bin/env bash
set -euo pipefail
sdk="$(cd "${1:?Expected macOS SDK directory}" && pwd -P)"
mode="${2:?Specify smoke, macos or ios}"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
export SURFACE_APP_VERSION=1.2.3 SURFACE_APP_BUILD=42
app="$work/Test App.app"
check_version() {
    [[ "$(plutil -extract CFBundleVersion raw -o - "$1")" == 42 ]]
    [[ "$(plutil -extract CFBundleShortVersionString raw -o - "$1")" == 1.2.3 ]]
}
case "$mode" in
    smoke)
        export SURFACE_MACOS_APP_ID=dev.surfacephp.signingtest SURFACE_APPLE_APP_ID=dev.surfacephp.signingtest
        unset SURFACE_MACOS_SIGN_IDENTITY APPLE_SIGN_IDENTITY
        if "$sdk/surface" build templates "$app" --platform macos --release >"$work/log" 2>&1; then exit 1; fi
        grep -F SURFACE_MACOS_SIGN_IDENTITY "$work/log"
        [[ ! -e "$app" ]]
        if "$sdk/surface" build templates --platform ios --release >"$work/log" 2>&1; then exit 1; fi
        grep -F APPLE_SIGN_IDENTITY "$work/log"
        "$sdk/surface" build templates "$app" --platform macos
        codesign --verify --deep --strict "$app"
        ;;
    macos)
        "$sdk/surface" build templates "$app" --platform macos --release
        check_version "$app/Contents/Info.plist"
        codesign --verify --deep --strict "$app"
        codesign -dv --verbose=4 "$app" 2>&1 | grep -F "Authority=$SURFACE_MACOS_SIGN_IDENTITY"
        ;;
    ios)
        export APPLE_APP_OUTPUT="$work/output"
        "$sdk/surface" build templates --platform ios --release
        ditto -x -k "$APPLE_APP_OUTPUT/SurfacePHP.ipa" "$work/unpacked"
        device="$work/unpacked/Payload/SurfacePHP.app"
        check_version "$device/Info.plist"
        cmp "$APPLE_PROVISIONING_PROFILE" "$device/embedded.mobileprovision"
        bash platform/apple/verify-device.sh "$device"
        ;;
    *) exit 2 ;;
esac
