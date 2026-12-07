<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;
use JsonException;

/** @internal Validate upstream NSH component definitions at the PHP boundary. */
final class NshDefinition
{
    private const RESERVED_ATTRIBUTES = ['class', 'component', 'children'];

    public static function validateBindings(array $handlers, array $slots, array $renderers, array $attributes): void
    {
        foreach (array_keys($handlers) as $event) {
            if (
                !is_string($event)
                || trim($event) === ''
                || trim($event) !== $event
                || str_contains($event, "\0")
                || !$handlers[$event] instanceof Closure
            ) {
                throw new InvalidArgumentException(
                    'NSH handlers must be keyed by a non-empty NSH event name with a Closure handler.',
                );
            }
        }
        foreach (array_keys($slots) as $name) {
            if (
                !is_string($name)
                || trim($name) === ''
                || trim($name) !== $name
                || str_contains($name, "\0")
                || !$slots[$name] instanceof Node
            ) {
                throw new InvalidArgumentException(
                    'NSH slots must be keyed by a non-empty slot name and contain a node.',
                );
            }
        }
        foreach (array_keys($renderers) as $name) {
            if (
                !is_string($name)
                || !preg_match('/\Arender[A-Z][A-Za-z0-9]*\z/', $name)
                || !$renderers[$name] instanceof Closure
                || array_key_exists($name, $attributes)
            ) {
                throw new InvalidArgumentException('NSH renderers must be named render props with Closure values.');
            }
        }
    }

    /** @param array<array-key, array|\stdClass|string|int|float|bool|null> $attributes */
    public static function validateAttributes(array $attributes): void
    {
        if ($attributes !== [] && array_is_list($attributes)) {
            throw new InvalidArgumentException('NSH attributes must be a JSON object, not a list.');
        }
        foreach ($attributes as $key => $value) {
            if (!is_string($key) || $key === '') {
                throw new InvalidArgumentException('NSH attribute names must be non-empty strings.');
            }
            if (in_array($key, self::RESERVED_ATTRIBUTES, strict: true)) {
                throw new InvalidArgumentException(
                    "NSH attribute '{$key}' is reserved; use the Node property instead.",
                );
            }
        }
        try {
            json_encode($attributes, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException(
                'NSH attributes must be JSON-encodable (finite numbers, valid UTF-8, no resources).',
                previous: $error,
            );
        }
        Json::value($attributes, 'attributes');
    }
}
