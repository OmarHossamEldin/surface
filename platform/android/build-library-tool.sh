#!/usr/bin/env bash
set -euo pipefail
dir="$(cd "$(dirname "$0")" && pwd)"
export NSH_SOURCE="$(cd "$1" && pwd)"
[[ "$(git -C "$NSH_SOURCE" rev-parse HEAD)" == 138a434c038b0d7604eb8eaf82719aeb882629b2 ]] || {
    echo 'Unexpected NSH revision for Android library tool' >&2
    exit 1
}
target="$dir/libraries/target"
cargo build --locked --release --manifest-path "$dir/libraries/Cargo.toml" --target-dir "$target" >&2
echo "$target/release/surface-android-libraries"
