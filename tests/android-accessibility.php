<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
android('dev.surfacephp.window', ROOT . '/.surface/android/window-test', $argv[1], $argv[2]);
adb('install', '-r', $argv[3]);
deviceShell('am', 'start', '-W', '-n', ACTIVITY);
try {
    foreach (['Ready', 'Details', 'Back', 'Ready'] as $label) {
        until(
            function () use ($label) {
                foreach (nodes() as $node) {
                    if (
                        $node['package'] !== PACKAGE
                        || !in_array($label, [$node['text'], $node['content-desc']], true)
                    ) {
                        continue;
                    }
                    if ($label !== 'Ready') {
                        if ($node['class'] !== 'android.widget.Button') {
                            continue;
                        }
                        ensure($node['enabled'] === 'true' && $node['clickable'] === 'true', "$label unavailable");
                        tapNode($node);
                    }
                    echo "$label {$node['class']} {$node['bounds']}\n";
                    return true;
                }
                return false;
            },
            $label,
            20,
        );
    }
} finally {
    deviceShell('am', 'force-stop', PACKAGE);
}
