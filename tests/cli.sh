#!/usr/bin/env bash
set -euo pipefail
sdk="$(cd -- "$(dirname -- "$1")" && pwd)/$(basename -- "$1")"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT

"$sdk" --version
"$sdk" new "$work/project"
touch "$work/project/.env"
if "$sdk" new "$work/project"; then
    echo "Existing project should not be overwritten" >&2
    exit 1
fi
"$sdk" check "$work/project" | grep -F 'Count: 2'
"$sdk" build "$work/project" "$work/bundle"
[[ ! -e "$work/bundle/app/.env" ]]
"$work/bundle/surface" --check | grep -F 'Count: 2'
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
