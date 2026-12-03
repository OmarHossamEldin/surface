<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final readonly class Progress extends Node
{
    public function __construct(
        string $id,
        private int|float $value,
        private int|float $min = 0,
        private int|float $max = 100,
    ) {
        parent::__construct($id);

        if (!is_finite($min) || !is_finite($max) || $min >= $max ||
            !is_finite($value) || $value < $min || $value > $max) {
            throw new InvalidArgumentException('Progress requires a finite value within an increasing range.');
        }
    }

    public function type(): string
    {
        return 'progress';
    }

    public function props(): array
    {
        return ['value' => $this->value, 'min' => $this->min, 'max' => $this->max];
    }
}
