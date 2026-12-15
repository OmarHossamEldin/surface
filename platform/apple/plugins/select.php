<?php

declare(strict_types=1);

require __DIR__ . '/../../../scripts/plugins.php';
$vendor = realpath($argv[1] . '/vendor');
$seen = [];
foreach (installedPackages($argv[1]) as $package) {
    $id = $package->extra->surfacephp->plugin ?? null;
    if ($id === null) {
        continue;
    }
    ensure(
        is_string($id) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $id) && !isset($seen[$id]),
        'Invalid or duplicate plugin ID',
    );
    $seen[$id] = true;
    $path = realpath("$vendor/composer/" . ($package->{'install-path'} ?? "../$package->name"));
    ensure($path && str_starts_with($path, "$vendor/"), "Plugin package is outside vendor: $id");
    $source = realpath("$path/native/apple-mobile/Plugin.m");
    ensure(
        $source && is_file($source) && str_starts_with($source, "$path/") && !str_contains($source, "\n"),
        "Missing or unsafe Apple backend: $id",
    );
    echo "$id=$source\n";
}
