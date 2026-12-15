<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
[, $serial, $port, $apk, $work, $framework] = $argv;
ensure(
    in_array($framework, ['symfony', 'laravel'], true) && $serial === 'emulator-5560' && $port === '5038',
    'Expected private emulator',
);
android("dev.surfacephp.$framework", $work, $serial, $port);
function findControl(string $label, bool $tap = false, bool $picker = false): void
{
    until(
        function () use ($label, $tap, $picker) {
            foreach (nodes() as $node) {
                if ($picker ? !str_ends_with($node['package'], '.documentsui') : $node['package'] !== PACKAGE) {
                    continue;
                }
                $text = $node['text'] ?: $node['content-desc'];
                ensure(!str_contains($text, 'Fatal error'), $text);
                if ($label === 'Save' ? strcasecmp($text, 'save') === 0 : stripos($text, $label) !== false) {
                    if ($tap) {
                        tapNode($node);
                    }
                    return true;
                }
            }
            if ($picker) {
                return false;
            }
            $rows = screen('web-failure');
            if (!$tap) {
                return str_contains(str_replace(' ', '', textOf($rows)), str_replace(' ', '', $label));
            }
            if ($point = position($rows, $label)) {
                tap(...$point);
                return true;
            }
            return false;
        },
        $label,
        40,
    );
}

function startWeb(): void
{
    deviceShell('am', 'start', '-W', '-n', PACKAGE . '/dev.surfacephp.web.WebActivity');
}

adb('install', '-r', $apk);
deviceShell('pm', 'clear', PACKAGE);
try {
    startWeb();
    findControl('Count: 0');
    findControl('Increment', true);
    findControl('Count: 1');
    findControl('Passcode', true);
    deviceShell('input', 'text', '1234');
    pressKey('KEYCODE_ENTER');
    findControl('Alice');
    deviceShell('am', 'start', '-W', '-a', 'android.intent.action.MAIN', '-c', 'android.intent.category.HOME');
    deviceShell('am', 'force-stop', PACKAGE);
    startWeb();
    findControl('Alice');
    findControl('Restored profile');
    findControl('Increment', true);
    findControl('Count: 2');
    if ($framework === 'laravel') {
        findControl('Advance', true);
        findControl('Livewire: 1');
    }
    findControl('Draft', true);
    $expected = '';
    foreach (['sur', 'face', 'php'] as $part) {
        deviceShell('input', 'text', $part);
        $expected .= $part;
        findControl("Preview: $expected");
    }
    findControl('Save', true);
    findControl('Saved: surfacephp');
    findControl('Verify', true);
    findControl('Uploads passed');
    foreach (['Export' => 'csv', 'Report' => 'pdf'] as $link => $suffix) {
        findControl($link, true);
        findControl('Save', true, true);
        $path = "/sdcard/Download/$framework.$suffix";
        until(
            function () use ($path, $suffix, $work) {
                $data = adb('exec-out', 'cat', $path);
                if ($suffix === 'csv') {
                    return $data === "user,count\nAlice,2\n";
                }
                if (!str_ends_with($data, "%%EOF\n")) {
                    return false;
                }
                file_put_contents("$work/report.pdf", $data);
                return str_contains(output(['pdftotext', "$work/report.pdf", '-']), 'Count: 2');
            },
            $path,
            15,
        );
    }
} finally {
    deviceShell('am', 'force-stop', PACKAGE);
}
