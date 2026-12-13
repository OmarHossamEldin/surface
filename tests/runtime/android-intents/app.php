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
    $request->then(static function ($value) use ($status): void {
        $status->value = match ($value) {
            null => 'Cancelled',
            true => 'Opened',
            default => $value['name'] . ' ' . $value['phone'],
        };
    }, static function (Throwable $error) use ($status): void {
        $status->value = $error->getMessage();
    });
};
$start = time() + 3600;
$services = new Signal([], key: false);
$report = static fn(string $name) => static function ($value, $error) use ($services, $name): void {
    $services->value = [
        ...$services->value,
        $name
            . ' '
            . (
                $error ?? match ($value) {
                    true => 'available',
                    false => 'unavailable',
                    default => $value,
                }
            ),
    ];
};
Push::available($report('Push'));
Speech::available($report('Speech'));
Photos::access($report('Photos'));
Photos::pickerAvailable($report('Gallery'));
$pick = static function () use ($status): void {
    Photos::pick(static function ($images, $error) use ($status): void {
        if ($error !== null || $images === []) {
            $status->value = $error ?? 'Cancelled';
            return;
        }
        $image = $images[0];
        $bytes = base64_decode($image['base64'], strict: true);
        $status->value =
            count($images) === 1
            && $image['status'] === 'read'
            && $image['width'] === 64
            && $image['height'] === 32
            && $bytes !== false
            && strlen($bytes) === $image['size']
                ? 'Verified'
                : sprintf(
                    'Invalid %s %dx%d %d/%d',
                    $image['status'],
                    $image['width'],
                    $image['height'],
                    strlen((string) $bytes),
                    $image['size'],
                );
    }, maxDimension: 64);
};
function consumeSpeech(string $session, Signal $status, Signal $active): void
{
    Speech::next($session, static function ($event, $error) use ($session, $status, $active): void {
        if ($error !== null || $event === null || $event['type'] === 'end') {
            $active->value = null;
            $status->value =
                $error ?? $event['error'] ?? ($status->value === 'Listening' ? 'Finished' : $status->value);
            return;
        }
        if ($event['type'] === 'result') {
            $status->value = $event['text'];
        }
        consumeSpeech($session, $status, $active);
    });
}

$active = new Signal(null, key: false);
$listen = static function () use ($status, $active): void {
    if ($active->value !== null) {
        Speech::abort($active->value);
        return;
    }
    $status->value = 'Listening';
    Speech::recognize(static function ($session, $error) use ($status, $active): void {
        if ($error !== null) {
            $status->value = $error;
            return;
        }
        $active->value = $session;
        consumeSpeech($session, $status, $active);
    });
};
App::run(
    fn() => new Column(
        'root',
        [
            new Text('status', $status->value),
            new Button('pick', 'Picker', fn() => $run(Contacts::pick())),
            new Button('add', 'Contact', fn() => $run(Contacts::add('Surface Probe', '5550100'))),
            new Button('event', 'Event', fn() => $run(Calendar::add('Surface Meeting', $start, $start + 1800))),
            new Button('show', 'Agenda', fn() => $run(Calendar::show(timestamp: 1_907_755_200))),
            new Button('photo', 'Image', $pick),
            new Button('voice', $active->value === null ? 'Listen' : 'Cancel', $listen),
            new Text('services', implode("\n", $services->value)),
        ],
        spacing: 16,
        padding: 24,
    ),
);
