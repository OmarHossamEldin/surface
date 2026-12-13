<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

abstract readonly class Node
{
    /** @var array<string, string> Native data attributes, without the data- prefix. */
    public array $data;

    /** @param array<string, string|bool|int|float|null> $data */
    public function __construct(
        public string $id,
        public string $class = '',
        array $data = [],
    ) {
        if ($id === '' || trim($id) !== $id || str_contains($id, "\0")) {
            throw new InvalidArgumentException('Node IDs must be non-empty and have no surrounding whitespace.');
        }
        $this->data = self::normalizeData($data);
    }

    /** @return array<string, string> */
    private static function normalizeData(array $data): array
    {
        $attributes = [];
        foreach (array_keys($data) as $key) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_-]*$/D', $key)) {
                throw new InvalidArgumentException(
                    'Data attribute names must use lowercase letters, numbers, dashes or underscores and begin with a letter.',
                );
            }
            if ($data[$key] === null) {
                continue;
            }
            if (!is_scalar($data[$key]) || is_float($data[$key]) && !is_finite($data[$key])) {
                throw new InvalidArgumentException('Data attribute values must be finite scalars or null.');
            }
            $value = $data[$key];
            $attributes[$key] = match ($value) {
                true => 'true',
                false => 'false',
                default => (string) $value,
            };
        }
        return $attributes;
    }

    /** Validate children at the runtime boundary, independently of PHPDoc. */
    protected static function validateChildren(array $children, string $context): void
    {
        if (!array_is_list($children)) {
            throw new InvalidArgumentException("{$context} children must be a list of nodes.");
        }
        foreach (array_keys($children) as $key) {
            if (!$children[$key] instanceof Node) {
                throw new InvalidArgumentException("{$context} children must be nodes.");
            }
        }
    }

    abstract public function type(): string;

    /** @return array<string, array|\stdClass|string|int|float|bool|null> JSON-encodable props; `class` is added separately. */
    abstract public function props(): array;

    /** @return list<Node> */
    public function children(): array
    {
        return [];
    }

    public function handle(string $event, array|\stdClass|string|int|float|bool|null $value): void
    {
        throw new InvalidArgumentException("Unsupported event '{$event}' for node '{$this->id}'.");
    }
}
