#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"
overlay="$(python3 scripts/prepare-nsh-linux.py)"
exec cargo --config "paths=$overlay" "$@"
