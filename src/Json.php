<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;
use JsonException;
use stdClass;

/** @internal Validate dynamically decoded values before passing them into the SDK. */
final class Json
{
    public static function assertList(array $values, string $message): void
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException($message);
        }
    }

    public static function decode(string $json, bool $associative = true): array|stdClass|string|int|float|bool|null
    {
        try {
            return self::value(json_decode($json, $associative, flags: JSON_THROW_ON_ERROR));
        } catch (InvalidArgumentException $error) {
            throw new JsonException('Invalid decoded JSON value.', previous: $error);
        }
    }

    /**
     * @return array<array-key, array|stdClass|string|int|float|bool|null>
     */
    public static function items(array $values): array
    {
        $result = [];
        foreach (array_keys($values) as $key) {
            $result[$key] = self::value($values[$key]);
        }
        return $result;
    }

    /**
     * The untrusted PHP/JSON boundary. The returned value is recursively
     * checked before it reaches a typed native event or request.
     */
    public static function value(
        mixed $value,
        string $path = 'value',
        int $depth = 0,
    ): array|stdClass|string|int|float|bool|null {
        if ($depth > 512) {
            throw new InvalidArgumentException("JSON value '{$path}' exceeds the nesting limit.");
        }
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            return $value;
        }
        if (is_float($value) && is_finite($value)) {
            return $value;
        }
        if (is_array($value)) {
            foreach (array_keys($value) as $key) {
                self::value($value[$key], $path . '.' . $key, $depth + 1);
            }
            return $value;
        }
        if ($value instanceof Path2D) {
            return self::value($value->jsonSerialize(), $path, $depth + 1);
        }
        if ($value instanceof stdClass) {
            $properties = get_object_vars($value);
            foreach (array_keys($properties) as $key) {
                self::value($properties[$key], $path . '.' . $key, $depth + 1);
            }
            return $value;
        }
        throw new InvalidArgumentException("Invalid JSON value at '{$path}'.");
    }
}
