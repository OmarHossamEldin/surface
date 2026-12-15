<?php

declare(strict_types=1);

require __DIR__ . '/support.php';
function revision(string $path): string
{
    return trim(output(['git', 'rev-parse', "HEAD:$path"], ROOT));
}

function sources(ZipArchive $zip, string $prefix): array
{
    $files = [];
    for ($i = 0; $i < $zip->numFiles; ++$i) {
        $name = $zip->getNameIndex($i);
        if (str_starts_with($name, $prefix) && str_ends_with($name, '.php')) {
            $files[substr($name, strlen($prefix))] = str_replace("\r\n", "\n", $zip->getFromIndex($i));
        }
    }
    return $files;
}

$sdk = new ZipArchive();
$go = new ZipArchive();
ensure($sdk->open($argv[1]) === true && $go->open($argv[2]) === true, 'Invalid release');
$base = 'assets/surface-app/';
$project = $base . 'app/project/';
$vendor = $project . 'vendor/';
ensure(trim($go->getFromName('assets/surface-runtime-features')) === 'full', 'Expected full Go runtime');
$prefix = $sdk->locateName('Surface.app/Contents/Resources/sdk/src/PreviewPlugins.php') !== false
    ? 'Surface.app/Contents/Resources/'
    : '';
ensure(
    sources($sdk, $prefix . 'sdk/src/PreviewPlugins.php') === sources($go, $base . 'src/PreviewPlugins.php')
    && $go->locateName($base . 'src/PreviewPlugins.php') !== false,
    'Preview dispatcher differs',
);
$app = output(['git', 'show', revision('apps/surface-go') . ':app.php'], ROOT . '/apps/surface-go');
ensure($go->getFromName($project . 'app.php') === $app, 'Unpinned Go app');
$installed = json_decode($go->getFromName($vendor . 'composer/installed.json'), flags: JSON_THROW_ON_ERROR)->packages;
$versions = array_filter(
    array_column($installed, 'version', 'name'),
    fn($key) => str_starts_with($key, 'surfacephp/'),
    ARRAY_FILTER_USE_KEY,
);
$registry = [];
for ($i = 0; $i < $sdk->numFiles; ++$i) {
    if (!preg_match('~^packages/([^/]+)/composer.json$~', $sdk->getNameIndex($i), $match)) {
        continue;
    }
    $slug = $match[1];
    $name = "surfacephp/$slug";
    $package = json_decode($sdk->getFromIndex($i), flags: JSON_THROW_ON_ERROR);
    $extra = $package->extra->surfacephp;
    ensure(
        $package->name === $name
        && $versions[$name] === $package->version
        && $extra->revision === revision("plugins/$slug"),
        $name,
    );
    if (isset($extra->plugin)) {
        $registry[$extra->plugin] = $extra->android->class ?? null;
    }
    $files = sources($sdk, "packages/$slug/src/");
    ensure($files && $files == sources($go, "$vendor$name/src/"), $name);
    unset($versions[$name]);
    $seen[] = $name;
}
ensure(!$versions && count($seen) === 33 && count($registry) === 23, 'Wrong package count');
ensure(
    array_filter($registry) == json_decode(
        $go->getFromName('assets/surface-plugins.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    ),
    'Wrong registry',
);
echo "SDK/Go: pinned app, preview dispatcher, 33 PHP packages and Android registry match\n";
