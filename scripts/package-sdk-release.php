<?php

declare(strict_types=1);

require __DIR__ . '/build.php';
[, $sdk, $target, $out] = $argv;
ensure((bool) preg_match('/^(linux|macos|windows)-(x64|arm64)$/D', $target), 'Invalid release target');
$version = trim(file_get_contents("$sdk/sdk-version"));
directory($out);
$name = "surface-sdk-$target.zip";
$zip = new ZipArchive();
ensure($zip->open("$out/$name", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, "Cannot create $name");
$files = iterator_to_array(filesIn(realpath($sdk)));
ksort($files);
foreach ($files as $entry => $path) {
    ensure($zip->addFile($path, $entry), "Cannot add $entry");
    $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, fileperms($path) << 16);
}
ensure($zip->close(), "Cannot write $name");
$hash = hash_file('sha256', "$out/$name");
file_put_contents("$out/install-$target.txt", "$version $hash\n");
writeJson("$out/release-index.json", [
    'schema' => 1,
    'releases' => [[
        'version' => $version,
        'artifacts' => [$target => ['url' => $name, 'sha256' => $hash]],
    ]],
]);
copy(ROOT . '/installer/install.sh', "$out/install.sh");
chmod("$out/install.sh", 0755);
