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
        $hint = match ($device['companyId'] ?? null) {
            6 => 'Microsoft',
            76 => 'Apple',
            117 => 'Samsung',
            224 => 'Google',
            343 => 'Xiaomi',
            637 => 'Huawei',
            null => match (substr($device['service'] ?? '', offset: 0, length: 8)) {
                '0000180d' => 'Heart rate',
                '00001812' => 'Input device',
                '0000181d' => 'Scale',
                '0000fe2c' => 'Fast Pair',
                '0000fe95' => 'MiBeacon',
                default => 'BLE',
            },
            default => 'Company ' . $device['companyId'],
        };
        $label = $device['name'] ?? $hint . ' #' . ($index + 1);
        $nodes[] = new Button(
            'device-' . $index,
            $label . ' · ' . $device['rssi'] . ' dBm',
            static function () use ($ble, $devices, $index, $device, $label, $failure): void {
                $ble->value = 'Connecting: ' . $label;
                Ble::connect($device['address'], wait: true)->then(static function () use (
                    $ble,
                    $devices,
                    $index,
                    $device,
                    $label,
                    $failure,
                ): void {
                    $ble->value = 'Connected: ' . $label;
                    if ($device['name'] !== null) {
                        return;
                    }
                    Ble::connectedName()->then(static function (?string $name) use (
                        $ble,
                        $devices,
                        $index,
                        $device,
                    ): void {
                        $rows = $devices->value;
                        if ($name === null || ($rows[$index]['address'] ?? null) !== $device['address']) {
                            return;
                        }
                        $rows[$index]['name'] = $name;
                        $devices->value = $rows;
                        $ble->value = 'Connected: ' . $name;
                    }, $failure($ble));
                }, $failure($ble));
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
    if ($ble->value === 'Connected: SurfaceProbe') {
        $nodes[] = new Button('roundtrip', 'Test fixture only', static function () use ($ble, $failure): void {
            $service = '2c65e2f0-4a0f-4f87-93c5-7c4178812b1a';
            $field = '2c65e2f1-4a0f-4f87-93c5-7c4178812b1a';
            $bytes = [0, 127, 128, 255];
            $fail = $failure($ble);
            Ble::write($service, $field, $bytes)->then(static function (bool $ok) use (
                $ble,
                $service,
                $field,
                $bytes,
                $fail,
            ): void {
                Ble::read($service, $field)->then(static function (array $value) use ($ble, $ok, $bytes): void {
                    $ble->value = $ok && $value === $bytes ? 'Verified' : 'Mismatch';
                }, $fail);
            }, $fail);
        });
    }
    return new Column('hardware', $nodes, spacing: 8, padding: 22);
});
