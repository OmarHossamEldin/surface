<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2).'/autoload.php';
require __DIR__.'/vendor/autoload.php';

use Surface\{App, Button, Column, Row, Signal, Text};
use Surface\Biometrics\Biometrics;
use Surface\Camera\Camera;
use Surface\Clipboard\Clipboard;
use Surface\Files\Files;
use Surface\Haptics\Haptics;
use Surface\Location\Location;
use Surface\Network\Network;
use Surface\Notifications\Notifications;
use Surface\Permissions\Permissions;
use Surface\SecureStorage\SecureStorage;
use Surface\Share\Share;

$status = new Signal('Choose a capability');
$details = new Signal([]);
$busy = new Signal([]);
$active = new Signal('');
$run = static function (string $id, Closure $operation, string $message) use ($status, $details, $busy, $active): void {
    if (isset($busy->get()[$id])) {
        return;
    }
    $busy->set($busy->get() + [$id => true]);
    $active->set($id);
    $status->set('Waiting...');
    $details->set([]);
    $finish = static function (string $message, array $lines = []) use ($id, $active, $status, $details, $busy): void {
        $pending = $busy->get();
        unset($pending[$id]);
        $busy->set($pending);
        if ($active->get() === $id) {
            $status->set($message);
            $details->set($lines);
        }
    };
    $failed = static function (Throwable $error) use ($finish, $message): void {
        $reason = $error instanceof \Surface\NativePluginException ? $error->reason : $error->getMessage();
        $finish($message === 'Authenticated' ? 'Authentication failed: '.$reason : $reason);
    };
    try {
        $operation()->then(
            static function (mixed $value) use ($finish, $message): void {
                if ($value === false || $value === null) {
                    $finish($message === 'Authenticated' ? 'Authentication cancelled' : 'Cancelled or declined');
                    return;
                }
                $lines = [];
                if (is_array($value)) {
                    foreach ($value as $key => $field) {
                        if ($key !== 'base64') {
                            $lines[] = "$key: ".(is_string($field) ? $field : json_encode($field, JSON_UNESCAPED_UNICODE));
                        }
                    }
                } elseif (is_string($value)) {
                    $lines[] = $value;
                }
                $finish($message, $lines);
            },
            $failed,
        );
    } catch (Throwable $error) {
        $failed($error);
    }
};

$actions = [
    ['camera', 'Camera', Camera::capture(...), 'Photo saved'],
    ['biometrics', 'Biometrics', Biometrics::authenticate(...), 'Authenticated'],
    ['clipboard', 'Copy text', static fn () => Clipboard::writeText('SurfacePHP'), 'Copied'],
    ['haptics', 'Vibrate', Haptics::vibrate(...), 'Vibration requested'],
    ['share', 'Share', static fn () => Share::text('SurfacePHP'), 'Share opened'],
    ['notifications', 'Notification', static fn () => Notifications::show('SurfacePHP', 'Local notification'), 'Notification posted'],
    ['location', 'Location', Location::current(...), 'Location received'],
    ['files', 'Pick file', Files::pick(...), 'File selected'],
    ['network', 'Network', Network::status(...), 'Network status received'],
    ['secure', 'Secure storage', static fn () => SecureStorage::set('surface-example', 'hello'), 'Saved securely'],
    ['permissions', 'Permissions', static fn () => Permissions::status('android.permission.POST_NOTIFICATIONS'), 'Permission status received'],
];

App::run(static function () use ($status, $details, $busy, $run, $actions): Column {
    $buttons = array_map(
        static fn (array $action): Button => new Button(
            $action[0],
            $action[1].(isset($busy->get()[$action[0]]) ? ' (waiting...)' : ''),
            static fn () => $run($action[0], $action[2], $action[3]),
            disabled: isset($busy->get()[$action[0]]),
        ),
        $actions,
    );
    $rows = [];
    foreach (array_chunk($buttons, 2) as $index => $pair) {
        $rows[] = new Row("row-$index", $pair, spacing: 8);
    }
    return new Column('plugins', [
        new Text('title', 'SurfacePHP Plugins', fontSize: 24),
        new Text('status', $status->get()),
        ...$rows,
        ...array_map(static fn (int $index, string $line): Text => new Text("detail-$index", $line), array_keys($details->get()), $details->get()),
    ], spacing: 12, padding: 16);
}, title: 'Surface Plugins');
