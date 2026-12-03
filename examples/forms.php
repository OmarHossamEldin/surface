<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Surface\{App, Button, Checkbox, Column, Input, Row, Signal, Text};

$name = new Signal('');
$subscribed = new Signal(false);

App::run(fn (): Column => new Column('form', [
    new Text('heading', 'Your profile'),
    new Input('name', $name->get(), $name->set(...), placeholder: 'Your name'),
    new Checkbox('subscribe', 'Subscribe to updates', $subscribed->get(), $subscribed->set(...)),
    new Row('actions', [
        new Button('reset', 'Reset', function () use ($name, $subscribed): void {
            $name->set('');
            $subscribed->set(false);
        }),
        new Text('summary', sprintf('Hello %s! %s', $name->get() ?: 'friend', $subscribed->get() ? 'Subscribed.' : 'Not subscribed.')),
    ], spacing: 8),
], spacing: 12, padding: 16));
