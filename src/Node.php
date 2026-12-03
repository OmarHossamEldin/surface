<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

abstract readonly class Node
{
    public function __construct(public string $id)
    {
        if ($id === '' || trim($id) !== $id) {
            throw new InvalidArgumentException('Node IDs must be non-empty and have no surrounding whitespace.');
        }
    }

    abstract public function type(): string;

    /** @return array<string, string|bool|int|float> */
    abstract public function props(): array;

    /** @return list<Node> */
    public function children(): array
    {
        return [];
    }

    public function handle(string $event, mixed $value): void
    {
        throw new InvalidArgumentException("Unsupported event '$event' for node '{$this->id}'.");
    }
}
