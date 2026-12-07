<?php

declare(strict_types=1);

namespace Surface;

/** @template T of array|object|string|int|float|bool|null */
final class Signal
{
    /** @param T $value */
    public function __construct(
        public array|object|string|int|float|bool|null $value,
        string|false|null $key = null,
    ) {
        if ($key !== false) {
            ReloadState::register($this, $key);
        }
    }

    /** @return T */
    public function get(): array|object|string|int|float|bool|null
    {
        return $this->value;
    }

    /** @param T $value */
    public function set(array|object|string|int|float|bool|null $value): void
    {
        $this->value = $value;
    }
}
