<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2) . '/autoload.php';

use Surface\App;
use Surface\Button;
use Surface\Column;
use Surface\Input;
use Surface\Screen;
use Surface\Signal;
use Surface\Text;

$count = new Signal(0);
$draft = new Signal('');
$awake = new Signal(false);
$immersive = new Signal(false);
$error = new Signal('');

App::run(
    static function () use ($count, $draft, $awake, $immersive, $error): Column {
        $screen = App::screen();
        $layout = $screen?->breakpoint() ?? 'Starting';
        $orientation = $screen?->landscape() ? 'Landscape' : 'Portrait';
        $fold = $screen?->foldingFeatures[0] ?? null;
        $feature = $fold === null ? '' : " {$fold->type} {$fold->state}";
        return new Column(
            'home',
            [
                new Text('title', "SurfacePHP - {$layout}{$feature}"),
                new Text('orientation', $orientation . (($screen?->keyboardHeight ?? 0) > 0 ? ' Typing' : '')),
                new Text('count', "Count: {$count->value}"),
                new Button('increment', 'Increment', static fn() => $count->value++),
                new Input(
                    'name',
                    $draft->get(),
                    static fn(string $text) => $draft->set($text),
                    placeholder: 'Type here',
                ),
                new Button('dismiss', 'Hide keyboard', static fn() => Screen::dismissKeyboard()),
                new Button('awake', $awake->get() ? 'Allow sleep' : 'Keep awake', static function () use (
                    $awake,
                    $error,
                ): void {
                    $enabled = !$awake->get();
                    Screen::keepAwake($enabled, static function ($value, ?string $message) use (
                        $enabled,
                        $awake,
                        $error,
                    ): void {
                        $error->set($message ?? '');
                        if ($message === null) {
                            $awake->set($enabled);
                        }
                    });
                }),
                new Button('bars', $immersive->get() ? 'Restore bars' : 'Immersive', static function () use (
                    $immersive,
                    $error,
                ): void {
                    $enabled = !$immersive->get();
                    Screen::immersive($enabled, static function ($value, ?string $message) use (
                        $enabled,
                        $immersive,
                        $error,
                    ): void {
                        $error->set($message ?? '');
                        if ($message === null) {
                            $immersive->set($enabled);
                        }
                    });
                }),
                new Text('error', $error->get()),
            ],
            spacing: 8,
            padding: 16,
        );
    },
    title: 'Adaptive UI',
    avoidKeyboard: true,
    autoScale: true,
);
