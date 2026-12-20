#!/usr/bin/env bash
set -euo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
[[ "$(uname -s)" == Darwin ]] || { echo "Run on a macOS host with Xcode tools." >&2; exit 1; }
arch="$(uname -m)"
version=8.5.12
work="$root/.surface/macos/php-$version/$arch"
prefix="$work/install"
archive="${PHP_SOURCE_ARCHIVE:-$work/php.tar.xz}"
[[ "$prefix" != *[[:space:]]* ]] || { echo "PHP build path must not contain whitespace." >&2; exit 1; }
mkdir -p "$work"
if [[ ! -f "$archive" ]]; then
    curl --proto '=https' --fail --location --silent --show-error \
        "https://www.php.net/distributions/php-$version.tar.xz" -o "$archive"
fi
printf '%s  %s\n' \
    '08bc2eba2a588654ade1357174aa646b761556c862dda0678345ee29ed481209' \
    "$archive" | shasum -a 256 -c
source="$(mktemp -d "$work/source.XXXXXX")"
tar -xf "$archive" -C "$source" --strip-components=1
(
    cd "$source"
    export MACOSX_DEPLOYMENT_TARGET=14.0
    export SDKROOT="$(xcrun --sdk macosx --show-sdk-path)"
    export LIBXML_CFLAGS="-I$SDKROOT/usr/include/libxml2" LIBXML_LIBS="-lxml2"
    export SQLITE_CFLAGS="-I$SDKROOT/usr/include" SQLITE_LIBS="-lsqlite3"
    export CC="$(xcrun --find clang)" CXX="$(xcrun --find clang++)"
    # Make the Darwin host explicit: PHP's Embed configure checks host_alias.
    triplet="$(build/config.guess)"
    ./configure --build="$triplet" --host="$triplet" --prefix="$prefix" \
        --enable-embed=shared --disable-all --enable-cli --disable-cgi \
        --disable-phpdbg --without-pear --without-pcre-jit \
        --disable-opcache-jit --enable-ctype --enable-filter \
        --enable-tokenizer --enable-session --enable-fileinfo --enable-pcntl --enable-posix --enable-phar --with-zlib \
        --enable-pdo --with-pdo-sqlite --with-iconv="$SDKROOT/usr" --with-libxml --enable-xml --enable-dom \
        --enable-mbstring --disable-mbregex
    make -j"${JOBS:-$(sysctl -n hw.ncpu)}"
    make install
)
test -x "$prefix/bin/php-config"
test -x "$prefix/bin/php"
test -f "$prefix/lib/libphp.dylib"
xcrun install_name_tool -id @rpath/libphp.dylib "$prefix/lib/libphp.dylib"
codesign --force --sign - "$prefix/lib/libphp.dylib"
xcrun lipo "$prefix/lib/libphp.dylib" -verify_arch "$arch"
xcrun lipo "$prefix/bin/php" -verify_arch "$arch"
cp "$source/LICENSE" "$work/PHP-LICENSE"
"$prefix/bin/php" -n -r 'echo PHP_VERSION, " ", json_encode(["ok"=>true]), PHP_EOL;'
echo "Embedded PHP installed at $prefix"
