<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2) . '/autoload.php';

use Surface\AdaptivePane;
use Surface\App;
use Surface\Button;
use Surface\Column;
use Surface\Node;
use Surface\Nsh;
use Surface\Signal;
use Surface\SystemWindow;
use Surface\Text;

$status = new Signal('Ready');
$secure = new Signal(false);
$dim = new Signal(false);
$detail = new Signal(false);
$report = static function ($value, ?string $error) use ($status): void {
    $status->set($error ?? 'Applied');
};

App::run(static function () use ($status, $secure, $dim, $detail, $report): Node {
    $screen = App::screen();
    if ($screen?->pictureInPicture) {
        return new Text('pip-status', 'Mini', class: 'text-xl');
    }
    $primary = new Column(
        'settings',
        [
            new Text('mode', $screen?->multiWindow ? 'Windowed' : 'Fullscreen'),
            new Nsh('status', 'Text', attributes: [
                'text' => $status->get(),
                'accessible' => true,
                'accessibilityRole' => 'text',
                'accessibilityLiveRegion' => 'polite',
                'accessibilityState' => ['busy' => false],
            ]),
            new Button('dim', $dim->get() ? 'Restore' : 'Dim', static function () use ($dim, $report): void {
                $next = !$dim->get();
                SystemWindow::brightness($next ? 0.3 : null, static function ($value, ?string $error) use (
                    $dim,
                    $next,
                    $report,
                ): void {
                    if ($error === null)
                        $dim->set($next);
                    $report($value, $error);
                });
            }),
            new Button('secure', $secure->get() ? 'Unlock' : 'Protect', static function () use (
                $secure,
                $report,
            ): void {
                $next = !$secure->get();
                SystemWindow::privacyShield($next, static function ($value, ?string $error) use (
                    $secure,
                    $next,
                    $report,
                ): void {
                    if ($error === null)
                        $secure->set($next);
                    $report($value, $error);
                });
            }),
            new Button('pip', 'Mini player', static fn() => SystemWindow::pictureInPicture(then: $report)),
            new Button('open', 'Details', static fn() => $detail->set(true)),
        ],
        padding: 12,
        spacing: 8,
    );
    $secondary = new Column(
        'details',
        [
            new Text('device', $screen?->tablet ? 'Tablet' : 'Display'),
            new Text('layout', $screen?->breakpoint() ?? 'Starting'),
            new Button('close', 'Back', static fn() => $detail->set(false)),
        ],
        padding: 12,
        spacing: 8,
    );
    return AdaptivePane::layout('panes', $primary, $secondary, $detail->get());
}, title: 'Window');
