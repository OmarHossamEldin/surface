#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
php="$root/Surface.app/Contents/MacOS/php"
case "${1:-help}" in
    run|check)
        command="$1"
        shift
        reload=1
        positional=()
        for argument in "$@"; do
            case "$argument" in
                --no-reload|--no-hmr) [[ "$command" == run ]] || exit 2; reload=0 ;;
                --*) echo "Unknown option: $argument" >&2; exit 2 ;;
                *) positional+=("$argument") ;;
            esac
        done
        [[ ${#positional[@]} -le 1 ]] || exit 2
        project="$(cd "${positional[0]:-.}" && pwd -P)"
        if [[ -z "${SURFACE_APP_ID:-}" ]]; then
            digest="$(printf '%s' "$project" | shasum -a 256)"
            export SURFACE_APP_ID="dev.surfacephp.${digest:0:32}"
        fi
        plugins="$(mktemp -d)"
        trap 'rm -rf "$plugins"' EXIT
        "$php" "$root/plugins.php" stage "$project" "macos/$(uname -m)" "$plugins" "$root/plugins"
        export SURFACE_PLUGIN_DIR="$plugins"
        if [[ "$command" == check ]]; then
            "$root/Surface.app/Contents/MacOS/surface" --check "$project"
        elif [[ "$reload" == 1 ]]; then
            "$php" "$root/watch-project.php" "$project" -- \
                "$root/Surface.app/Contents/MacOS/surface" "$project"
        else
            "$root/Surface.app/Contents/MacOS/surface" "$project"
        fi
        ;;
    build)
        [[ $# -le 3 ]] || exit 2
        exec "$php" "$root/package.php" "$root/Surface.app" "${2:-.}" "${3:-Surface.app}"
        ;;
    new)
        [[ $# == 2 && ! -e "$2" ]] || { echo "Usage: surface new <new-directory>" >&2; exit 2; }
        mkdir -p "$2"
        cp "$root/templates/app.php" "$root/templates/composer.json" "$2/"
        if [[ -d "$root/packages" ]]; then
            mkdir "$2/.surface"
            cp -R "$root/packages" "$2/.surface/"
        fi
        printf '/vendor/\n/dist/\n/.surface/\n' > "$2/.gitignore"
        ;;
    update|upgrade)
        shift
        exec "$php" "$root/update-sdk.php" --sdk "$root" "$@"
        ;;
    go)
        shift
        exec "$php" "$root/preview-server.php" "$@"
        ;;
    --version) echo "SurfacePHP $(cat "$root/sdk-version" 2>/dev/null || echo '0.1.0')" ;;
    --nsh-api|--nsh-components)
        [[ $# -eq 1 ]] || exit 2
        exec "$root/Surface.app/Contents/MacOS/surface.bin" "$1"
        ;;
    *) echo "Usage: surface {new|run|check|build} [project] [output.app]; run --no-reload disables live reload" ;;
esac
