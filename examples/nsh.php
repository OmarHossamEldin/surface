<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__).'/autoload.php';

use Surface\{App, Button, Column, Nsh, Signal, Text};

// Generic NSH component node: render any upstream NSH component without a
// dedicated SurfacePHP wrapper. `component` is the exact upstream NSH export
// name; `attributes` is a JSON object of NSH props forwarded verbatim; `class`
// is a standard Surface\Node property resolved as NSH Tailwind classes;
// `children` are regular SurfacePHP nodes; `handlers` are keyed by NSH event
// name and receive the event JSON value.
$status = new Signal('Waiting for an NSH event');
$presses = new Signal(0);
$renderedPresses = new Signal(0);

App::run(fn () => new Column('root', [
    new Text('heading', 'NSH component from PHP', class: 'text-2xl font-semibold'),
    new Nsh(
        'button',
        'Button',
        attributes: ['accessibilityLabel' => 'Native button'],
        children: [new Text('button-label', 'Native button')],
        class: 'rounded-md bg-blue-600 px-4 py-2 text-white',
        handlers: ['press' => function () use ($presses, $status): void {
            $presses->set($presses->get() + 1);
            $status->set('Pressed: '.$presses->get());
        }],
    ),
    new Nsh(
        'platform-info',
        'Button',
        children: [new Text('platform-info-label', 'Platform info')],
        class: 'rounded-md bg-blue-600 px-4 py-2 text-white',
        handlers: ['press' => fn () => Nsh::call('Platform.info', then: fn (mixed $value, ?string $error) =>
            $status->set($error ?? 'Platform: '.$value['os']))],
    ),
    new Nsh(
        'scroll',
        'Scroll',
        children: [
            new Text('scroll-content', 'Scrollable NSH content'),
            new Nsh('code', 'TextView',
                attributes: ['markdown' => "```text\nPHP renderer\n```"],
                renderers: [
                    'renderCodeBlock' => fn ($code) => new Button(
                        'rendered-action', 'Rendered '.$renderedPresses->get(),
                        fn () => $renderedPresses->set($renderedPresses->get() + 1),
                    ),
                ],
            ),
        ],
        class: 'h-32 w-full',
    ),
    new Nsh(
        'measure-button',
        'Button',
        children: [new Text('measure-label', 'Measure native button')],
        class: 'rounded-md bg-blue-600 px-4 py-2 text-white',
        handlers: ['press' => fn () => Nsh::ref('button')->measure(
            fn (mixed $value, ?string $error) => $status->set(
                $error ?? ('Button width: '.round($value['bounds']['size']['width'] ?? 0).' pt')
            )
        )],
    ),
    new Text('status', $status->get()),
], class: 'gap-4 p-6'), 'Surface NSH', 800, 480);
