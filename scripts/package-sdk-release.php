<?php

declare(strict_types=1);

require __DIR__ . '/build.php';
[, $sdk, $target, $out] = $argv;
ensure((bool) preg_match('/^(linux|macos|windows)-(x64|arm64)$/D', $target), 'Invalid release target');
$version = trim(file_get_contents("$sdk/sdk-version"));
ensure(!is_dir("$sdk/packages"), 'Remove the legacy offline catalog before packaging');
$cache = getenv('SURFACE_PLUGIN_CACHE') ?: ROOT . '/.surface/plugins';
ensure(!is_dir("$sdk/plugins"), 'Native plugins must be staged outside the SDK');
if (is_file("$sdk/android/build-apk.sh")) {
    foreach (['arm64-v8a', 'x86_64'] as $abi) {
        ensure(is_file("$cache/android/$abi/libsurface_plugin_device.so"), "Missing Android Device library for $abi");
    }
}
directory($out);
$mode = $argv[4] ?? '';
ensure(in_array($mode, ['', '--with-studio', '--sdk-only'], true), 'Unknown SDK packaging option');
$withStudio = $mode !== '--sdk-only';
ensure(!glob("$out/surface-studio-*.zip"), 'Use a clean release directory without old companion ZIPs');
if ($withStudio) {
    $studio = ROOT . '/apps/studio';
    $revision = trim(file_get_contents(ROOT . '/scripts/studio-revision'));
    ensure((bool) preg_match('/^[0-9a-f]{40}$/D', $revision), 'Invalid Studio pin');
    $source = is_dir("$studio/.git") || is_file("$studio/.git")
        ? trim(output(['git', 'rev-parse', 'HEAD'], $studio))
        : getenv('SURFACE_STUDIO_REVISION');
    ensure($source === $revision, 'Studio checkout does not match scripts/studio-revision');
    foreach ([
        'vendor/autoload.php',
        'public/build/app.js',
        'public/build/app.css',
        'public/index.php',
        'start.php',
        'mcp.php',
        'templates/surface-build.yml',
    ] as $required) {
        ensure(is_file("$studio/$required"), 'Build apps/studio first. --sdk-only is for SDK smoke tests only.');
    }
}
$name = "surface-sdk-$target.zip";
$zip = new ZipArchive();
ensure($zip->open("$out/$name", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, "Cannot create $name");
$files = iterator_to_array(filesIn(realpath($sdk)));
ensure(!file_exists("$sdk/studio") && !isset($files['studio.sha256']), 'Package a clean SDK without installed Studio');
if ($withStudio) {
    foreach (['config', 'public', 'src', 'templates', 'vendor'] as $folder) {
        foreach (filesIn("$studio/$folder") as $entry => $path) {
            if ($folder === 'templates' && $entry === 'surface-build.yml') {
                // Studio and the SDK have separate revisions. Generated builds need this SDK.
                $base = 'https://github.com/SurfacePHP/surface/releases/download/v';
                $workflow = preg_replace(
                    '~' . preg_quote($base, '~') . '[0-9][0-9A-Za-z.-]*~',
                    $base . $version,
                    file_get_contents($path),
                    count: $count,
                );
                ensure($count === 1, 'Expected one pinned SDK URL in the Studio workflow');
                ensure($zip->addFromString("studio/$folder/$entry", $workflow), "Cannot add $entry");
                continue;
            }
            ensure($zip->addFile($path, "studio/$folder/$entry"), "Cannot add $entry");
        }
    }
    foreach (['composer.json', 'start.php', 'mcp.php', 'LICENSE'] as $entry) {
        ensure($zip->addFile("$studio/$entry", "studio/$entry"), "Cannot add $entry");
    }
    $zip->addFromString('studio/studio-version', $version);
    $zip->addFromString('studio/studio-revision', $revision);
}
ksort($files);
$assets = [];
$platforms = match ($target) {
    'linux-x64' => is_dir("$sdk/android") ? ['linux', 'android/arm64-v8a', 'android/x86_64'] : ['linux'],
    'windows-x64' => ['windows/x64'],
    'macos-arm64' => ['macos/arm64'],
    'macos-x64' => ['macos/x86_64'],
    default => throw new RuntimeException("Unsupported release target $target"),
};
foreach ($platforms as $platform) {
    foreach (glob("$cache/$platform/*surface_plugin_*") as $path) {
        $key = "$platform/" . basename($path);
        ensure(
            is_file($path)
            && !is_link($path)
            && preg_match('~^(lib)?surface_plugin_[a-z0-9_]+\.(so|dll|dylib)$~D', basename($path)) === 1,
            "Unexpected plugin file $key",
        );
        $assets[$key] = hash_file('sha256', $path);
        copy($path, "$out/" . str_replace('/', '-', $key));
    }
}
foreach ($files as $entry => $path) {
    if ($entry === 'templates/composer.json') {
        $template = readJson($path);
        $template->provide = ['surfacephp/surface' => $version];
        ensure(!isset($template->repositories), 'User templates must resolve plugins through Composer');
        ensure(
            $zip->addFromString(
                $entry,
                json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
            ),
            'Cannot add template',
        );
        $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, 0100644 << 16);
        continue;
    }
    ensure($zip->addFile($path, $entry), "Cannot add $entry");
    $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, fileperms($path) << 16);
}
if ($assets) {
    ensure(
        $zip->addFromString('plugin-assets.json', json_encode($assets, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
        'Cannot add plugin checksums',
    );
    $zip->setExternalAttributesName('plugin-assets.json', ZipArchive::OPSYS_UNIX, 0100644 << 16);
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
