<?php

declare(strict_types=1);

require __DIR__ . '/support.php';
require ROOT . '/scripts/plugins.php';
$project = workspace();
directory("$project/vendor/composer");
$installed = "$project/vendor/composer/installed.json";
foreach ([
    'biometrics',
    'camera',
    'clipboard',
    'device',
    'files',
    'haptics',
    'location',
    'network',
    'notifications',
    'permissions',
    'qr-scanner',
    'secure-storage',
    'share',
] as $name) {
    $packages[] = [
        'name' => "surfacephp/$name",
        'extra' => ['surfacephp' => ['plugin' => str_replace('-', '_', $name)]],
    ];
}
writeJson($installed, compact('packages'));
ensure(!nativeFeatures($project), 'Standalone packages must not pull in NSH features');
$packages[] = ['name' => 'surfacephp/charts'];
writeJson($installed, compact('packages'));
writeJson("$project/composer.json", ['extra' => ['surfacephp' => ['features' => ['files', 'share']]]]);
ensure(nativeFeatures($project) === ['charts', 'files', 'share'], 'Incorrect feature selection');
if (isset($argv[1])) {
    $api = json_decode(output([$argv[1], '--nsh-api']), flags: JSON_THROW_ON_ERROR);
    $modules = array_column($api->modules, 'name');
    $services = array_map(fn($s) => explode('.', $s)[0], $api->services);
    $optional = [
        'Camera',
        'Location',
        'Photos',
        'Push',
        'Share',
        'Speech',
        'Clipboard',
        'Picker',
        'FileDialog',
        'Haptics',
        'Notifications',
    ];
    ensure(!array_intersect($optional, [...$modules, ...$services]), 'Optional services in core');
    ensure(
        !array_diff(['Accessibility', 'Keyboard', 'Image'], $modules)
        && !array_diff(['Platform', 'Dimensions', 'Element'], $services),
        'Incomplete core',
    );
    ensure(
        !array_intersect(['PhotosPicker', 'Plot', 'Editor', 'Terminal'], array_column($api->components, 'name')),
        'Optional component in core',
    );
}
