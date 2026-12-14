#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
stage="$(mktemp -d "$PWD/.surface/web-fixture.XXXXXXXX")"
trap 'rm -rf "$stage"' EXIT
framework="${1:-symfony}"
project="$stage/$framework"
case "$framework" in
    symfony)
        mkdir -p "$project"/var/{cache,log,sessions}
        template=templates/welcome.html.twig
        ;;
    laravel)
        export SURFACE_ANDROID_WEB_ALLOW_EVAL=1
        mkdir -p "$project"/{bootstrap/cache,storage/framework/{views,sessions,cache},storage/logs}
        template=resources/views/welcome.blade.php
        ;;
    *) exit 2 ;;
esac
cp -R "tests/web-frameworks/$framework/." "$project/"
cp -R ".surface/web-framework-fixtures/$framework/vendor" "$project/"
if [[ $framework == symfony ]]; then
    cp .surface/web-framework-fixtures/symfony/public/{stimulus,live}.js "$project/public/"
fi
cp tests/web-frameworks/upload.js "$project/public/"
cp tests/web-frameworks/report.php "$project/"
sed -i 's|</body>|<script src="/upload.js"></script></body>|' "$project/$template"
SURFACE_ANDROID_APP_ID="dev.surfacephp.$framework" SURFACE_ANDROID_LABEL="$framework" \
    bash platform/android/web/build-apk.sh "$project" "$stage/web.apk" x86_64
SURFACE_ANDROID_EPHEMERAL=1 bash tests/run-android-emulator.sh web-app "$stage/web.apk" "$framework"
