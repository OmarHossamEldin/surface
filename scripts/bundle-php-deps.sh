#!/usr/bin/env bash
set -euo pipefail

library="$(realpath "$1")"
output="$(realpath "$2")"
manifest="$output/${3:-php-dependencies.txt}"
ldd "$library" > "$manifest"
if grep -q 'not found' "$manifest"; then
    cat "$manifest" >&2
    exit 1
fi

# Include the transitive PHP extension libraries. Keep the Linux C runtime,
# compiler runtimes and system loader supplied by the target distribution.
while read -r name path; do
    name="${name##*/}"
    case "$name" in
        libc.so.*|libm.so.*|libmvec.so.*|libpthread.so.*|libdl.so.*|librt.so.*|libresolv.so.*|libgcc_s.so.*|libstdc++.so.*|ld-linux*) continue ;;
    esac
    [[ -f "$path" ]] || continue
    install -m 644 "$path" "$output/$name"
done < <(awk '$2 == "=>" && $3 ~ /^\// {print $1, $3}' "$manifest")
