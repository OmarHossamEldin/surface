<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');
require __DIR__ . '/vendor/autoload.php';

use Surface\App;
use Surface\Ble\Ble;
use Surface\Button;
use Surface\Column;
use Surface\Nfc\Nfc;
use Surface\Signal;
use Surface\Text;
use Surface\TextToSpeech\TextToSpeech;

$voice = new Signal('Starting', key: false);
$nfc = new Signal('Checking', key: false);
$ble = new Signal('Ready', key: false);
$devices = new Signal([], key: false);
$failure = static fn(Signal $status) => static fn(Throwable $error) => $status->value = $error->getMessage();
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
    Nfc::inspect()->then(static function (array $info) use ($nfc): void {
        $nfc->value = match ($info['kind']) {
            'text' => 'Text: ' . $info['textBytes'] . ' bytes',
            'uri' => 'Link detected',
            'non-ndef' => 'Tag detected, no NDEF',
            'empty' => 'Empty NDEF tag',
            default => 'NDEF records: ' . $info['records'],
        };
    }, $failure($nfc));
};
$scan = static function () use ($ble, $devices, $failure): void {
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
                usort($results, static fn($a, $b) => $b['rssi'] <=> $a['rssi']);
                $devices->value = array_slice($results, offset: 0, length: 5);
            }, $failure($ble));
        }, $failure($ble));
    }, $failure($ble));
};
$state = static fn() => Ble::state()->then(static fn(string $s) => $ble->value = $s, $failure($ble));
Nfc::available()->then(static fn(bool $ok) => $nfc->value = $ok ? 'Enabled' : 'Disabled', $failure($nfc));
$voice->value = 'Ready';
App::run(static function () use ($voice, $nfc, $ble, $devices, $speak, $read, $scan, $state, $failure): Column {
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
    foreach ($devices->value as $index => $device) {
        $label = ($device['name'] ?? 'BLE') . ' …' . substr($device['address'], -5);
        $nodes[] = new Button('device-' . $index, 'Connect: ' . $label, static fn() => Ble::connect(
            $device['address'],
        )->then($state, $failure($ble)));
    }
    return new Column('hardware', $nodes, spacing: 8, padding: 22);
});
