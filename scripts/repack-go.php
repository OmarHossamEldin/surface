<?php

declare(strict_types=1);

// Replace only the launcher and discard v1 signature files before re-signing.
$prefix = 'assets/surface-app/app/project/';
$apk = new ZipArchive();
if ($apk->open($argv[1]) !== true || $apk->locateName($prefix . 'app.php') === false) {
    throw new RuntimeException('Expected a Surface Go APK');
}
$files = explode("\0", rtrim(file_get_contents($argv[2]), "\0"));
$keep = array_fill_keys($files, true);
for ($i = $apk->numFiles - 1; $i >= 0; --$i) {
    $name = $apk->getNameIndex($i);
    $local = substr($name, strlen($prefix));
    if (preg_match('~^META-INF/[^/]+\.(?:MF|SF|RSA|DSA|EC)$~iD', $name)
        || (str_starts_with($name, $prefix) && str_ends_with($local, '.php')
            && !str_starts_with($local, 'vendor/') && !isset($keep[$local]))) {
        if (!$apk->deleteIndex($i)) {
            throw new RuntimeException("Cannot remove $name");
        }
    }
}
foreach ($files as $file) {
    if (!$apk->addFile("apps/surface-go/$file", $prefix . $file)) {
        throw new RuntimeException("Cannot replace $file");
    }
}
if (!$apk->close()) {
    throw new RuntimeException('Cannot save repackaged APK');
}
if ($apk->open($argv[1], ZipArchive::RDONLY) !== true) {
    throw new RuntimeException('Cannot reopen repackaged APK');
}
foreach ($files as $file) {
    if ($apk->getFromName($prefix . $file) !== file_get_contents("apps/surface-go/$file")) {
        throw new RuntimeException("Invalid packaged file: $file");
    }
}
$apk->close();
