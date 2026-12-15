#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
sdk="$(realpath "${1:-$root/dist/surface-sdk-release/surface}")"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT

cp -a "$root/tests/fixtures/web" "$work/project"
printf 'TEST_SECRET=not-for-distribution\n' > "$work/project/.env"
"$sdk" wrap "$work/project" --prepare
php -r '
$config = json_decode(file_get_contents($argv[1]), flags: JSON_THROW_ON_ERROR);
if ($config->mode !== "web" || $config->public !== "public" || $config->entry !== "index.php") exit(1);
echo "Web front controller detected\n";' "$work/project/surface.web.json"
"$sdk" check "$work/project"
"$sdk" build "$work/project" "$work/bundle"
[[ -x "$work/bundle/surface-web.bin" && -x "$work/bundle/php.bin" ]]
[[ ! -e "$work/bundle/app/.env" ]]
"$work/bundle/surface" --check
mkdir "$work/empty"
(cd "$work/empty" && "$sdk" init . --mode native)
[[ -f "$work/empty/app.php" && -f "$work/empty/composer.json" ]]
cp -a "$root/tests/fixtures/web" "$work/existing"
"$sdk" init "$work/existing" --mode web --source "$work/existing"
[[ -f "$work/existing/surface.web.json" && -f "$work/existing/public/index.php" ]]
"$sdk" check "$work/existing"
mkdir "$work/minimal-path"
ln -s "$(command -v bash)" "$work/minimal-path/bash"
ln -s "$(command -v dirname)" "$work/minimal-path/dirname"
PATH="$work/minimal-path" "$work/bundle/surface" --check
"$sdk" init "$work/hybrid" --hybrid
"$sdk" build "$work/hybrid" "$work/mixed"
"$work/mixed/surface" --check > "$work/snapshots"
grep -Fq '"component":"WebView"' "$work/snapshots"
if grep -q '__surface_launch/' "$work/snapshots"; then exit 1; fi
echo "Web Mode CLI and standalone packaging tests passed"
