#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
export LD_LIBRARY_PATH="$root/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
export SURFACE_AUTOLOAD="$root/sdk/autoload.php"
export SURFACE_PLUGIN_DIR="$root/lib/plugins"
if [[ -f "$root/app-id" ]]; then
    IFS= read -r SURFACE_APP_ID < "$root/app-id"
    export SURFACE_APP_ID
fi
cd -- "$root/app"
unset SURFACE_LAUNCH_SHORTCUT
if [[ $# == 1 && "$1" =~ ^--surface-shortcut=([A-Za-z0-9_-]{1,64})$ &&
      -f "$SURFACE_PLUGIN_DIR/libsurface_plugin_shortcuts.so" ]]; then
    export SURFACE_LAUNCH_SHORTCUT="${BASH_REMATCH[1]}"
    shift
fi
if [[ $# -gt 1 && "$1" == --surface-share && -f "$SURFACE_PLUGIN_DIR/libsurface_plugin_share_target.so" ]]; then
    exec "$root/surface.bin" "$root/app/app.php" "$@"
fi
if [[ -f "$root/app/surface.web.json" ]]; then
    export SURFACE_PHP_BIN="$root/php.bin"
    export SURFACE_WEB_ROUTER="$root/sdk/web-router.php"
    case "${1:-}" in
        --check) exec "$root/surface-web.bin" --check "$root/app" ;;
        '') exec "$root/surface-web.bin" "$root/app" ;;
        *) echo "Usage: surface [--check]" >&2; exit 2 ;;
    esac
fi
if [[ $# == 1 && -n "${SURFACE_APP_ID:-}" && "$1" == "$SURFACE_APP_ID://open"* &&
      -f "$SURFACE_PLUGIN_DIR/libsurface_plugin_deep_links.so" ]]; then
    if [[ -f "$root/disable-gpu" ]]; then export SURFACE_DISABLE_GPU=1; fi
    exec "$root/surface.bin" "$root/app/app.php" "$1"
fi
case "${1:-}" in
    --check)
        exec "$root/surface.bin" --check "$root/app/app.php"
        ;;
    '')
        if [[ -f "$root/disable-gpu" ]]; then export SURFACE_DISABLE_GPU=1; fi
        exec "$root/surface.bin" "$root/app/app.php"
        ;;
    *)
        echo "Usage: surface [--check]" >&2
        exit 2
        ;;
esac
