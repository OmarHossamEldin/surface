<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__).'/autoload.php';

use Surface\{App, Button, Column, Nsh, Signal, Text};

$status = new Signal('Waiting');
$editor = Nsh::componentRef('editor');

App::run(fn () => new Column('root', [
    new Text('heading', 'Native editor API', class: 'text-2xl font-semibold'),
    new Nsh('editor', 'Editor',
        attributes: ['defaultValue' => 'Original content', 'language' => 'php'],
        class: 'h-48 rounded-md border border-gray-500',
        componentRef: true,
    ),
    new Button('replace', 'Replace content', fn () => $editor->call(
        'setValue', ['Updated from PHP'],
        then: fn ($value, $error) => $status->set($error ?? 'Editor updated'),
    )),
    new Button('read', 'Read content', fn () => $editor->call(
        'value', then: fn ($value, $error) => $status->set($error ?? ('Read: '.$value)),
    )),
    new Text('status', $status->get()),
], class: 'gap-4 p-6'), 'Surface Editor', 800, 480);
