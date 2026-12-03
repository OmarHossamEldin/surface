<?php

declare(strict_types=1);

namespace Surface;

/** @template T */
final class Signal
{
    /** @param T $value */
    public function __construct(public mixed $value) {}

    /** @return T */
    public function get(): mixed
    {
        return $this->value;
    }

    /** @param T $value */
    public function set(mixed $value): void
    {
        $this->value = $value;
    }
}
