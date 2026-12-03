<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final readonly class Text extends Node
{
    public function __construct(string $id, private string $text, private int|float|null $fontSize = null)
    {
        parent::__construct($id);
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
        return ['text' => $this->text] + ($this->fontSize === null ? [] : ['fontSize' => $this->fontSize]);
    }
}
