<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

final readonly class Slider extends Node
{
    /**
     * @param Closure(int|float): void $onChange
     * @param array<string, string|bool|int|float|null> $data
     */
    public function __construct(
        string $id,
        private int|float $value,
        private Closure $onChange,
        private int|float $min = 0,
        private int|float $max = 100,
        private int|float $step = 1,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);

        if (
            !is_finite($min)
            || !is_finite($max)
            || $min >= $max
            || !is_finite($value)
            || $value < $min
            || $value > $max
            || !is_finite($step)
            || $step <= 0
        ) {
            throw new InvalidArgumentException(
                'Slider requires a finite value within an increasing range and a positive finite step.',
            );
        }
    }

    public function type(): string
    {
        return 'slider';
    }

    public function props(): array
    {
        return ['value' => $this->value, 'min' => $this->min, 'max' => $this->max, 'step' => $this->step];
    }

    public function handle(string $event, array|\stdClass|string|int|float|bool|null $value): void
    {
        if (
            $event !== 'change'
            || !is_int($value) && !is_float($value)
            || !is_finite($value)
            || $value < $this->min
            || $value > $this->max
        ) {
            throw new InvalidArgumentException(
                "Node '{$this->id}' expects a change event with a finite number within its range.",
            );
        }

        ($this->onChange)($value);
    }
}
