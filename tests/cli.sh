#!/usr/bin/env bash
set -euo pipefail
sdk="$(cd -- "$(dirname -- "$1")" && pwd)/$(basename -- "$1")"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT

"$sdk" --version
"$sdk" --nsh-api | python3 -c 'import json,sys; assert json.load(sys.stdin)["protocol"] == {"snapshot":1,"pluginAbi":1,"preview":1,"web":1}'
"$sdk" --nsh-api | python3 -c 'import json, sys; names = {c["name"] for c in json.load(sys.stdin)["components"]}; assert {"NavStack", "NavPage", "Dialog", "List"} <= names; assert not names & {"Stack", "Screen", "Modal", "VirtualList"}'
"$sdk" init --native "$work/explicit-native"
[[ -f "$work/explicit-native/app.php" ]]
mkdir "$work/explicit-web"
printf '<?php echo "Hello web";\n' > "$work/explicit-web/index.php"
"$sdk" init --web "$work/explicit-web" </dev/null
[[ -f "$work/explicit-web/surface.web.json" ]]
"$sdk" new "$work/project"
touch "$work/project/.env"
if "$sdk" new "$work/project"; then
    echo "Existing project should not be overwritten" >&2
    exit 1
fi
"$sdk" check "$work/project" | grep -F 'Count: 2'
"$sdk" build "$work/project" "$work/bundle"
grep -Eq '^dev\.surfacephp\.[a-z][a-z0-9]*$' "$work/bundle/app-id"
if [[ "${SURFACE_TEST_CORE:-0}" == 1 ]]; then
    LD_LIBRARY_PATH="$work/bundle/lib" python3 "$(dirname "$0")/native-features.py" "$work/bundle/surface.bin"
    [[ -z "$(find "$work/bundle/lib" -name 'libsurface_plugin_*.so' -print -quit)" ]]
fi
[[ ! -e "$work/bundle/app/.env" ]]
"$work/bundle/surface" --check | grep -F 'Count: 2'
if [[ -x "$(dirname "$sdk")/surface-native.bin" ]]; then
    "$sdk" build "$work/project" "$work/lean" --without-webview
    "$work/lean/surface" --check | grep -F 'Count: 2'
    [[ -f "$work/lean/without-webview" && ! -e "$work/bundle/without-webview" ]]
    deps="$(readelf -d "$work/lean/surface.bin")"
    [[ "$deps" != *libwebkitgtk* && "$deps" != *libjavascriptcoregtk* ]]
    [[ "$(readelf -d "$work/bundle/surface.bin")" == *libwebkitgtk* ]]
    "$sdk" build "$work/project" "$work/cpu" --disable-gpu
    [[ -f "$work/cpu/disable-gpu" && ! -e "$work/cpu/without-webview" ]]
    [[ ! -e "$work/bundle/disable-gpu" && ! -e "$work/lean/disable-gpu" ]]
    cmp "$work/bundle/surface.bin" "$work/cpu/surface.bin"
    if "$sdk" build "$work/explicit-web" "$work/unsupported" --without-webview; then
        echo "Web builds must not accept --without-webview" >&2
        exit 1
    fi
fi
# The application launcher only needs shell utilities, not language toolchains.
mkdir "$work/minimal-path"
ln -s "$(command -v bash)" "$work/minimal-path/bash"
ln -s "$(command -v dirname)" "$work/minimal-path/dirname"
PATH="$work/minimal-path" "$work/bundle/surface" --check | grep -F 'Count: 2'
if "$sdk" build "$work/project" "$work/bundle"; then
    echo "Existing bundle should not be overwritten" >&2
    exit 1
fi
echo "CLI smoke tests passed"
