<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload === false ? dirname(__DIR__, levels: 3) . '/autoload.php' : $autoload;

use Surface\Button;
use Surface\Column;
use Surface\Input;
use Surface\Row;
use Surface\Signal;
use Surface\Text;

$wide = new Signal(false);
$value = new Signal('');
Surface\App::run(
    fn() => new Column(
        'root',
        [
            new Row(
                'controls',
                [
                    new Button(
                        'resize',
                        'Resize',
                        static fn() => $wide->set(!$wide->get()),
                        class: 'h-12 bg-red-500 items-center justify-center ' . ($wide->get() ? 'w-48' : 'w-24'),
                    ),
                    new Input('field', $value->get(), $value->set(...), class: 'h-12 w-40 bg-blue-500'),
                    new Column('fill', [], class: 'flex-1 h-12 bg-green-500'),
                ],
                class: 'w-full gap-4',
            ),
            new Text('echo', $value->get(), class: 'text-white'),
        ],
        class: 'w-full p-8 gap-4 bg-black',
    ),
    'Control sizing',
    800,
    500,
);
