<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

abstract readonly class Layout extends Node
{
    /** @param list<Node> $children */
    public function __construct(
        string $id,
        private array $children = [],
        private int|float $spacing = 0,
        private int|float $padding = 0,
    ) {
        parent::__construct($id);

        if (!array_is_list($children)) {
            throw new InvalidArgumentException('Layout children must be a list of nodes.');
        }
        foreach ($children as $child) {
            if (!$child instanceof Node) {
                throw new InvalidArgumentException('Layout children must be nodes.');
            }
        }
        foreach ([$spacing, $padding] as $dimension) {
            if (!is_finite($dimension) || $dimension < 0) {
                throw new InvalidArgumentException('Layout spacing and padding must be finite and non-negative.');
            }
        }
    }

    public function props(): array
    {
        return ['spacing' => $this->spacing, 'padding' => $this->padding];
    }

    public function children(): array
    {
        return $this->children;
    }
}
