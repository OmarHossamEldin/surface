<?php

declare(strict_types=1);

// Convert aapt2's protobuf APK layout to the base module layout for bundletool.
$zip = new ZipArchive();
if ($zip->open($argv[1], ZipArchive::CHECKCONS) !== true) {
    throw new RuntimeException('Invalid protobuf APK');
}
foreach (['AndroidManifest.xml', 'resources.pb', 'classes.dex'] as $required) {
    if ($zip->locateName($required) === false) {
        throw new RuntimeException("Missing $required");
    }
}
for ($i = 0; $i < $zip->numFiles; ++$i) {
    $name = $zip->getNameIndex($i);
    $target = match (true) {
        $name === 'AndroidManifest.xml' => "manifest/$name",
        preg_match('/^classes\d*\.dex$/D', $name) === 1 => "dex/$name",
        $name === 'resources.pb', preg_match('~^(assets|lib|res)/~', $name) === 1 => $name,
        default => "root/$name",
    };
    if ($target !== $name && !$zip->renameIndex($i, $target)) {
        throw new RuntimeException("Cannot move $name into base module");
    }
}
if (!$zip->close()) {
    throw new RuntimeException('Cannot write base module');
}
