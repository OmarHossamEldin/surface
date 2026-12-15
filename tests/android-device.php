<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
androidArgs('dev.surfacephp.device', 'plugin-test', '5037');
launch();
try {
    until(function () {
        $text = textOf(cropped('device', 2 / 3, .25, false, 6));
        return (
            preg_match('/platform\s*:\s*android/i', $text) && preg_match('/architecture\s*:\s*x86[_\s-]*64/i', $text)
        );
    }, 'Native Device plugin');
    echo "Android native Device plugin test passed\n";
} finally {
    $pid = explode(' ', deviceShell('pidof', PACKAGE))[0];
    file_put_contents(ARTIFACTS . '/logcat.txt', adb('logcat', '-d', "--pid=$pid"));
}
