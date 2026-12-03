<?php

declare(strict_types=1);

namespace Surface;

final readonly class Row extends Layout
{
    public function type(): string
    {
        return 'row';
    }
}
