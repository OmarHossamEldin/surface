#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../../.." && pwd)"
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

work="${ANDROID_PHP_WORK:-${TMPDIR:-/tmp/opencode}/surfacephp-web-php/$abi}"
mkdir -p "$work"
work="$(cd -- "$work" && pwd)"
source="$(mktemp -d "$work/source.XXXXXX")"
prefix="$work/install"
tar -xf "$archive" -C "$source" --strip-components=1

# Laravel's encrypted session and CSRF cookies require ext-openssl. Build
# portable static libraries rather than relying on Android's private BoringSSL.
ssl_version=3.5.10
ssl="$work/openssl-$ssl_version"
if [[ ! -f "$ssl/lib/pkgconfig/openssl.pc" ]]; then
    ssl_archive="${OPENSSL_SOURCE_ARCHIVE:-$work/openssl-$ssl_version.tar.gz}"
    if [[ ! -f "$ssl_archive" ]]; then
        curl --proto '=https' -fL --retry 3 "https://github.com/openssl/openssl/releases/download/openssl-$ssl_version/openssl-$ssl_version.tar.gz" \
            -o "$ssl_archive"
    fi
    printf '%s  %s\n' '809c73022dfbda5dc7c6c6908cb838d59cbbace61c02f4e6b5cbf0b3c456ca03' "$ssl_archive" | sha256sum --check
    ssl_source="$(mktemp -d "$work/openssl-source.XXXXXX")"
    tar -xf "$ssl_archive" -C "$ssl_source" --strip-components=1
    (
        cd "$ssl_source"
        export PATH="$bin:$PATH" ANDROID_NDK_ROOT="$ndk"
        arch="${abi%-v8a}"
        ./Configure "android-$arch" -D__ANDROID_API__="$api" --prefix="$ssl" --libdir=lib \
            no-shared no-tests no-apps no-module
        make -j"${JOBS:-8}" build_libs
        make install_dev
        install -Dm644 LICENSE.txt "$prefix/licenses/OpenSSL.txt"
    )
fi

# Illuminate\Support\Str uses mb_split(), not provided by the mbstring polyfill.
onig="$work/onig-6.9.10"
if [[ ! -f "$onig/lib/pkgconfig/oniguruma.pc" ]]; then
    onig_archive="${ONIG_SOURCE_ARCHIVE:-$work/onig-6.9.10.tar.gz}"
    if [[ ! -f "$onig_archive" ]]; then
        curl --proto '=https' -fL --retry 3 https://github.com/kkos/oniguruma/releases/download/v6.9.10/onig-6.9.10.tar.gz \
            -o "$onig_archive"
    fi
    printf '%s  %s\n' '2a5cfc5ae259e4e97f86b68dfffc152cdaffe94e2060b770cb827238d769fc05' "$onig_archive" | sha256sum --check
    onig_source="$(mktemp -d "$work/onig-source.XXXXXX")"
    tar -xf "$onig_archive" -C "$onig_source" --strip-components=1
    (
        cd "$onig_source"
        export CC="$bin/$target$api-clang" AR="$bin/llvm-ar" RANLIB="$bin/llvm-ranlib"
        ./configure --host="$target" --prefix="$onig" --disable-shared --enable-static --with-pic
        make -j"${JOBS:-8}"
        make install
        install -Dm644 COPYING "$prefix/licenses/Oniguruma.txt"
    )
fi

# Livewire validates component markup with DOMDocument in debug builds.
xml="$work/libxml2-2.15.4"
if [[ ! -f "$xml/lib/pkgconfig/libxml-2.0.pc" ]]; then
    xml_archive="${LIBXML_SOURCE_ARCHIVE:-$xml.tar.xz}"
    if [[ ! -f "$xml_archive" ]]; then
        curl --proto '=https' -fL --retry 3 https://download.gnome.org/sources/libxml2/2.15/libxml2-2.15.4.tar.xz -o "$xml_archive"
    fi
    printf '%s  %s\n' '98087fd181d9070724f3fbc65c7377db03038eb92bd882374daff44940138821' "$xml_archive" | sha256sum --check
    xml_source="$(mktemp -d "$work/xml-source.XXXXXX")"
    tar -xf "$xml_archive" -C "$xml_source" --strip-components=1
    (
        cd "$xml_source"
        export CC="$bin/$target$api-clang" AR="$bin/llvm-ar" RANLIB="$bin/llvm-ranlib"
        export PKG_CONFIG_PATH= PKG_CONFIG_LIBDIR="$toolchain/sysroot/usr/lib/$target/pkgconfig"
        ./configure --host="$target" --prefix="$xml" --disable-shared --enable-static --with-pic \
            --without-python --without-iconv --without-zlib --without-icu
        make -j"${JOBS:-8}"
        make install
        install -Dm644 Copyright "$prefix/licenses/libxml2.txt"
    )
fi

(
    cd "$source"
    build_triplet="$(CC="${BUILD_CC:-cc}" CC_FOR_BUILD="${BUILD_CC:-cc}" build/config.guess)"
    export CC="$bin/$target$api-clang"
    export CXX="$bin/$target$api-clang++"
    export AR="$bin/llvm-ar" RANLIB="$bin/llvm-ranlib" STRIP="$bin/llvm-strip"
    export BUILD_CC="${BUILD_CC:-cc}"
    # Do not allow host libraries or headers from pkg-config.
    export PKG_CONFIG_PATH= PKG_CONFIG_LIBDIR="$xml/lib/pkgconfig:$onig/lib/pkgconfig:$ssl/lib/pkgconfig:$toolchain/sysroot/usr/lib/$target/pkgconfig"
    ./configure --build="$build_triplet" --host="$target" \
        --prefix="$prefix" --disable-all --disable-embed \
        --enable-cli --disable-cgi --disable-phpdbg --without-pear \
        --without-pcre-jit --disable-opcache-jit \
        --enable-ctype --enable-filter --enable-tokenizer --with-libxml --enable-dom --enable-xml \
        --enable-session --enable-mbstring --enable-mbregex --enable-fileinfo --enable-pdo --with-openssl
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
    install -Dm755 sapi/cli/php "$prefix/lib/libsurface_php_cli.so"
)

cli="$prefix/lib/libsurface_php_cli.so"
test -x "$cli"
ANDROID_NDK_HOME="$ndk" php "$root/platform/android/verify-php-symbols.php" "$abi" "$cli"
"$bin/llvm-readelf" -h -l -d "$cli"
echo "Android PHP CLI installed at $cli"
