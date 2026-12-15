<?php

declare(strict_types=1);

require __DIR__ . '/cli.php';

stagePhpSdk($argv[1], $argv[2], ($argv[3] ?? '') === '--prebuilt');
