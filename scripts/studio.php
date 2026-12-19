<?php

declare(strict_types=1);

require __DIR__ . '/cli.php';

$args = options([], ['no-open']);
ensure(!isset($args[0]), 'Usage: surface studio [--no-open]');
if (is_file(__DIR__ . '/sdk-version')) {
    $sdk = __DIR__;
    $app = "$sdk/studio";
    if (!is_file("$app/start.php") && is_file("$sdk/studio.sha256")) {
        run([PHP_BINARY, "$sdk/update-sdk.php", '--sdk', $sdk, '--install-studio']);
    }
    $guard = fopen(dirname($sdk) . '/.' . basename($sdk) . '.studio-lock', 'c');
    ensure(flock($guard, LOCK_SH | LOCK_NB), 'SDK update in progress');
    ensure(is_file("$app/studio-version") && trim(file_get_contents("$app/studio-version")) === trim(file_get_contents("$sdk/sdk-version")),
        'Missing or incompatible Studio. Install the complete Surface SDK.');
} else {
    $sdk = getenv('SURFACE_STUDIO_SDK') ?: dirname(__DIR__) . '/dist/surface-sdk-release';
    $app = dirname(__DIR__) . '/apps/studio';
}
ensure(is_file("$app/start.php"), 'Studio is not installed.');
putenv("SURFACE_STUDIO_SDK=$sdk");
require "$app/start.php";
