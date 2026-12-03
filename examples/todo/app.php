<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2).'/autoload.php';

use Surface\{App, Button, Checkbox, Column, Input, Row, Signal, Storage, Text};

$storage = new Storage('surface-todo');
$tasks = new Signal($storage->exists('tasks.json') ? $storage->readJson('tasks.json') : []);
$draft = new Signal('');
$error = new Signal('');

$save = static function () use ($storage, $tasks, $error): void {
    try {
        $storage->writeJson('tasks.json', $tasks->get());
        $error->set('');
    } catch (RuntimeException|JsonException $exception) {
        $error->set($exception->getMessage());
    }
};

$add = static function () use ($tasks, $draft, $save): void {
    $title = trim($draft->get());
    if ($title === '') {
        return;
    }
    $items = $tasks->get();
    $items[bin2hex(random_bytes(8))] = ['title' => $title, 'done' => false];
    $tasks->set($items);
    $draft->set('');
    $save();
};

App::run(static function () use ($tasks, $draft, $error, $save, $add): Column {
    $rows = [];
    foreach ($tasks->get() as $id => $task) {
        $rows[] = new Row("row-$id", [
            new Checkbox("done-$id", $task['title'], $task['done'], static function (bool $done) use ($tasks, $id, $save): void {
                $items = $tasks->get();
                $items[$id]['done'] = $done;
                $tasks->set($items);
                $save();
            }),
            new Button("delete-$id", 'Delete', static function () use ($tasks, $id, $save): void {
                $items = $tasks->get();
                unset($items[$id]);
                $tasks->set($items);
                $save();
            }),
        ], spacing: 12);
    }

    $remaining = count(array_filter($tasks->get(), static fn (array $task): bool => !$task['done']));

    return new Column('todo', [
        new Text('title', 'Surface Todo'),
        new Text('remaining', "$remaining tasks remaining"),
        new Row('editor', [
            new Input('draft', $draft->get(), $draft->set(...), placeholder: 'New task'),
            new Button('add', 'Add', $add),
        ], spacing: 8),
        ...$rows,
        new Text('error', $error->get()),
    ], spacing: 12, padding: 24);
}, title: 'Surface Todo', width: 720, height: 600);
