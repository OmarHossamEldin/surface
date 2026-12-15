<?php

declare(strict_types=1);

require __DIR__ . '/android.php';
ensure(getenv('SURFACE_ANDROID_EPHEMERAL') === '1', 'Requires disposable emulator');
android('dev.surfacephp.checks', dirname($argv[2]) . '/checks-test');
function findRussian(string $word): array
{
    usleep(500000);
    return locate($word, lang: 'rus');
}

function action(int $index): void
{
    tap(350, findRussian('Радио')[1] + 84 + ($index * 106));
}

function systemButton(string ...$labels): void
{
    $items = nodes();
    $button = array_find(
        $items,
        fn($node) => (
            $node['clickable'] === 'true' && (
                in_array(basename($node['resource-id']), $labels, true) || in_array(
                    $node['content-desc'],
                    $labels,
                    true,
                )
            )
        ),
    ) ?? array_find($items, fn($node) => in_array($node['text'], $labels, true));
    ensure($button !== null, 'Missing button ' . implode('/', $labels));
    tapNode($button);
}

function mapStatus(int $zoom): void
{
    $items = nodes();
    $labels = array_column($items, 'text');
    $credit = "OpenStreetMap contributors · z$zoom";
    ensure(
        in_array('Tour Eiffel', $labels, true) && array_any($labels, fn($s) => str_contains($s, $credit)),
        'Missing map or attribution',
    );
    ensure(array_all($items, fn($n) => $n['text'] !== 'Tour Eiffel' || $n['package'] === PACKAGE), 'External map');
    ensure(getenv('SURFACE_TEST_LIVE_MAP') !== '1' || in_array("© $credit", $labels, true), 'Missing live map');
    capture("map-$zoom");
}

adb('install', '-g', $argv[2]);
deviceShell('am', 'start', '-W', '-n', 'dev.surfacephp.fixture/dev.surfacephp.plugins.nfc.Contracts');
$log = deviceShell('logcat', '-d', '-s', 'SurfaceFixture:I', 'AndroidRuntime:E');
ensure(str_contains($log, 'NDEF codec passed') && str_contains($log, 'Map intents passed'), substr($log, -1800));
adb('install', '-g', $argv[1]);
deviceShell('pm', 'revoke', PACKAGE, 'android.permission.CAMERA');
deviceShell('am', 'start', '-W', '-n', ACTIVITY);
sleep(2);
action(0);
systemButton('permission_deny_button');
findRussian('Нет');
action(0);
systemButton('permission_allow_foreground_only_button');
findRussian('разрешена');
action(5);
findRussian('350');
tap(...findRussian('Система'));
action(0);
findRussian('Зажми');
action(3);
findRussian('71');
pressKey('HOME');
sleep(15);
deviceShell('am', 'start', '-W', '-n', ACTIVITY);
action(4);
findRussian('выполнена');
tap(...findRussian('Отправка'));
action(6);
sleep(4);
mapStatus(14);
deviceShell('input', 'swipe', '550', '950', '850', '950', '400');
systemButton('+');
systemButton('CENTER', 'Center');
sleep(3);
mapStatus(15);
pressKey('BACK');
action(4);
findRussian('обновление');
tap(...findRussian('Телефон'));
deviceShell('pm', 'grant', 'com.android.camera2', 'android.permission.CAMERA');
for ($i = 0; $i < 2; ++$i) {
    action(1);
    sleep(3);
    systemButton('Shutter');
    sleep(2);
    systemButton('Done', 'Confirm', 'Review done', 'done_button', 'review_done', 'btn_done');
    findRussian('Снимков');
}
tap(...findRussian('Отправка'));
action(1);
locate('Sharing');
deviceShell('input', 'swipe', '520', '1620', '520', '280', '450');
sleep(1);
systemButton('MediaProbe');
sleep(2);
$log = deviceShell('logcat', '-d', '-s', 'SurfaceFixture:I', 'AndroidRuntime:E');
ensure(str_contains($log, 'JPEGs decoded: 2'), substr($log, -1200));
