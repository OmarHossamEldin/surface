<?php

declare(strict_types=1);

require __DIR__ . '/build.php';
[, $sdk, $target] = $argv;
ensure(is_file("$sdk/sdk-version"), "Missing SDK: $sdk");
$template = "$sdk/templates/composer.json";
$project = readJson($template);
$project->provide = ['surfacephp/surface' => trim(file_get_contents("$sdk/sdk-version"))];
$project->repositories = [['type' => 'path', 'url' => '.surface/packages/*', 'options' => ['symlink' => false]]];
$revision = trim(output(['git', 'rev-parse', 'HEAD:apps/surface-go'], ROOT));
$go = json_decode(output([
    'git',
    'show',
    "$revision:composer.json",
], ROOT . '/apps/surface-go'), flags: JSON_THROW_ON_ERROR);
$versions = array_filter((array) $go->require, fn($key) => str_starts_with($key, 'surfacephp/'), ARRAY_FILTER_USE_KEY);
preg_match_all(
    '/^160000 commit (\w+)\t(.+)$/m',
    output(['git', 'ls-tree', 'HEAD:plugins'], ROOT),
    $matches,
    PREG_SET_ORDER,
);
// Only packages pinned by Surface Go are bundled for offline installation.
$matches = array_filter($matches, static fn(array $row): bool => isset($versions['surfacephp/' . $row[2]]));
ensure($matches && count($versions) === count($matches), 'Missing pinned Surface Go plugin submodule');
[$platform, $arch] = explode('-', $target);
[$cache, $prefix, $suffix] = match ($target) {
    'linux-x64' => ['linux', 'libsurface_plugin_', '.so'],
    'windows-x64' => ['windows/x64', 'surface_plugin_', '.dll'],
    'macos-x64', 'macos-arm64' => ['macos/' . ($arch === 'x64' ? 'x86_64' : $arch), 'libsurface_plugin_', '.dylib'],
};
$temp = temporary($sdk, '.plugins-');
try {
    foreach ($matches as [, $commit, $slug]) {
        $path = realpath(ROOT . "/plugins/$slug");
        $name = "surfacephp/$slug";
        ensure($path && is_file("$path/composer.json"), "Missing $name; initialize private submodules first");
        ensure(trim(output(['git', 'rev-parse', 'HEAD'], $path)) === $commit, "$name is not at the pinned commit");
        ensure((bool) preg_match('/^\d+\.\d+\.\d+$/D', $versions[$name] ?? ''), "Expected exact version for $name");
        output(['git', 'diff', '--quiet', 'HEAD'], $path);
        $tracked = output([
            'git',
            'ls-files',
            '-z',
            '--',
            'composer.json',
            'LICENSE',
            'README.md',
            'src',
            'android',
        ], $path);
        $dest = "$temp/packages/$slug";
        foreach (array_filter(explode("\0", $tracked)) as $relative) {
            $source = "$path/$relative";
            ensure(
                !is_link($source) && str_starts_with(realpath($source), $path . DIRECTORY_SEPARATOR),
                "Unsafe file: $source",
            );
            directory(dirname("$dest/$relative"));
            copy($source, "$dest/$relative");
        }
        $data = readJson("$dest/composer.json");
        ensure($data->name === $name && is_file("$dest/LICENSE"), "Invalid package identity or license: $name");
        $id = $data->extra->surfacephp->plugin ?? null;
        $implemented = $platform === 'windows'
            ? is_file("$path/native/windows/Cargo.toml")
            : is_dir("$path/native/$platform");
        if ($id && ($slug === 'device' || $implemented)) {
            $library = "$sdk/plugins/$cache/$prefix$id$suffix";
            ensure(is_file($library), "Build native plugins before packaging: missing $library");
        }
        $data->version = $versions[$name];
        $data->extra->surfacephp->revision = $commit;
        writeJson("$dest/composer.json", $data);
    }
    rename("$temp/packages", "$sdk/packages");
    writeJson($template, $project);
    echo 'Staged ' . count($matches) . " private Composer packages for $target\n";
} finally {
    removeTree($temp);
}
