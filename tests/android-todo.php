<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
androidArgs('dev.surfacephp.app', 'todo-test', '5037');
function todo(string $name, string $pattern): array
{
    return until(
        function () use ($name, $pattern) {
            $rows = cropped($name, .75, .4);
            return preg_match("/$pattern/i", textOf($rows)) ? $rows : null;
        },
        $pattern,
        25,
        500000,
    );
}

$pids = [];
$restart = function () use (&$pids) {
    launch();
    array_push($pids, ...explode(' ', deviceShell('pidof', PACKAGE)));
};
try {
    $restart();
    $empty = '0\s+tasks\s+remaining';
    [$x, $y] = position(todo('initial', $empty), 'Add');
    tap($x / 2, $y);
    deviceShell('input', 'text', 'surface%stest');
    tap(...position(todo('typed', 'surface\s+test'), 'Add'));
    [$x, $y] = position(todo('added', '1\s+tasks\s+remaining'), 'test');
    tap(max(20, $x - 120), $y);
    todo('completed', $empty);
    $restart();
    $rows = todo('restarted', $empty);
    ensure(position($rows, 'test') !== null, 'Task not restored');
    tap(...position($rows, 'Delete'));
    todo('deleted', $empty);
    $restart();
    ensure(!position(todo('empty', $empty), 'delete'), 'Deleted task restored');
    echo "Android Todo UI and persistence tests passed\n";
} finally {
    file_put_contents(ARTIFACTS . '/logcat.txt', implode("\n", array_map(fn($pid) => adb(
        'logcat',
        '-d',
        '--pid',
        $pid,
    ), array_unique($pids))));
}
