<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

/** A handle to a native Rust class instance owned by the NSH engine. */
final readonly class NshClass
{
    /** @param array<array-key, array|\stdClass|string|int|float|bool|null> $handle */
    public function __construct(
        public array $handle,
    ) {
        if (!is_string($handle['$nshClass'] ?? null) || !is_string($handle['class'] ?? null)) {
            throw new InvalidArgumentException('Invalid NSH class handle.');
        }
    }

    /**
     * @param list<array|\stdClass|string|int|float|bool|null> $arguments
     * @param ?Closure(?self, ?string): void $then
     */
    public static function create(string $class, array $arguments = [], ?Closure $then = null): string
    {
        self::arguments($arguments);
        return Nsh::call(
            'Class.new',
            [$class, ...$arguments],
            $then === null
                ? null
                : static function (array|\stdClass|string|int|float|bool|null $value, ?string $error) use (
                    $then,
                ): void {
                    if ($error !== null) {
                        $then(null, $error);
                        return;
                    }
                    if (!is_array($value)) {
                        throw new InvalidArgumentException('Invalid NSH class handle.');
                    }
                    $then(new self(Json::items($value)), $error);
                },
        );
    }

    /** @param list<array|\stdClass|string|int|float|bool|null> $arguments */
    public static function staticCall(
        string $class,
        string $method,
        array $arguments = [],
        ?Closure $then = null,
    ): string {
        self::arguments($arguments);
        return Nsh::call('Class.static', [$class, $method, ...$arguments], $then);
    }

    /** @param list<array|\stdClass|string|int|float|bool|null> $arguments */
    public function call(string $method, array $arguments = [], ?Closure $then = null): string
    {
        self::arguments($arguments);
        return Nsh::call('Class.call', [$this->handle, $method, ...$arguments], $then);
    }

    public function get(string $property, Closure $then): string
    {
        return Nsh::call('Class.get', [$this->handle, $property], $then);
    }

    public function set(
        string $property,
        array|\stdClass|string|int|float|bool|null $value,
        ?Closure $then = null,
    ): string {
        return Nsh::call('Class.set', [$this->handle, $property, $value], $then);
    }

    public function dispose(?Closure $then = null): string
    {
        return Nsh::call('Class.dispose', [$this->handle], $then);
    }

    /** @param array<array-key, array|\stdClass|string|int|float|bool|null> $arguments */
    private static function arguments(array $arguments): void
    {
        Json::assertList($arguments, 'NSH class arguments must be a list.');
    }
}
