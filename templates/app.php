<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: throw new RuntimeException('Run this application with SurfacePHP.');

if (is_file(__DIR__.'/vendor/autoload.php')) {
    require __DIR__.'/vendor/autoload.php';
}

use Surface\{App, Button, Column, Signal, Text};

$count = new Signal(0);

App::run(fn () => new Column('home', [
    new Text('title', 'Hello, SurfacePHP!'),
    new Text('count', "Count: {$count->value}"),
    new Button('increment', 'Increment', fn () => $count->value++),
], spacing: 12, padding: 24), title: 'My Surface App', width: 720, height: 480);
