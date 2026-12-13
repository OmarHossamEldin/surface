<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');
require __DIR__ . '/vendor/autoload.php';

use Surface\App;
use Surface\Button;
use Surface\Calendar\Calendar;
use Surface\Column;
use Surface\Contacts\Contacts;
use Surface\NativeRequest;
use Surface\Photos\Photos;
use Surface\Push\Push;
use Surface\Signal;
use Surface\Speech\Speech;
use Surface\Text;

$status = new Signal('Ready', key: false);
$run = static function (NativeRequest $request) use ($status): void {
    $status->value = 'Pending';
    $request->then(
        static function ($value) use ($status): void {
            $status->value = match ($value) {
                null => 'Cancelled',
                true => 'Calendar opened',
                'saved' => 'Saved',
                // Some Android editors return the same result for save and cancel.
                'unconfirmed' => 'Ready',
                default => $value['name'] . ' ' . $value['phone'],
            };
        },
        static function (Throwable $error) use ($status): void {
            $status->value = $error->getMessage();
        },
    );
};
$services = new Signal([], key: false);
$report = static fn(string $name, string $fallback) => static function ($value, $error) use (
    $services,
    $name,
    $fallback,
): void {
    $services->value = [...$services->value, $name . ': ' . ($error ?? ($value ? 'available' : $fallback))];
};
Push::available($report('Push', fallback: 'no provider configured'));
Speech::available($report('Speech', fallback: 'no recognition service'));
$event = static function () use ($run): void {
    $start = time() + 3600;
    $run(Calendar::add('Surface Meeting', $start, $start + 1800, waitForResult: true));
};
$pick = static function () use ($status): void {
    Photos::pick(static function ($images, $error) use ($status): void {
        if ($error !== null || $images === []) {
            $status->value = $error ?? 'Cancelled';
            return;
        }
        $image = $images[0] ?? [];
        if (($image['status'] ?? null) !== 'read' || !is_string($image['base64'] ?? null)) {
            $status->value = 'Image could not be read';
            return;
        }
        $bytes = base64_decode($image['base64'], strict: true);
        $width = $image['width'] ?? 0;
        $height = $image['height'] ?? 0;
        $status->value =
            $bytes !== false
            && $bytes !== ''
            && strlen($bytes) === ($image['size'] ?? null)
            && min($width, $height) > 0
            && max($width, $height) <= 64
                ? sprintf('Verified %dx%d, %d bytes', $width, $height, strlen($bytes))
                : 'Invalid image data';
    }, maxDimension: 64);
};
function consumeSpeech(string $session, Signal $status, Signal $active, string $text = ''): void
{
    Speech::next($session, static function ($event, $error) use ($session, $status, $active, $text): void {
        if ($active->value !== $session) {
            return;
        }
        if ($error !== null || $event === null || $event['type'] === 'end') {
            $active->value = null;
            $reason = $error ?? $event['error'] ?? null;
            if ($reason !== null || $text === '') {
                error_log('Surface speech ended: ' . ($event['error'] ?? ($error === null ? 'empty' : 'bridge error')));
            }
            $status->value = $reason ?? ($text === '' ? 'No speech detected. Try again.' : $text);
            return;
        }
        if ($event['type'] === 'start') {
            $status->value = 'Listening (ru-RU)';
        } elseif ($event['type'] === 'result' && trim($event['text']) !== '') {
            $text = $event['text'];
            $status->value = $text;
        }
        consumeSpeech($session, $status, $active, $text);
    });
}

$active = new Signal(null, key: false);
$listen = static function () use ($status, $active): void {
    if ($active->value === '') {
        return;
    }
    if ($active->value !== null) {
        Speech::stop($active->value);
        return;
    }
    $active->value = '';
    $status->value = 'Starting microphone';
    Speech::recognize(static function ($session, $error) use ($status, $active): void {
        if ($error !== null) {
            $active->value = null;
            $status->value = $error;
            return;
        }
        $active->value = $session;
        consumeSpeech($session, $status, $active);
    }, language: 'ru-RU');
};
App::run(
    fn() => new Column(
        'root',
        [
            new Text('status', $status->value),
            new Button('pick', 'Pick contact', fn() => $run(Contacts::pick()), disabled: $active->value !== null),
            new Button(
                'add',
                'New contact',
                fn() => $run(Contacts::add('Surface Probe', '5550100', waitForResult: true)),
                disabled: $active->value !== null,
            ),
            new Button('event', 'New event', $event, disabled: $active->value !== null),
            new Button(
                'show',
                'Agenda',
                fn() => $run(Calendar::show(timestamp: 1_907_755_200)),
                disabled: $active->value !== null,
            ),
            new Button('photo', 'Pick photo', $pick, disabled: $active->value !== null),
            new Button(
                'voice',
                $active->value === null ? 'Listen (ru-RU)' : 'Stop',
                $listen,
                disabled: $active->value === '',
            ),
            new Text('services', implode("\n", $services->value)),
        ],
        spacing: 16,
        padding: 24,
    ),
);
