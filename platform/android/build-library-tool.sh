#!/usr/bin/env bash
set -euo pipefail
dir="$(cd "$(dirname "$0")" && pwd)"
export NSH_SOURCE="$(cd "$1" && pwd)"
[[ "$(git -C "$NSH_SOURCE" rev-parse HEAD)" == b799cb02bf7b01ffec81b2d2df6b42fee56f9b74 ]] || {
    echo 'Unexpected NSH revision for Android library tool' >&2
    exit 1
}
target="$dir/libraries/target"
cargo build --locked --release --manifest-path "$dir/libraries/Cargo.toml" --target-dir "$target" >&2
echo "$target/release/surface-android-libraries"
