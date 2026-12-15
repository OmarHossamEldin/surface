<?php

declare(strict_types=1);

require_once __DIR__ . '/../scripts/build.php';
function simulator(object $devices, string $model = 'iPhone'): string
{
    foreach (array_reverse((array) $devices) as $runtime => $list) {
        foreach ($list as $device) {
            if (str_contains($runtime, 'iOS') && str_starts_with($device->name, $model) && $device->isAvailable) {
                return $device->udid;
            }
        }
    }
    throw new RuntimeException("Missing $model simulator");
}

if (realpath($argv[0]) === __FILE__) {
    echo simulator(readJson($argv[1])->devices) . "\n";
}
