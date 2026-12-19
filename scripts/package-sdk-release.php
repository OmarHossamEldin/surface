<?php

declare(strict_types=1);

require __DIR__ . '/build.php';
[, $sdk, $target, $out] = $argv;
ensure((bool) preg_match('/^(linux|macos|windows)-(x64|arm64)$/D', $target), 'Invalid release target');
$version = trim(file_get_contents("$sdk/sdk-version"));
if (is_file("$sdk/android/build-apk.sh") && is_dir("$sdk/packages/device")) {
    foreach (['arm64-v8a', 'x86_64'] as $abi) {
        ensure(is_file("$sdk/plugins/android/$abi/libsurface_plugin_device.so"), "Missing Android Device library for $abi");
    }
}
directory($out);
$studioName = "surface-studio-$target.zip";
$withStudio = ($argv[4] ?? null) === '--with-studio';
if ($withStudio) {
    $studio = ROOT . '/apps/studio';
    $bundle = new ZipArchive();
    ensure($bundle->open("$out/$studioName", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Cannot create Studio archive');
    foreach (['vendor/autoload.php', 'public/build/app.js', 'public/build/app.css'] as $required) {
        ensure(is_file("$studio/$required"), 'Build apps/studio before packaging the SDK');
    }
    foreach (['config', 'public', 'src', 'templates', 'vendor'] as $folder) {
        foreach (filesIn("$studio/$folder") as $entry => $path) {
            ensure($bundle->addFile($path, "$folder/$entry"), "Cannot add $entry");
        }
    }
    foreach (['composer.json', 'start.php', 'mcp.php', 'LICENSE'] as $entry) {
        ensure($bundle->addFile("$studio/$entry", $entry), "Cannot add $entry");
    }
    $bundle->addFromString('studio-version', $version);
    ensure($bundle->close(), 'Cannot write Studio archive');
} else {
    ensure(!glob("$out/surface-studio-*.zip"), 'Use a clean release folder without private Studio archives');
}
$name = "surface-sdk-$target.zip";
$zip = new ZipArchive();
ensure($zip->open("$out/$name", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, "Cannot create $name");
$files = iterator_to_array(filesIn(realpath($sdk)));
ensure(!is_dir("$sdk/studio") && !isset($files['studio.sha256']), 'Package a clean SDK without installed Studio');
if ($withStudio) {
    $zip->addFromString('studio.sha256', hash_file('sha256', "$out/$studioName"));
}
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
