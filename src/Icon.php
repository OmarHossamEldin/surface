<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

/**
 * A native vector icon defined by SVG path data in a square view box.
 */
final readonly class Icon extends Node
{
    /** @param array<string, string|bool|int|float|null> $data */
    public function __construct(
        string $id,
        private string $path,
        private int|float $size = 24,
        private int|float $viewBox = 24,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);
        if (
            trim($path) === ''
            || strlen($path) > 65_536
            || !is_finite($size)
            || $size <= 0
            || !is_finite($viewBox)
            || $viewBox <= 0
        ) {
            throw new InvalidArgumentException('Invalid icon path or dimensions.');
        }
    }

    public function type(): string
    {
        return 'icon';
    }

    public function props(): array
    {
        return ['path' => $this->path, 'size' => $this->size, 'viewBox' => $this->viewBox];
    }
}
