<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2).'/autoload.php';
require __DIR__.'/vendor/autoload.php';

use Surface\{App, Column, Text};
use Surface\Device\Device;

$info = Device::info();

App::run(new Column('device', [
    new Text('title', 'Device plugin', fontSize: 24),
    new Text('platform', 'Platform: '.$info['platform']),
    new Text('architecture', 'Architecture: '.$info['architecture']),
    new Text('family', 'Family: '.$info['family']),
], spacing: 12, padding: 24), title: 'Surface Device', width: 720, height: 480);
