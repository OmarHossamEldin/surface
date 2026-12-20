<?php

declare(strict_types=1);

// Read-only: inspect current declarations even if no SDK has been built.
$source = file_get_contents(__DIR__ . '/../nsh-backend/src/services.rs');
if (
    !preg_match('/pub const SERVICES:.*?= &\[(.*?)\];/s', $source, $block)
    || !preg_match_all('/"([A-Za-z0-9_]+\.[A-Za-z0-9_]+)"/', $block[1], $methods)
) {
    throw new RuntimeException('Cannot read NSH service declarations.');
}
$services = array_unique($methods[1]);
echo 'Current source (all features): ', count($services), " services\n";
$report = $argv[1] ?? __DIR__ . '/../nsh-backend/target/nsh-api.json';
if (is_file($report)) {
    $api = json_decode(file_get_contents($report), flags: JSON_THROW_ON_ERROR);
    echo "Saved inventory: {$api->upstream} / {$api->target}\n";
    if (array_diff($services, $api->services) || array_diff($api->services, $services)) {
        echo "Saved service list differs from source. Run php tests/nsh.php to refresh.\n";
    } else {
        printf(
            "Last saved registry checks: %d/%d\n",
            array_sum(array_column((array) $api->counts, 0)),
            array_sum(array_column((array) $api->counts, 1)),
        );
    }
} elseif (array_key_exists(1, $argv)) {
    throw new RuntimeException("Inventory not found: $report");
}

// Literal references are a test inventory, not proof of execution or success.
$references = [];
foreach (glob(__DIR__ . '/../nsh-backend/tests/*.rs') as $file) {
    preg_match_all('/"([A-Za-z0-9_.]+)"/', file_get_contents($file), $matches);
    foreach ($matches[1] as $name) {
        $references[$name] = true;
    }
}
$audio = preg_grep('/^(Sound|AudioPlayer)\./', $services);
foreach (['Services' => $services, 'Audio services' => $audio] as $label => $names) {
    $found = array_intersect($names, array_keys($references));
    printf(
        "%s named in Rust integration tests: %d/%d (%.2f%%)\n",
        $label,
        count($found),
        count($names),
        (100 * count($found)) / max(1, count($names)),
    );
}
echo "Functional coverage: unknown. No runtime checks performed.\n";
echo 'Services without literal references: ', implode(', ', array_diff($services, array_keys($references))), "\n";
