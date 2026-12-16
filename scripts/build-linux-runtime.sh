#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
version=8.5.12
work="$root/.surface/php-$version"
prefix="$root/.surface/runtime"
archive="$work/php.tar.xz"
source="$work/source"

mkdir -p "$source"
if [[ ! -f "$archive" ]]; then
    curl --proto '=https' --fail --location --silent --show-error \
        "https://www.php.net/distributions/php-$version.tar.xz" \
        --output "$archive"
fi
printf '%s  %s\n' \
    '08bc2eba2a588654ade1357174aa646b761556c862dda0678345ee29ed481209' \
    "$archive" | sha256sum --check

tar -xf "$archive" -C "$source" --strip-components=1
(
    cd "$source"
    ./configure --prefix="$prefix" --enable-embed=shared --disable-all \
        --disable-cgi --disable-phpdbg --enable-cli --enable-filter \
        --enable-tokenizer --enable-ctype --enable-phar --enable-pcntl --enable-posix --with-zlib --without-pear \
        --enable-pdo --with-pdo-sqlite --with-sqlite3 \
        --with-openssl --with-curl --with-sodium --with-iconv --with-zip \
        --enable-mbstring --enable-intl --enable-bcmath --enable-fileinfo \
        --with-libxml --enable-dom --enable-simplexml --enable-xml \
        --enable-xmlreader --enable-xmlwriter --enable-session \
        --disable-opcache-jit
    make -j"${JOBS:-8}"
    make install
)
echo "Embedded PHP installed at $prefix"
