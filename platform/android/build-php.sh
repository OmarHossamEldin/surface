#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
version=8.5.12
ndk_version=25.2.9519653
api=33
abi="${1:-arm64-v8a}"
case "$abi" in
    arm64-v8a) target=aarch64-linux-android ;;
    x86_64) target=x86_64-linux-android ;;
    *) echo "Unsupported ABI: $abi (use arm64-v8a or x86_64)" >&2; exit 1 ;;
esac

sdk="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/Android/Sdk}}"
ndk="${ANDROID_NDK_HOME:-$sdk/ndk/$ndk_version}"
toolchain="$ndk/toolchains/llvm/prebuilt/linux-x86_64"
bin="$toolchain/bin"
if [[ ! -x "$bin/$target$api-clang" ]]; then
    echo "NDK $ndk_version API $api compiler missing: $bin/$target$api-clang" >&2
    exit 1
fi
if ! grep -Eq "^Pkg.Revision[[:space:]]*=[[:space:]]*$ndk_version$" "$ndk/source.properties"; then
    echo "Expected NDK $ndk_version at $ndk" >&2
    exit 1
fi

archive="${PHP_SOURCE_ARCHIVE:-$root/.surface/php-$version/php.tar.xz}"
if [[ ! -f "$archive" ]]; then
    echo "Set PHP_SOURCE_ARCHIVE to the PHP $version source release archive." >&2
    exit 1
fi
printf '%s  %s\n' \
    '08bc2eba2a588654ade1357174aa646b761556c862dda0678345ee29ed481209' \
    "$archive" | sha256sum --check

work="${ANDROID_PHP_WORK:-$root/.surface/android/php-$version/$abi}"
mkdir -p "$work"
work="$(cd -- "$work" && pwd)"
source="$(mktemp -d "$work/source.XXXXXX")"
prefix="$work/install"
tar -xf "$archive" -C "$source" --strip-components=1

(
    cd "$source"
    build_triplet="$(CC="${BUILD_CC:-cc}" CC_FOR_BUILD="${BUILD_CC:-cc}" build/config.guess)"
    export CC="$bin/$target$api-clang"
    export CXX="$bin/$target$api-clang++"
    export AR="$bin/llvm-ar" RANLIB="$bin/llvm-ranlib" STRIP="$bin/llvm-strip"
    export BUILD_CC="${BUILD_CC:-cc}"
    # Do not allow host libraries or headers from pkg-config.
    export PKG_CONFIG_PATH= PKG_CONFIG_LIBDIR="$toolchain/sysroot/usr/lib/$target/pkgconfig"
    ./configure --build="$build_triplet" --host="$target" \
        --prefix="$prefix" --enable-embed=shared --disable-all \
        --disable-cli --disable-cgi --disable-phpdbg --without-pear \
        --without-pcre-jit --disable-opcache-jit \
        --enable-ctype --enable-filter --enable-tokenizer --enable-fileinfo
    # PHP_CHECK_FUNC probes private __-prefixed Bionic symbols as well as
    # public functions. NDK r25c's resolv.h exposes neither res_nsearch nor
    # dn_skipname; selecting that resolver implementation will not compile.
    # copy_file_range is also a false positive: it is Android API 34+.
    sed -i -E 's/^#define (HAVE_RES_NSEARCH|HAVE_DN_SKIPNAME|HAVE_COPY_FILE_RANGE) 1$/\/\* #undef \1 \*\//' main/php_config.h
    # dns.c correctly guards record/MX enumeration with HAVE_FULL_DNS_FUNCS,
    # but PHP 8.5.12's generated function table only checks HAVE_DNS_SEARCH_FUNC.
    # Keep the public res_search-based checkdnsrr available without registering
    # functions whose implementations were compiled out.
    php "$root/platform/android/patch-php.php"
    make -j"${JOBS:-8}"
    make install
)

test -f "$prefix/lib/libphp.so"
test -x "$prefix/bin/php-config"
"$bin/llvm-nm" -D --undefined-only "$prefix/lib/libphp.so" > "$work/undefined-symbols.txt"
if grep -E '[[:space:]](zif_|zim_|zend_|php_|sapi_|zval_)' "$work/undefined-symbols.txt"; then
    echo "Unresolved internal PHP symbols" >&2
    exit 1
fi
ANDROID_NDK_HOME="$ndk" php "$root/platform/android/verify-php-symbols.php" "$abi" "$prefix/lib/libphp.so"
"$bin/llvm-readelf" -h -d "$prefix/lib/libphp.so"
echo "Android PHP installed at $prefix"
