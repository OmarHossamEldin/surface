#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"
overlay="$(php scripts/prepare-nsh.php --linux --features "${SURFACE_RUNTIME_FEATURES-full}")"
exec cargo --config "paths=$overlay" "$@"
