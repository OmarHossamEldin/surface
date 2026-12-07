<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');

use Surface\App;

ob_start();
try {
    require $argv[1];
    $initial = App::snapshot();
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
} finally {
    $output = ob_get_clean();
    if ($output !== '') {
        fwrite(STDERR, $output);
    }
}

echo json_encode(['ok' => true, 'snapshot' => json_decode($initial, flags: JSON_THROW_ON_ERROR)], JSON_THROW_ON_ERROR)."\n";
while (($line = fgets(STDIN)) !== false) {
    ob_start();
    try {
        $request = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        $snapshot = match ($request['action'] ?? null) {
            'snapshot' => App::snapshot(),
            'tick' => App::tick(),
            'event' => App::dispatch($request['id'], $request['event'], $request['value'] ?? null),
            default => throw new InvalidArgumentException('Unknown preview action'),
        };
        $response = ['ok' => true, 'snapshot' => $snapshot === null ? null : json_decode($snapshot, flags: JSON_THROW_ON_ERROR)];
    } catch (Throwable $error) {
        $response = ['ok' => false, 'error' => $error->getMessage()];
    } finally {
        $output = ob_get_clean();
        if ($output !== '') {
            fwrite(STDERR, $output);
        }
    }
    echo json_encode($response, JSON_THROW_ON_ERROR)."\n";
}
