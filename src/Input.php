<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

final readonly class Input extends Node
{
    public function __construct(
        string $id,
        private string $value,
        private Closure $onChange,
        private string $placeholder = '',
    ) {
        parent::__construct($id);
    }

    public function type(): string
    {
        return 'input';
    }

    public function props(): array
    {
        return ['value' => $this->value, 'placeholder' => $this->placeholder];
    }

    public function handle(string $event, mixed $value): void
    {
        if ($event !== 'change' || !is_string($value)) {
            throw new InvalidArgumentException("Node '{$this->id}' expects a change event with a string value.");
        }

        ($this->onChange)($value);
    }
}
