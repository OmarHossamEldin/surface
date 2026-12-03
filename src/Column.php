<?php

declare(strict_types=1);

namespace Surface;

final readonly class Column extends Layout
{
    public function type(): string
    {
        return 'column';
    }
}
