#!/usr/bin/env bash
# CI only: refresh tracked launcher PHP, keeping native code and vendor intact.
set -euo pipefail
cache=.surface/go-cache
project=apps/surface-go
stage="$(mktemp -d)"
trap 'rm -rf -- "$stage"' EXIT
git -C "$project" ls-files -z -- '*.php' ':!**/.env.*' ':!vendor/**' ':!target/**' ':!dist/**' ':!build/**' ':!.surface/**' > "$stage/files"
test -s "$stage/files"
while IFS= read -r -d '' file; do
    [[ -f "$project/$file" && ! -L "$project/$file" && "$file" != vendor/* ]]
    php -l "$project/$file" >/dev/null
done < "$stage/files"
case "$1" in
    android)
        tools="$ANDROID_SDK_ROOT/build-tools/36.0.0"
        mkdir -p dist
        cp "$cache/surface-android.apk" dist/
        "$tools/apksigner" verify "$cache/surface-go.apk"
        cp "$cache/surface-go.apk" "$stage/go.apk"
        php scripts/repack-go.php "$stage/go.apk" "$stage/files"
        "$tools/zipalign" -f 4 "$stage/go.apk" "$stage/aligned.apk"
        keytool -genkeypair -keystore "$stage/debug.keystore" -storepass android -keypass android \
            -alias androiddebugkey -keyalg RSA -keysize 3072 -validity 10000 -dname 'CN=SurfacePHP Debug'
        "$tools/apksigner" sign --ks "$stage/debug.keystore" --ks-pass pass:android \
            --out dist/surface-go.apk "$stage/aligned.apk"
        "$tools/apksigner" verify dist/surface-go.apk
        "$tools/zipalign" -c 4 dist/surface-go.apk
        ;;
    ios)
        out="dist/apple/go/$APPLE_TARGET"
        mkdir -p "$out"
        ditto -x -k "$cache/SurfaceGo.app.zip" "$out"
        bundle="$out/SurfacePHP.app"
        codesign --verify --strict "$bundle"
        dest="$bundle/surface-app/app/project"
        find "$dest" -path "$dest/vendor" -prune -o -type f -name '*.php' -exec rm {} +
        while IFS= read -r -d '' file; do
            mkdir -p "$dest/$(dirname "$file")"
            cp "$project/$file" "$dest/$file"
        done < "$stage/files"
        codesign --force --sign - "$bundle"
        codesign --verify --strict "$bundle"
        ;;
    *) exit 1 ;;
esac
