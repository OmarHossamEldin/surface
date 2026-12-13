<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');
require __DIR__ . '/vendor/autoload.php';

use Surface\App;
use Surface\Ble\Ble;
use Surface\Button;
use Surface\Column;
use Surface\NativePluginException;
use Surface\Nfc\Nfc;
use Surface\Signal;
use Surface\Text;
use Surface\TextToSpeech\TextToSpeech;

$voice = new Signal('Ready', key: false);
$nfc = new Signal('Checking', key: false);
$ble = new Signal('Ready', key: false);
$devices = new Signal([], key: false);
$page = new Signal(0, key: false);
$failure = static fn(Signal $status) => static fn(Throwable $error) => $status->value = $error
instanceof NativePluginException
    ? $error->reason
    : $error->getMessage();
$speak = static function () use ($voice, $failure): void {
    $voice->value = 'Starting';
    TextToSpeech::speak(
        'Проверка синтеза речи. Один, два, три. Если вы слышите это сообщение, звук работает.',
        'ru-RU',
    )->then(static function () use ($voice, $failure): void {
        $voice->value = 'Queued';
        TextToSpeech::isSpeaking()->then(
            static fn(bool $active) => $voice->value = $active ? 'Playback started' : 'Queued, check sound',
            $failure($voice),
        );
    }, $failure($voice));
};
$read = static function () use ($nfc, $failure): void {
    $nfc->value = 'Tap a tag within 30 s';
    Nfc::inspect(includeId: true)->then(static function (array $info) use ($nfc): void {
        $summary = match ($info['kind']) {
            'text' => 'Text: ' . $info['textBytes'] . ' bytes',
            'uri' => 'Link detected',
            'non-ndef' => 'No NDEF',
            'empty' => 'Empty NDEF tag',
            default => 'NDEF records: ' . $info['records'],
        };
        $uid = $info['uid'] === '' ? 'unknown' : $info['uid'];
        $nfc->value = implode(', ', $info['technologies']) . ' · ' . $summary . "\nUID: " . $uid;
    }, $failure($nfc));
};
$scan = static function () use ($ble, $devices, $failure, $page): void {
    $page->value = 0;
    $devices->value = [];
    $ble->value = 'Requesting access';
    Ble::authorize()->then(static function (bool $allowed) use ($ble, $devices, $failure): void {
        if (!$allowed) {
            $ble->value = 'Access denied';
            return;
        }
        $ble->value = 'Checking Bluetooth';
        Ble::requestEnable()->then(static function (bool $enabled) use ($ble, $devices, $failure): void {
            if (!$enabled) {
                $ble->value = 'Bluetooth is off';
                return;
            }
            $ble->value = 'Scanning for 6 s';
            Ble::scan(6)->then(static function (array $results) use ($ble, $devices): void {
                $ble->value = 'Found ' . count($results);
                usort(
                    $results,
                    static fn($a, $b) => (
                        [$b['name'] !== null, $b['connectable'], $b['rssi']] <=> [
                            $a['name'] !== null,
                            $a['connectable'],
                            $a['rssi'],
                        ]
                    ),
                );
                $devices->value = $results;
            }, $failure($ble));
        }, $failure($ble));
    }, $failure($ble));
};
$state = static fn() => Ble::state()->then(static fn(string $s) => $ble->value = $s, $failure($ble));
Nfc::available()->then(static fn(bool $ok) => $nfc->value = $ok ? 'Enabled' : 'Disabled', $failure($nfc));
App::run(static function () use ($voice, $nfc, $ble, $devices, $speak, $read, $scan, $state, $failure, $page): Column {
    $nodes = [
        new Text('title', 'SurfacePHP hardware', fontSize: 22),
        new Text('voice', 'TTS: ' . $voice->value),
        new Button('speak', 'Speak', $speak),
        new Text('tag', 'NFC: ' . $nfc->value),
        new Button('read', 'Read NFC', $read),
        new Text('radio', 'BLE: ' . $ble->value),
        new Button('scan', 'Scan BLE', $scan),
        new Button('state', 'Connection status', $state),
        new Button('disconnect', 'Disconnect', static fn() => Ble::disconnect()->then($state, $failure($ble))),
    ];
    $pages = array_chunk($devices->value, length: 4, preserve_keys: true);
    foreach ($pages[$page->value] ?? [] as $index => $device) {
        $label = $device['name'] ?? 'Unnamed #' . ($index + 1);
        $nodes[] = new Button(
            'device-' . $index,
            $label . ' · ' . $device['rssi'] . ' dBm',
            static function () use ($ble, $device, $label, $failure): void {
                $ble->value = 'Connecting: ' . $label;
                Ble::connect($device['address'], wait: true)->then(
                    static fn() => $ble->value = 'Connected: ' . $label,
                    $failure($ble),
                );
            },
            disabled: !$device['connectable'],
        );
    }
    if (count($pages) > 1) {
        $nodes[] = new Button(
            'next',
            'Next · ' . ($page->value + 1) . '/' . count($pages),
            static fn() => $page->value = ($page->value + 1) % count($pages),
        );
    }
    return new Column('hardware', $nodes, spacing: 8, padding: 22);
});
