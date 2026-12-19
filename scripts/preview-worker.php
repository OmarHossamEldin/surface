<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');

use Surface\App;

// Keep diagnostic output on stderr, separate from the preview wire protocol.
function inspectPreview(object $snapshot): void
{
    static $previous = [];
    $next = [];
    $pending = [[$snapshot->root, 0]];
    while ($pending && count($next) < 150) {
        [$node, $depth] = array_pop($pending);
        $label = ($node->props->component ?? $node->type) . ' #' . $node->id;
        $next[] = str_repeat('  ', min($depth, 12)) . substr($label, 0, 120);
        foreach (array_reverse(array_slice($node->children ?? [], 0, 151)) as $child) {
            $pending[] = [$child, $depth + 1];
        }
    }
    if ($pending) {
        $next[] = '… tree truncated';
    }
    if ($previous !== $next) {
        $previous = $next;
        foreach ($next as $line) {
            fwrite(STDERR, '[UI] ' . preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u', ' ', $line) . "\n");
        }
    }
}

$inspect = getenv('SURFACE_DEVTOOLS') === '1';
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

$initial = json_decode($initial, flags: JSON_THROW_ON_ERROR);
if ($inspect) {
    inspectPreview($initial);
}
echo json_encode(['ok' => true, 'snapshot' => $initial], JSON_THROW_ON_ERROR)."\n";
unset($initial);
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
        if ($inspect && $response['snapshot'] !== null) {
            inspectPreview($response['snapshot']);
        }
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
