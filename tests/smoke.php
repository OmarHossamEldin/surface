<?php

declare(strict_types=1);

require __DIR__ . '/../scripts/build.php';
$platform = $argv[1];
if ($platform === 'contracts') {
    $rows = file('artifacts/contracts.jsonl');
    foreach ($rows as $row) {
        $result = json_decode($row, true, flags: JSON_THROW_ON_ERROR);
        ensure((bool) $result[1], $row);
    }
    ensure($result === ['complete', true, null], 'Incomplete contracts');
    echo (count($rows) - 1) . " native calls passed\n";
    exit();
}
$actual = (array) readJson("artifacts/$platform-result.json");
if ($platform === 'ios') {
    ensure($actual['safeArea']->top > 0, 'Missing safe area');
    unset($actual['safeArea']);
}
ensure(
    $actual == ['ok' => true, 'platform' => $platform, 'classCount' => 1, 'animation' => true],
    json_encode($actual),
);
