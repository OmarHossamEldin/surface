<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload ? $autoload : dirname(__DIR__, levels: 3) . '/autoload.php';

use Surface\App;
use Surface\Column;
use Surface\Nsh;
use Surface\NshClass;
use Surface\Screen;
use Surface\Signal;
use Surface\SystemWindow;
use Surface\Text;

$status = new Signal('Starting native smoke test');
$save = static function (array $result) use ($status): void {
    $status->set($result['ok'] ? 'Native smoke passed' : $result['error']);
    file_put_contents(
        getenv('SURFACE_DATA_DIR') . '/surface-native-smoke.json',
        json_encode($result, JSON_THROW_ON_ERROR),
    );
};
$finish = static function (array $result) use ($save): void {
    if (($result['platform'] ?? null) !== 'ios') {
        $save($result);
        return;
    }
    $screen = App::screen();
    if ($screen === null || $screen->safeArea['top'] <= 0 || $screen->availableHeight() <= 0) {
        $save(['ok' => false, 'error' => 'Missing iPhone safe area', 'screen' => $screen]);
        return;
    }
    $result['safeArea'] = $screen->safeArea;
    $pending = 6;
    $errors = [];
    $complete = static function ($value, ?string $error) use (&$pending, &$errors, $result, $save): void {
        if ($error !== null) {
            $errors[] = $error;
        }
        if (--$pending === 0) {
            $save($errors === [] ? $result : ['ok' => false, 'error' => implode('; ', $errors)]);
        }
    };
    Screen::keepAwake(true, static function ($value, ?string $error) use ($complete): void {
        $complete($value, $error);
        Screen::keepAwake(false, $complete);
    });
    SystemWindow::privacyShield(true, static function ($value, ?string $error) use ($complete): void {
        $complete($value, $error);
        SystemWindow::privacyShield(false, $complete);
    });
    SystemWindow::brightness(0.5, static function ($value, ?string $error) use ($complete): void {
        $complete($value, $error);
        SystemWindow::brightness(null, $complete);
    });
};

App::run(
    fn() => new Column(
        'root',
        [
            new Text('status', $status->get()),
            new Nsh(
                'canvas',
                'Canvas',
                attributes: [
                    'commands' => [
                        ['fillColor', '#155eef'],
                        ['fillRect', 0, 0, 200, 50],
                    ],
                ],
                class: 'h-16 w-60',
            ),
            new Nsh(
                'animated',
                'View',
                attributes: [
                    'animations' => ['opacity' => ['id' => 'smoke-fade', 'initial' => 1]],
                ],
                class: 'h-12 w-40 bg-green-500',
            ),
        ],
        class: 'gap-4 p-6',
    ),
    'Surface Native Smoke',
    600,
    360,
);
App::screen();

Nsh::module('Os', 'platform', then: function ($platform, $error) use ($finish): void {
    if ($error !== null) {
        $finish(['ok' => false, 'error' => $error]);
        return;
    }
    NshClass::create('ToastManager', then: function ($manager, $error) use ($finish, $platform): void {
        if ($error !== null) {
            $finish(['ok' => false, 'error' => $error]);
            return;
        }
        $manager->call('push', ['smoke', ['text' => 'Hello']], then: function ($value, $error) use (
            $manager,
            $finish,
            $platform,
        ): void {
            if ($error !== null) {
                $finish(['ok' => false, 'error' => $error]);
                return;
            }
            $manager->call('len', then: function ($count, $error) use ($manager, $finish, $platform): void {
                if ($error !== null || $count !== 1) {
                    $finish(['ok' => false, 'error' => $error ?? 'Invalid native class result']);
                    return;
                }
                $manager->dispose();
                Nsh::call('Animation.timing', ['smoke-fade', 0.5, 200, 'linear'], then: function ($done, $error) use (
                    $finish,
                    $platform,
                    $count,
                ): void {
                    $finish(
                        $done === true && $error === null
                            ? ['ok' => true, 'platform' => $platform, 'classCount' => $count, 'animation' => true]
                            : ['ok' => false, 'error' => $error ?? 'Animation did not complete'],
                    );
                });
            });
        });
    });
});
