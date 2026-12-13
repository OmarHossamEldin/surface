#!/usr/bin/env bash
set -euo pipefail
here=$(cd -- "$(dirname -- "$0")" && pwd)
root=$(cd -- "$here/../.." && pwd)
fixtures="$root/.surface/web-framework-fixtures"
php=${PHP_BIN:-$root/.surface/runtime/bin/php}
composer=${COMPOSER_BIN:-$(command -v composer)}
mkdir -p "$fixtures"
for framework in laravel symfony; do
    destination="$fixtures/$framework"
    mkdir -p "$destination"
    cp -R "$here/$framework/." "$destination/"
    if [[ $framework == laravel ]]; then
        mkdir -p "$destination"/{bootstrap/cache,storage/framework/{views,sessions,cache},storage/logs}
        rm -f "$destination"/bootstrap/cache/{packages,services}.php
        if [[ -f "$destination/composer.lock" ]] && ! grep -q '"name": "livewire/livewire"' "$destination/composer.lock"; then
            "$php" "$composer" --working-dir="$destination" update livewire/livewire --no-interaction --prefer-dist --no-progress
        fi
    fi
    "$php" "$composer" --working-dir="$destination" install --no-interaction --prefer-dist --no-progress
done
