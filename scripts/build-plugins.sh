#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cache="${SURFACE_PLUGIN_CACHE:-$root/.surface/plugins}"
cache="$(realpath -m -- "$cache")"
manifest="$root/plugins/device/Cargo.toml"
target_dir="$root/.surface/plugin-target/device"
sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
ndk="${ANDROID_NDK_HOME:-$sdk/ndk/25.2.9519653}"
llvm="$ndk/toolchains/llvm/prebuilt/linux-x86_64/bin"
library=libsurface_plugin_device.so

if [[ "${1:-}" == --help ]]; then
    echo "Usage: bash scripts/build-plugins.sh [linux|arm64-v8a|x86_64 ...]"
    echo "Defaults to Linux and both Android ABIs. Outputs to SURFACE_PLUGIN_CACHE or .surface/plugins."
    exit 0
fi
if [[ $# -eq 0 ]]; then set -- linux arm64-v8a x86_64; fi
for platform in "$@"; do
    case "$platform" in
        linux)
            cargo build --manifest-path "$manifest" --target-dir "$target_dir" --release
            destination="$cache/linux"
            source="$target_dir/release/$library"
            ;;
        arm64-v8a|x86_64)
            case "$platform" in
                arm64-v8a) target=aarch64-linux-android ;;
                x86_64) target=x86_64-linux-android ;;
            esac
            compiler="$llvm/${target}33-clang"
            [[ -x "$compiler" ]] || { echo "Missing Android NDK compiler: $compiler" >&2; exit 1; }
            key="${target//-/_}"
            env "CC_$key=$compiler" "CARGO_TARGET_${key^^}_LINKER=$compiler" \
                cargo build --manifest-path "$manifest" --target-dir "$target_dir" \
                --release --target "$target"
            destination="$cache/android/$platform"
            source="$target_dir/$target/release/$library"
            ;;
        *) echo "Unsupported plugin build platform: $platform" >&2; exit 1 ;;
    esac
    install -D -m 644 "$source" "$destination/$library"
    echo "Built $destination/$library"
done
