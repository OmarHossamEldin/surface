#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
project="${SURFACE_ANDROID_PROJECT:-}"
if [[ -n "$project" ]]; then
    [[ -f "$project/app.php" ]] || { echo "Expected project containing app.php: $project" >&2; exit 1; }
    project="$(cd -- "$project" && pwd -P)"
    : "${SURFACE_ANDROID_APP_ID:?Set SURFACE_ANDROID_APP_ID to a unique application ID}"
    : "${SURFACE_ANDROID_LABEL:?Set SURFACE_ANDROID_LABEL to the application label}"
fi
output="${SURFACE_ANDROID_OUTPUT:-$root/dist/surface-android.apk}"
output="$(realpath -m -- "$output")"
if [[ -n "${SURFACE_PLUGIN_CACHE:-}" ]]; then
    export SURFACE_PLUGIN_CACHE="$(realpath -m -- "$SURFACE_PLUGIN_CACHE")"
fi
if [[ -n "$project" && "$output" == "$project/"* ]]; then
    echo "APK output must be outside the project directory" >&2
    exit 1
fi
cd "$root"
sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
ndk="${ANDROID_NDK_HOME:-$sdk/ndk/25.2.9519653}"
tools="$sdk/build-tools/36.0.0"
jar="$sdk/platforms/android-36/android.jar"
llvm="$ndk/toolchains/llvm/prebuilt/linux-x86_64/bin"
work="$root/.surface/android/apk"
makepad="${MAKEPAD_SOURCE:-$root/.surface/android/makepad-1.0.0}"
commit=6a6466341c228c0f308a5992bd25ae9bbfed5a3c

if [[ ! -d "$makepad" ]]; then
    git clone --depth 1 --branch 1.0.0 https://github.com/makepad/makepad.git "$makepad"
fi
[[ "$(git -C "$makepad" rev-parse HEAD)" == "$commit" ]] || {
    echo "MAKEPAD_SOURCE must be Makepad 1.0.0 ($commit)" >&2
    exit 1
}
for tool in "$tools/aapt" "$tools/d8" "$tools/zipalign" "$tools/apksigner" "$llvm/llvm-strip"; do
    [[ -x "$tool" ]] || { echo "Missing tool: $tool" >&2; exit 1; }
done
[[ -f "$jar" ]] || { echo "Missing Android 36 platform: $jar" >&2; exit 1; }

# A fresh staging directory avoids stale native libraries/assets when changing ABI.
mkdir -p "$work"
stage="$(mktemp -d "$work/stage.XXXXXX")"
trap 'rm -rf -- "$stage"' EXIT
mkdir -p "$stage"/{assets/surface-app/app,classes,generated,dex,lib}
upstream="$makepad/tools/cargo_makepad/src/android"
manifest="$stage/AndroidManifest.xml"
python3 "$root/platform/android/prepare-app.py" "$root" "$stage" "$project"

cp "$root/LICENSE" "$stage/assets/SurfacePHP-LICENSE"
cp "$makepad/LICENSE" "$stage/assets/Makepad-LICENSE"
for license in "$root"/.surface/android/php-8.5.12/*/source.*/LICENSE; do
    if [[ -f "$license" ]]; then
        cp "$license" "$stage/assets/PHP-LICENSE"
        break
    fi
done

# Match Makepad's resource URI format, using the exact locked Cargo dependencies.
cargo metadata --locked --format-version 1 --filter-platform aarch64-linux-android |
    python3 -c '
import json, pathlib, shutil, sys
target = pathlib.Path(sys.argv[1])
for entry in json.load(sys.stdin)["packages"]:
    source = pathlib.Path(entry["manifest_path"]).parent / "resources"
    if source.is_dir():
        shutil.copytree(source, target / entry["name"].replace("-", "_") / "resources")
' "$stage/assets/makepad"

platform_source="$(cargo metadata --locked --format-version 1 --filter-platform aarch64-linux-android |
    python3 -c 'import json,pathlib,sys; print(next(pathlib.Path(p["manifest_path"]).parent for p in json.load(sys.stdin)["packages"] if p["name"] == "makepad-platform"))')"

abis=("$@")
if [[ ${#abis[@]} -eq 0 ]]; then abis=(arm64-v8a x86_64); fi
for abi in "${abis[@]}"; do
    case "$abi" in
        arm64-v8a) target=aarch64-linux-android ;;
        x86_64) target=x86_64-linux-android ;;
        *) echo "Unsupported ABI: $abi" >&2; exit 1 ;;
    esac
    mkdir -p "$stage/lib/$abi"
    python3 "$root/scripts/stage-plugins.py" "$project" "android/$abi" "$stage/lib/$abi" \
        "${SURFACE_PLUGIN_SDK_CACHE:-$root/.surface/plugins}"
    prefix="$root/.surface/android/php-8.5.12/$abi/install"
    [[ -x "$prefix/bin/php-config" && -f "$prefix/lib/libphp.so" ]] || {
        echo "Build PHP first: bash platform/android/build-php.sh $abi" >&2
        exit 1
    }
    ANDROID_NDK_HOME="$ndk" python3 "$root/platform/android/verify-php-symbols.py" "$abi" "$prefix/lib/libphp.so"
    compiler="$llvm/${target}33-clang"
    key="${target//-/_}"
    # Patch a private Makepad copy for Android; leave the registry and desktop
    # lockfile untouched. Both ABIs need the Android EGL lifecycle fixes.
    patches=(
        "$root/platform/android/makepad-android-lifecycle.patch"
        "$root/platform/android/makepad-android-glsl.patch"
    )
    if [[ "$abi" == x86_64 ]]; then
        # OpenXR c_char and Linux gettid syscall assumptions are ARM-specific.
        patches+=("$root/platform/android/makepad-x86_64.patch")
    fi
    patch_hash="$(cat "${patches[@]}" | sha256sum | cut -c1-16)"
    patched="$work/makepad-platform-$patch_hash"
    if [[ ! -d "$patched" ]]; then
        cp -a "$platform_source" "$stage/makepad-platform"
        for patch_file in "${patches[@]}"; do
            patch -d "$stage/makepad-platform" -p1 < "$patch_file"
        done
        mv "$stage/makepad-platform" "$patched"
    fi
    mobile="$work/$abi-project"
    mkdir -p "$mobile"
    cp "$root/Cargo.toml" "$root/Cargo.lock" "$mobile/"
    ln -sfn "$root/runtime" "$mobile/runtime"
    manifest_args=(--manifest-path "$mobile/Cargo.toml" --config "patch.crates-io.makepad-platform.path='$patched'")
    cargo update --offline "${manifest_args[@]}" -p makepad-platform
    env PHP_CONFIG="$prefix/bin/php-config" PHP_LIB_DIR="$prefix/lib" \
        "CC_$key=$compiler" "CARGO_TARGET_${key^^}_LINKER=$compiler" \
        MAKEPAD=use_gles_3 \
        CARGO_TARGET_DIR="${CARGO_TARGET_DIR:-$root/target}" \
        cargo rustc --locked "${manifest_args[@]}" --lib --release --target "$target" --crate-type cdylib
    mkdir -p "$stage/lib/$abi"
    install -m 644 "${CARGO_TARGET_DIR:-$root/target}/$target/release/libsurface.so" "$stage/lib/$abi/libmakepad.so"
    install -m 644 "$prefix/lib/libphp.so" "$stage/lib/$abi/libphp.so"
    "$llvm/llvm-strip" --strip-unneeded "$stage/lib/$abi/"*.so
done

"$tools/aapt" package -f -m -I "$jar" -S "$upstream/res" -M "$manifest" \
    -J "$stage/generated" --custom-package dev.makepad.android
javac --release 8 -classpath "$jar" -d "$stage/classes" \
    "$stage/generated/dev/makepad/android/R.java" \
    "$upstream"/java/dev/makepad/android/*.java "$root/platform/android/SurfaceActivity.java"
mapfile -d '' classes < <(find "$stage/classes" -type f -name '*.class' -print0)
"$tools/d8" --lib "$jar" --min-api 33 --output "$stage/dex" "${classes[@]}"
"$tools/aapt" package -f -I "$jar" -S "$upstream/res" -M "$manifest" \
    --ignore-assets "__surface_unused_aapt_ignore_pattern__" -A "$stage/assets" -F "$stage/unaligned.apk"
python3 - "$stage" <<'PY'
import pathlib, sys, zipfile
stage = pathlib.Path(sys.argv[1])
with zipfile.ZipFile(stage / "unaligned.apk", "a", compression=zipfile.ZIP_DEFLATED) as apk:
    for path in (stage / "lib").rglob("*.so"):
        apk.write(path, path.relative_to(stage))
    for path in (stage / "dex").glob("*.dex"):
        apk.write(path, path.name)
PY

# Local development signing only; never use this key for production distribution.
keystore="$work/debug.keystore"
if [[ ! -f "$keystore" ]]; then
    keytool -genkeypair -keystore "$keystore" -storepass android -keypass android \
        -alias androiddebugkey -keyalg RSA -keysize 2048 -validity 10000 \
        -dname "CN=SurfacePHP Debug,O=SurfacePHP,C=US"
fi
mkdir -p "$(dirname -- "$output")"
"$tools/zipalign" -f 4 "$stage/unaligned.apk" "$stage/aligned.apk"
"$tools/apksigner" sign --ks "$keystore" --ks-pass pass:android \
    --key-pass pass:android --ks-key-alias androiddebugkey \
    --out "$output" "$stage/aligned.apk"
"$tools/apksigner" verify --verbose "$output"
"$tools/zipalign" -c 4 "$output"
ANDROID_NDK_HOME="$ndk" python3 "$root/platform/android/verify-apk.py" "$output" "$stage"
echo "APK: $output"
