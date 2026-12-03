#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
case "${1:-help}" in
    run|check)
        [[ $# -le 2 ]] || exit 2
        if [[ "$1" == check ]]; then
            exec "$root/Surface.app/Contents/MacOS/surface" --check "${2:-.}"
        fi
        exec "$root/Surface.app/Contents/MacOS/surface" "${2:-.}"
        ;;
    build)
        [[ $# -le 3 ]] || exit 2
        exec python3 "$root/package.py" "$root/Surface.app" "${2:-.}" "${3:-Surface.app}"
        ;;
    new)
        [[ $# == 2 && ! -e "$2" ]] || { echo "Usage: surface new <new-directory>" >&2; exit 2; }
        mkdir -p "$2"
        cp "$root/templates/app.php" "$root/templates/composer.json" "$2/"
        ;;
    --version) echo "SurfacePHP 0.1.0" ;;
    *) echo "Usage: surface {new|run|check|build} [project] [output.app]" ;;
esac
