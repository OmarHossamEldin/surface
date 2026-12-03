<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2).'/autoload.php';

use Surface\{App, Button, Column, Navigator, Progress, Signal, Slider, Spacer, Text};

$navigator = new Navigator();
$volume = new Signal(35);

App::run(fn () => $navigator->current() === '/settings'
    ? new Column('settings', [
        new Text('heading', 'Settings', fontSize: 24),
        new Text('label', 'Volume: '.round($volume->get()).'%'),
        new Slider('volume', $volume->get(), $volume->set(...)),
        new Progress('level', $volume->get()),
        new Spacer('space', 12),
        new Button('back', 'Back', $navigator->pop(...)),
    ], spacing: 12, padding: 24)
    : new Column('home', [
        new Text('heading', 'Surface Controls', fontSize: 24),
        new Button('settings', 'Open settings', fn () => $navigator->push('/settings')),
        new Button('unavailable', 'Unavailable', static fn () => null, disabled: true),
    ], spacing: 12, padding: 24));
