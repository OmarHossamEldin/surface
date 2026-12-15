<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
androidArgs('dev.surfacephp.nativeapi', 'native-api-test');
launch();
try {
    waitText('Waiting', 'initial', .413);
    waitText('Native class count: 1', 'class', .307);
    waitText('Animation done', 'animation', .36);
    waitText('Motion done', 'motion', .501);
    until(fn() => !str_contains(focus(), PACKAGE), 'BackHandler.exitApp', 15);
    echo "Android native class, animation, motion and BackHandler passed\n";
} finally {
    file_put_contents(ARTIFACTS . '/logcat.txt', adb('logcat', '-d', '-t', '1000'));
}
