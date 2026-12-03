<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final readonly class Spacer extends Node
{
    public function __construct(string $id, private int|float $size = 0)
    {
        parent::__construct($id);

        if (!is_finite($size) || $size < 0) {
            throw new InvalidArgumentException('Spacer size must be finite and non-negative.');
        }
    }

    public function type(): string
    {
        return 'spacer';
    }

    public function props(): array
    {
        return ['size' => $this->size];
    }
}
