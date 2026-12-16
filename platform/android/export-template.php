<?php

declare(strict_types=1);

require __DIR__ . '/../../scripts/build.php';
[, $file, $dest, $res, $manifest] = $argv;
$apk = new ZipArchive();
ensure($apk->open($file) === true, 'Invalid APK');
$required = ['classes.dex'];
foreach (['arm64-v8a', 'x86_64'] as $abi) {
    array_push($required, "lib/$abi/libnsh.so", "lib/$abi/libphp.so");
}
$allowed = [
    ...$required,
    'assets/SurfacePHP-LICENSE',
    'assets/NSH-LICENSE',
    'assets/PHP-LICENSE',
    'assets/surface-runtime-features',
];
$names = [];
$host = false;
for ($i = 0; $i < $apk->numFiles; ++$i) {
    $name = $apk->getNameIndex($i);
    ensure(!isset($names[$name]), "Duplicate entry: $name");
    $names[$name] = true;
    ensure(!preg_match('~^lib/[^/]+/libsurface_plugin_.*\.so$~', $name), 'Template contains native plugins');
    if ($name === 'assets/surface-plugins.json') {
        ensure(
            !json_decode($apk->getFromIndex($i), true, flags: JSON_THROW_ON_ERROR),
            'Template contains Java plugins',
        );
    }
    if (in_array($name, $allowed, true) || preg_match('/^classes(?:[2-9]\d*|1\d+)?\.dex$/D', $name)) {
        $data = $apk->getFromIndex($i);
        $host = $host || str_ends_with($name, '.dex') && str_contains($data, 'Ldev/surfacephp/app/SurfacePlugin;');
        directory(dirname("$dest/$name"));
        file_put_contents("$dest/$name", $data);
    }
}
ensure(!array_diff($required, array_keys($names)), 'Missing dual-ABI source APK payload');
if ($host && isset($names['assets/surface-plugins.json'])) {
    copy(dirname($manifest) . '/SurfacePlugin.java', "$dest/SurfacePlugin.java");
}
if ($res && is_dir($res)) {
    copyTree($res, "$dest/res");
}
copyTree(__DIR__ . '/res', "$dest/res");
copy($manifest, "$dest/AndroidManifest.xml");
