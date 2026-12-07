<?php

declare(strict_types=1);

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException('SurfacePHP dependencies are missing. Run composer install in the source checkout.');
}
require_once $autoload;
