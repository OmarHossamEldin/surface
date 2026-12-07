<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final readonly class Spacer extends Node
{
    /** @param array<string, string|bool|int|float|null> $data */
    public function __construct(
        string $id,
        private int|float $size = 0,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);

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
