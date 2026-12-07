<?php

declare(strict_types=1);

namespace Surface;

use RuntimeException;

final class NativePluginException extends RuntimeException
{
    public function __construct(
        public readonly string $plugin,
        public readonly string $operation,
        public readonly string $reason,
    ) {
        parent::__construct("Native plugin '{$plugin}' operation '{$operation}' failed: {$reason}");
    }
}
