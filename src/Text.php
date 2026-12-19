<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final readonly class Text extends Node
{
    /** @param array<string, string|bool|int|float|null> $data */
    public function __construct(
        string $id,
        private string $text,
        private int|float|null $fontSize = null,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);
        if ($fontSize !== null && (!is_finite($fontSize) || $fontSize <= 0)) {
            throw new InvalidArgumentException('Font size must be finite and positive.');
        }
    }

    public function type(): string
    {
        return 'text';
    }

    public function props(): array
    {
        return (
            $this->fontSize === null ? ['text' => $this->text] : ['text' => $this->text, 'fontSize' => $this->fontSize]
        );
    }
}
