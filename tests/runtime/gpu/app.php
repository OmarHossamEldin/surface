<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload ? $autoload : dirname(__DIR__, levels: 3) . '/autoload.php';

use Surface\App;
use Surface\Button;
use Surface\Column;
use Surface\Nsh;
use Surface\Signal;
use Surface\Text;

$level = new Signal(0);
$reported = new Signal('Waiting');
$animated = new Signal(false);

App::run(
    fn() => new Column(
        'root',
        [
            new Nsh(
                'gpu',
                'GpuView',
                attributes: [
                    'renderer' => 'surface/gpu-probe',
                    'props' => ['level' => $level->get()],
                ],
                class: 'w-60 h-16',
                handlers: [
                    'native' => fn($event) => $reported->set($event['name'] . ' ' . $event['data']),
                ],
            ),
            new Nsh(
                'animated-gpu',
                'GpuView',
                attributes: [
                    'renderer' => 'surface/gpu-probe',
                    'animations' => ['translateX' => ['id' => 'gpu-level', 'initial' => 0]],
                    'props' => ['level' => ['animation' => 'gpu-level']],
                ],
                class: 'w-60 h-16',
            ),
            new Nsh(
                'shader',
                'ShaderView',
                attributes: [
                    'source' => 'struct Uniforms { level: f32, }
            fn shade(uv: vec2f) -> vec4f {
                return vec4f(uniforms.level, 0.0, 1.0, 1.0);
            }',
                    'uniforms' => ['level' => ['animation' => 'gpu-level']],
                    'paused' => true,
                ],
                class: 'w-60 h-16',
            ),
            new Button('change', 'Change GPU', fn() => $level->set(1)),
            new Button('animate', 'Animate GPU', fn() => Nsh::call(
                'Animation.timing',
                ['gpu-level', 1, 180, 'linear'],
                fn($done, $error) => $animated->set($done === true && $error === null),
            )),
            new Text('report', $reported->get()),
            new Text('animation-result', $animated->get() ? 'Animation complete' : 'Ready'),
        ],
        class: 'gap-3 p-6',
    ),
    'Surface GPU Probe',
    640,
    460,
);
