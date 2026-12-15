<?php

declare(strict_types=1);

require __DIR__ . '/verify-php-symbols.php';
$apk = new ZipArchive();
ensure($apk->open($argv[1], ZipArchive::CHECKCONS) === true, 'Corrupt APK');
foreach ([
    'AndroidManifest.xml',
    'classes.dex',
    'assets/surface-app/app/main.php',
    'assets/surface-app/autoload.php',
    'assets/surface-app/src/App.php',
    'assets/surface-app/vendor/autoload.php',
] as $name) {
    ensure($apk->locateName($name) !== false, "Missing APK file: $name");
}
if (isset($argv[2])) {
    $sdk = getenv('ANDROID_SDK_ROOT') ?: getenv('ANDROID_HOME') ?: getenv('HOME') . '/Android/Sdk';
    run([
        PHP_BINARY,
        __DIR__ . '/apk-payload.php',
        'verify',
        $argv[2],
        $argv[2] . '/dex',
        $argv[1],
        "$sdk/build-tools/36.0.0/aapt",
    ]);
}
$libraries = [];
for ($i = 0; $i < $apk->numFiles; ++$i) {
    $item = $apk->statIndex($i);
    $name = $item['name'];
    ensure(crc32($apk->getFromIndex($i)) === $item['crc'], "Corrupt: $name");
    if (preg_match('~^lib/([^/]+)/([^/]+\.so)$~D', $name, $match)) {
        ensure(isset(TARGETS[$match[1]]), "Unexpected ABI: $name");
        $libraries[$match[1]][$match[2]] = $name;
    }
}
ensure((bool) $libraries, 'No native libraries');
$temp = temporary(sys_get_temp_dir(), 'surface-elf-');
try {
    foreach ($libraries as $abi => $files) {
        ensure(isset($files['libnsh.so'], $files['libphp.so']), "Missing runtime for $abi");
        foreach ($files as $lib => $entry) {
            $path = "$temp/$lib";
            file_put_contents($path, $apk->getFromName($entry));
            $elf = output([TOOLCHAIN . '/bin/llvm-readelf', '-h', '-d', '--dyn-syms', '--wide', $path]);
            ensure(
                str_contains($elf, $abi === 'arm64-v8a' ? 'AArch64' : 'Advanced Micro Devices X86-64'),
                "Wrong ELF architecture for $entry",
            );
            $needed = dependencies($elf);
            foreach ($needed as $name) {
                ensure(isset($files[$name]) || is_file(stubs($abi) . "/$name"), "$entry missing $name");
            }
            if ($lib === 'libnsh.so') {
                ensure(in_array('libphp.so', $needed, true), "$entry does not link libphp.so");
                foreach ([
                    'JNI_OnLoad',
                    'Java_com_longbridge_nsh_Native_create',
                    'Java_dev_surfacephp_app_SurfaceActivity_nativeInstallPluginHost',
                    'Java_dev_surfacephp_app_SurfaceActivity_startSurface',
                ] as $symbol) {
                    ensure(str_contains($elf, $symbol), "$entry missing $symbol");
                }
            } elseif ($lib === 'libphp.so') {
                ensure((bool) preg_match('/\(SONAME\).*\[libphp\.so\]/', $elf), 'Invalid SONAME');
                verifySymbols($abi, $path);
            }
            echo "$entry: DT_NEEDED " . implode(', ', $needed) . "\n";
        }
    }
} finally {
    removeTree($temp);
}
