<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

final readonly class Checkbox extends Node
{
    /**
     * @param Closure(bool): void $onChange
     * @param array<string, string|bool|int|float|null> $data
     */
    public function __construct(
        string $id,
        private string $text,
        private bool $value,
        private Closure $onChange,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);
    }

    public function type(): string
    {
        return 'checkbox';
    }

    public function props(): array
    {
        return ['text' => $this->text, 'value' => $this->value];
    }

    public function handle(string $event, array|\stdClass|string|int|float|bool|null $value): void
    {
        if ($event !== 'change' || !is_bool($value)) {
            throw new InvalidArgumentException("Node '{$this->id}' expects a change event with a boolean value.");
        }

        ($this->onChange)($value);
    }
}
