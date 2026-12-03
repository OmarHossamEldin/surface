<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Surface\{App, Button, Column, Signal, Text};

$count = new Signal(0);

App::run(fn (): Column => new Column('counter', [
    new Text('count', "Count: {$count->value}"),
    new Button('increment', 'Increment', fn () => $count->value++),
], spacing: 8, padding: 16));
