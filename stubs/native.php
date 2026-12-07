<?php

declare(strict_types=1);

// Static-analysis signatures matching runtime/php_bridge.c. Never loaded
// by applications; the embedded Zend Engine registers these functions.
function surface_native_call(string $plugin, string $operation, string $payload): string
{
    throw new LogicException('Native host stub');
}

function surface_native_prepare(string $plugin): string
{
    throw new LogicException('Native host stub');
}
