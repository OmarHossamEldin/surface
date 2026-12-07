<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final readonly class Image extends Node
{
    /** @param array<string, string|bool|int|float|null> $data */
    public function __construct(
        string $id,
        private string $path,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);
        if (trim($path) === '' || str_contains($path, "\0") || strlen($path) > 4096) {
            throw new InvalidArgumentException('Invalid image path.');
        }
    }

    public function type(): string
    {
        return 'image';
    }

    public function props(): array
    {
        return ['path' => $this->path];
    }
}
