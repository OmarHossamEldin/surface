<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__).'/autoload.php';

use Surface\{App, Button, Column, Nsh, NshClass, Signal, Text};

$status = new Signal('Waiting');

App::run(fn () => new Column('root', [
    new Text('heading', 'Native NSH drawing and classes', class: 'text-2xl font-semibold'),
    new Nsh('canvas', 'Canvas', attributes: ['commands' => [
        ['fillColor', '#155eef'],
        ['fillRect', 0, 0, 340, 72],
        ['fillColor', '#ffffff'],
        ['font', '600 20px sans-serif'],
        ['fillText', 'Native canvas', 20, 44],
    ]], class: 'h-20 w-full'),
    new Nsh('animated', 'View', attributes: [
        'animations' => ['opacity' => ['id' => 'fade', 'initial' => 1], 'motion' => 'card'],
    ], class: 'h-8 w-40 rounded-md bg-blue-600'),
    new Button('animate', 'Animate opacity', fn () => Nsh::call(
        'Animation.timing', ['fade', 0.3, 250, 'easeInOut'],
        then: fn ($value, $error) => $status->set($error ?? ($value ? 'Animation done' : 'Animation stopped')),
    )),
    new Button('motion', 'Play motion', fn () => Nsh::call(
        'Animation.motionPlay', ['card', 'fadeInUp'],
        then: fn ($value, $error) => $status->set($error ?? ($value ? 'Motion done' : 'Motion stopped')),
    )),
    new Button('create-class', 'Create native class', fn () => NshClass::create(
        'ToastManager', then: function (?NshClass $manager, ?string $error) use ($status): void {
            if ($error !== null) {
                $status->set($error);
                return;
            }
            $manager->call('push', ['notice', ['text' => 'Hello']], then: function ($value, $error) use ($manager, $status): void {
                if ($error !== null) {
                    $status->set($error);
                    $manager->dispose();
                    return;
                }
                $manager->call('len', then: function ($count, $error) use ($manager, $status): void {
                    $status->set($error ?? "Native class count: $count");
                    $manager->dispose();
                });
            });
        },
    )),
    new Text('status', $status->get()),
    new Button('exit', 'Leave app', fn () => Nsh::module('BackHandler', 'exitApp')),
], class: 'gap-4 p-6'), 'Surface Native', 800, 480);
