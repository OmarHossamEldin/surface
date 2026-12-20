<?php

declare(strict_types=1);

require __DIR__ . '/support.php';

function verifyCatalog(object $api): void
{
    ensure(
        count($api->services) === 251 && count(array_unique($api->services)) === 251,
        message: 'Service count mismatch',
    );
    foreach ([
        'keepAwake',
        'navigationBar',
        'immersive',
        'brightness',
        'gestureExclusion',
        'pictureInPicture',
        'preventScreenshots',
        'privacyShield',
        'homeIndicatorAutoHidden',
    ] as $name) {
        ensure(in_array("Screen.$name", $api->services, true), "Missing Screen.$name");
    }
    foreach ([
        ['components', 'methods',   122, 124],
        ['classes',    'members',   50,  214],
        ['modules',    'functions', 37,  232],
    ] as [$group, $field, $count, $total]) {
        $entries = $api->$group;
        ensure(count($entries) === $count && count(array_unique(array_column($entries, 'name'))) === $count, $group);
        foreach ($entries as $entry) {
            $seen = [];
            foreach ($entry->$field as $member) {
                $key = ($member->kind ?? '') . ':' . $member->name;
                ensure(!isset($seen[$key]) && ($group !== 'modules' || $member->dispatchable === true), "$group $key");
                $seen[$key] = true;
                --$total;
            }
        }
        ensure($total === 0, "$group member count mismatch");
    }
    $names = array_column($api->components, 'name');
    $components = array_combine($names, $api->components);
    foreach ([
        'View' => [
            ['dragValue', 'canDrop', 'claimTouches', 'keepTouches'],
            [
                'auxClick',
                'dragEnter',
                'dragOver',
                'dragLeave',
                'drop',
                'responderGrant',
                'responderReject',
                'responderStart',
                'responderMove',
                'responderEnd',
                'responderRelease',
                'responderTerminate',
            ],
            ['dragPreview'],
        ],
        'Input' => [
            ['defaultValue', 'maxLength', 'selectedRange', 'inputAccessoryViewID'],
            ['keyPress', 'selectionChange', 'caretMove', 'compositionChange', 'contentSizeChange'],
            [],
        ],
        'NavPage' => [
            ['animation',       'headerBackgroundOnScroll', 'headerTitleAlign'],
            ['transitionStart', 'transitionEnd',            'gestureCancel'],
            ['headerLeft',      'headerRight',              'headerTitle'],
        ],
        'Overlay' => [['closing'], [], []],
        'WebView' => [['urlSchemes'], ['resourceRequest', 'downloadPending', 'download'], []],
        'Scroll' => [['fadingEdgeLength'], [], []],
        'List' => [['fadingEdgeLength'], [], ['header', 'footer', 'empty']],
    ] as $name => [$attributes, $events, $slots]) {
        $component = $components[$name] ?? throw new RuntimeException("Missing $name");
        ensure(!array_diff($attributes, array_column($component->props, 'name')), "$name props");
        ensure(!array_diff($events, $component->events), "$name events");
        ensure(!array_diff($slots, $component->slots), "$name slots");
    }
    ensure(
        !array_diff(['NavStack', 'NavPage', 'Dialog', 'List'], $names)
        && !array_intersect(['Stack', 'Screen', 'Modal', 'VirtualList'], $names),
        'Incorrect components',
    );
    $props = array_merge(...array_column($api->components, 'props'));
    ensure(count(array_filter($props, fn($p) => $p->kind === 'renderer')) === 39, 'Renderer count mismatch');
}

function offline(string $cli, string $work, string $system): void
{
    $project = "$work/offline project";
    run([$cli, 'new', $project]);
    putenv('COMPOSER_DISABLE_NETWORK=1');
    putenv("COMPOSER_HOME=$work/empty composer home");
    putenv('SURFACE_PLUGIN_CACHE');
    $manifest = readJson("$project/composer.json");
    $manifest->repositories[] = ['packagist.org' => false];
    writeJson("$project/composer.json", $manifest);
    $composer = composerCommand();
    $flags = ['--no-plugins', '--no-scripts', '--no-interaction'];
    run([...$composer, 'require', 'surfacephp/device', ...$flags, '--no-audit'], $project);
    ensure(!is_link("$project/vendor/surfacephp/device"), 'SDK package was symlinked');
    $url = str_replace('\\', '/', readJson("$project/composer.lock")->packages[0]->dist->url);
    ensure(
        str_ends_with($url, '.surface/packages/device') && !preg_match('~^(?:/|[A-Za-z]:)~', $url),
        'Not a relocatable dependency',
    );
    file_put_contents("$project/app.php", <<<'APP'
        <?php
        require getenv('SURFACE_AUTOLOAD');
        require __DIR__.'/vendor/autoload.php';
        $info = Surface\Device\Device::info();
        Surface\App::run(new Surface\Text('device', 'Device plugin: '.$info['platform']));
        APP);
    ensure(str_contains(output([$cli, 'check', $project]), 'Device plugin:'), 'Offline device dispatch failed');
    $out = "$work/Device" . ($system === 'macos' ? '.app' : '');
    run([$cli, 'build', $project, $out]);
    $libraries = [];
    foreach (filesIn($out) as $name => $path) {
        ensure(!str_contains($name, '.surface/'), 'Private catalog leaked into standalone app');
        if (str_contains(basename($name), 'surface_plugin_')) {
            $libraries[] = basename($name);
        }
    }
    ensure(
        $libraries === [match ($system) {
            'linux' => 'libsurface_plugin_device.so',
            'windows' => 'surface_plugin_device.dll',
            'macos' => 'libsurface_plugin_device.dylib',
        }],
        'Incorrect native libraries',
    );
    removeTree("$project/vendor");
    rename($project, "$work/relocated");
    $project = "$work/relocated";
    run([...$composer, 'install', ...$flags], $project);
    ensure(is_file("$project/vendor/surfacephp/device/src/Device.php"), 'Missing relocated package');
    $required = array_map(fn($p) => readJson($p)->name, glob("$project/.surface/packages/*/composer.json"));
    ensure(count(array_unique($required)) === 33, 'Incomplete offline catalog');
    run([...$composer, 'require', ...$required, ...$flags, '--no-audit', '--quiet'], $project);
    $installed = array_column(readJson("$project/vendor/composer/installed.json")->packages, 'name');
    sort($installed);
    sort($required);
    ensure($installed === $required, 'Incorrect offline dependencies');
}

[, $source, $release] = $argv;
$index = realpath("$release/release-index.json");
$releases = readJson($index)->releases;
ensure(count($releases) === 1, 'Expected one release');
$system = match (PHP_OS_FAMILY) {
    'Linux' => 'linux',
    'Darwin' => 'macos',
    'Windows' => 'windows',
};
$targets = array_filter(array_keys((array) $releases[0]->artifacts), fn($name) => str_starts_with($name, "$system-"));
ensure(count($targets) === 1, 'Missing or ambiguous target');
$target = reset($targets);
$version = trim(file_get_contents("$source/sdk-version"));
$digest = $releases[0]->artifacts->$target->sha256;
ensure(
    $releases[0]->version === $version
    && trim(file_get_contents("$release/install-$target.txt")) === "$version $digest",
    'Installer mismatch',
);
$dir = workspace('release');
$sdk = "$dir/previous sdk";
copyTree($source, $sdk);
file_put_contents("$sdk/sdk-version", "0.0.0\n");
$marker = "$sdk/previous-install";
touch($marker);
$package = new ZipArchive();
ensure($package->open("$release/surface-sdk-$target.zip") === true, 'Invalid SDK archive');
$withStudio = $package->locateName('studio/start.php') !== false;
$package->close();
ensure($withStudio || ($argv[3] ?? '') === '--sdk-only', 'Release must include Studio');
if ($withStudio) {
    directory("$sdk/studio");
    file_put_contents("$sdk/studio/studio-version", '0.0.0');
}
putenv("SURFACE_RELEASE_INDEX=$index");
$cli = realpath("$sdk/surface" . ($system === 'windows' ? '.cmd' : ''));
foreach (['--check' => '0.0.0', $version => $version] as $action => $expected) {
    $args = $action === '--check' && str_contains($version, '-') ? ['--check', $version] : [$action];
    run([$cli, 'upgrade', ...$args]);
    clearstatcache();
    ensure(
        is_file($marker) === ($expected === '0.0.0') && trim(file_get_contents("$sdk/sdk-version")) === $expected,
        'Update mismatch',
    );
    if ($withStudio) {
        ensure(trim(file_get_contents("$sdk/studio/studio-version")) === $expected, 'Studio update mismatch');
    }
}
if ($withStudio) {
    ensure(is_file("$sdk/studio/start.php") && is_file("$sdk/studio/public/build/app.js"), 'Studio is incomplete');
} else {
    ensure(!is_dir("$sdk/studio") && !is_file("$sdk/studio.sha256"), 'Unexpected private Studio content');
}
verifyCatalog(json_decode(output([$cli, '--nsh-api']), flags: JSON_THROW_ON_ERROR));
run([$cli, 'check', 'templates']);
$bundle = "$dir/Minimal" . ($system === 'macos' ? '.app' : '');
run([$cli, 'build', "$sdk/templates", $bundle]);
$runner =
    $bundle . '/' . match ($system) {
        'windows' => 'app.exe',
        'linux' => 'surface.bin',
        'macos' => 'Contents/MacOS/surface.bin',
    };
$core = "$sdk/surface-core." . ($system === 'windows' ? 'exe' : 'bin');
ensure(is_file($runner) && is_file($core), 'Missing application runner');
if ($system === 'macos') {
    run(['codesign', '--verify', '--deep', '--strict', $bundle]);
    ensure(
        filesize($runner) < filesize("$sdk/Surface.app/Contents/MacOS/surface.bin"),
        'Minimal build includes full runtime',
    );
} else {
    ensure(hash_file('sha256', $runner) === hash_file('sha256', $core), 'Wrong runner');
}
if (is_dir("$source/packages")) {
    offline($cli, $dir, $system);
}
run([$cli, 'update', '--rollback']);
clearstatcache();
ensure(is_file($marker) && trim(file_get_contents("$sdk/sdk-version")) === '0.0.0', 'Rollback failed');
if ($withStudio) {
    ensure(trim(file_get_contents("$sdk/studio/studio-version")) === '0.0.0', 'Studio rollback failed');
}
echo "$target: ZIP upgrade, native catalog, CLI and rollback passed\n";
