<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload ? $autoload : dirname(__DIR__, levels: 3) . '/autoload.php';

use Surface\App;
use Surface\Button;
use Surface\Checkbox;
use Surface\Column;
use Surface\Input;
use Surface\Row;
use Surface\Text;

$value = 'a';
$checked = false;
$clicked = false;
App::run(
    function () use (&$value, &$checked, &$clicked) {
        return new Column(
            'root',
            [
                new Row(
                    'resize-row',
                    [
                        new Column('both', [], class: 'resize overflow-hidden w-24 h-16 bg-red-500 shrink-0'),
                        new Column('horizontal', [], class: 'resize-x overflow-hidden w-24 h-16 bg-green-500 shrink-0'),
                        new Column('vertical', [], class: 'resize-y overflow-hidden w-24 h-16 bg-blue-500 shrink-0'),
                        new Column('none', [], class: 'resize-none overflow-hidden w-24 h-16 bg-yellow-500 shrink-0'),
                    ],
                    class: 'gap-4 items-start',
                ),
                new Row(
                    'content-row',
                    [
                        new Input(
                            'content',
                            $value,
                            function ($next) use (&$value) {
                                $value = $next;
                            },
                            class: 'field-sizing-content',
                        ),
                        new Text('content-marker', 'ContentMarker', class: 'text-black'),
                    ],
                    class: 'items-center gap-4',
                ),
                new Row(
                    'fixed-row',
                    [
                        new Input('fixed', $value, static function () {}, class: 'field-sizing-fixed'),
                        new Text('fixed-marker', 'FixedMarker', class: 'text-black'),
                    ],
                    class: 'items-center gap-4',
                ),
                new Row(
                    'appearance-row',
                    [
                        new Button(
                            'bare',
                            $clicked ? 'Clicked' : 'BareButton',
                            function () use (&$clicked) {
                                $clicked = true;
                            },
                            class: 'appearance-none text-black',
                        ),
                        new Button(
                            'normal',
                            'NormalButton',
                            static function () {},
                            class: 'appearance-auto text-black',
                        ),
                        new Checkbox(
                            'check',
                            $checked ? 'Checked' : 'BareCheck',
                            $checked,
                            function ($next) use (&$checked) {
                                $checked = $next;
                            },
                            class: 'appearance-none text-black',
                        ),
                        new Input(
                            'bare-input',
                            '',
                            static function () {},
                            'BareInput',
                            'appearance-none placeholder-black',
                        ),
                    ],
                    class: 'gap-4 items-center',
                ),
            ],
            class: 'p-8 gap-8 bg-white',
        );
    },
    'Control sizing',
    800,
    500,
);
