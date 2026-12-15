<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
$args = androidArgs('dev.surfacephp.app', 'gui-test', '5037');
function counter(int $value, string $name): array
{
    $last = null;
    return until(
        function () use ($value, $name, &$last) {
            $rows = cropped($name, .5, .2, true);
            $point = preg_match("/\\bcount\\s*:\\s*$value\\b/i", textOf($rows)) ? position($rows, 'increment') : null;
            $stable = $point && $last === $point;
            $last = $point;
            return $stable ? $point : null;
        },
        "Count: $value",
        35,
        500000,
    );
}

launch();
try {
    tap(...counter(0, 'counter-0'));
    tap(...counter(1, 'counter-1'));
    counter(2, 'counter-2');
    if (isset($args['lifecycle'])) {
        pressKey('KEYCODE_HOME');
        sleep(1);
        deviceShell('am', 'start', '-W', '-n', ACTIVITY);
        until(fn() => str_contains(focus(), PACKAGE), 'Counter window focus', 15);
        sleep(1);
        tap(...counter(2, 'counter-resumed'));
        counter(3, 'counter-3');
    }
    echo "Android GUI interaction tests passed\n";
} finally {
    file_put_contents(ARTIFACTS . '/logcat.txt', adb('logcat', '-d', '-t', '1000'));
    file_put_contents(ARTIFACTS . '/crash.txt', adb('logcat', '-b', 'crash', '-d'));
    file_put_contents(ARTIFACTS . '/surface-logcat.txt', adb('logcat', '-d', '-s', 'SurfacePHP', 'AndroidRuntime'));
}
