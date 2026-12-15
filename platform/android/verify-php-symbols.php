<?php

declare(strict_types=1);

require_once __DIR__ . '/../../scripts/build.php';
const TARGETS = ['arm64-v8a' => 'aarch64-linux-android', 'x86_64' => 'x86_64-linux-android'];

define('TOOLCHAIN', getenv('ANDROID_NDK_HOME') . '/toolchains/llvm/prebuilt/linux-x86_64');

function dependencies(string $elf): array
{
    preg_match_all('/\(NEEDED\).*\[(.*?)\]/', $elf, $matches);
    return array_unique($matches[1]);
}

function stubs(string $abi): string
{
    return TOOLCHAIN . '/sysroot/usr/lib/' . TARGETS[$abi] . '/33';
}

function verifySymbols(string $abi, string $file): void
{
    $needed = dependencies(output([TOOLCHAIN . '/bin/llvm-readelf', '-d', $file]));
    $nm = TOOLCHAIN . '/bin/llvm-nm';
    $definitions = [];
    foreach ($needed as $name) {
        $stub = stubs($abi) . "/$name";
        ensure(is_file($stub), "Unexpected PHP dependency: $name");
        preg_match_all('/(\S+)$/m', output([$nm, '-D', '--defined-only', $stub]), $symbols);
        foreach ($symbols[1] as $symbol) {
            $definitions[str_replace('@@', '@', $symbol)] = true;
            $definitions[explode('@@', $symbol)[0]] = true;
        }
    }
    preg_match_all('/^\s*U\s+(\S+)$/m', output([$nm, '-D', '--undefined-only', $file]), $symbols);
    $imports = array_unique($symbols[1]);
    $missing = array_diff($imports, array_keys($definitions));
    ensure(!$missing, "$abi: unresolved strong symbols: " . implode(', ', $missing));
    echo "$abi: all " . count($imports) . " strong PHP imports resolve against Android API 33 stubs\n";
}

if (realpath($argv[0]) === __FILE__) {
    verifySymbols($argv[1], $argv[2]);
}
