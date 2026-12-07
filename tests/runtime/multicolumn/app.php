<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload ? $autoload : dirname(__DIR__, levels: 3) . '/autoload.php';

use Surface\App;
use Surface\Column;
use Surface\Text;

function card(string $label, string $class = ''): Column
{
    return new Column(
        strtolower($label),
        [
            new Text(strtolower($label) . '-label', $label, 24, class: 'text-black'),
        ],
        class: 'h-12 bg-white ' . $class,
    );
}

App::run(
    new Column(
        'root',
        [
            new Column(
                'count',
                [
                    card('Alpha'),
                    card('Bravo'),
                    card('Charlie'),
                    card('Delta'),
                ],
                class: 'columns-2 gap-4 w-[800px]',
            ),
            new Column(
                'named',
                [
                    card('Echo'),
                    card('Foxtrot', class: 'break-before-column break-after-avoid-column'),
                    card('Golf', class: 'break-inside-avoid-column'),
                    card('Hotel'),
                ],
                class: 'columns-sm gap-4 w-[800px]',
            ),
        ],
        class: 'bg-white p-8 gap-8',
    ),
    'Multicolumn',
    900,
    480,
);
