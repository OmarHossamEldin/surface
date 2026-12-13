<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');

use Surface\App;
use Surface\Button;
use Surface\Column;
use Surface\Hybrid;
use Surface\Navigator;
use Surface\Text;

$navigation = new Navigator();
$back = static fn() => $navigation->pop();

App::run(static function () use ($navigation, $back): Column {
    if ($navigation->current() === '/website') {
        return new Column(
            'website',
            [
                new Button('back', 'Back', $back),
                Hybrid::view('page', '/welcome', actions: ['home' => $back]),
            ],
            class: 'flex-1 w-full',
        );
    }
    return new Column(
        'home',
        [
            new Text('heading', 'Native screen', fontSize: 24),
            new Button('open', 'Open website', static fn() => $navigation->push('/website')),
        ],
        spacing: 12,
        padding: 24,
    );
}, title: 'Surface Hybrid');
