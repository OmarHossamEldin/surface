<?php

declare(strict_types=1);

namespace Surface;

/** @internal Determine whether a signal value can survive a runtime restart. */
final class ReloadSignalValue
{
    public static function supported(array|object|string|int|float|bool|null $value, int $depth = 0): bool
    {
        if ($depth > 32) {
            return false;
        }
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            return true;
        }
        if (is_float($value)) {
            return is_finite($value);
        }
        if (!is_array($value)) {
            return false;
        }
        foreach (array_keys($value) as $key) {
            if ($value[$key] !== null && !is_scalar($value[$key]) && !is_array($value[$key])) {
                return false;
            }
            if (!self::supported($value[$key], $depth + 1)) {
                return false;
            }
        }
        return true;
    }
}
