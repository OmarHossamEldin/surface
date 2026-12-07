<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

final readonly class Input extends Node
{
    /**
     * @param Closure(string): void $onChange
     * @param array<string, string|bool|int|float|null> $data
     */
    public function __construct(
        string $id,
        private string $value,
        private Closure $onChange,
        private string $placeholder = '',
        string $class = '',
        array $data = [],
        private bool $masked = false,
    ) {
        parent::__construct($id, $class, $data);
    }

    public function type(): string
    {
        return 'input';
    }

    public function props(): array
    {
        return (
            ['value' => $this->value, 'placeholder' => $this->placeholder] + ($this->masked ? ['masked' => true] : [])
        );
    }

    public function handle(string $event, array|\stdClass|string|int|float|bool|null $value): void
    {
        if ($event !== 'change' || !is_string($value)) {
            throw new InvalidArgumentException("Node '{$this->id}' expects a change event with a string value.");
        }

        ($this->onChange)($value);
    }
}
