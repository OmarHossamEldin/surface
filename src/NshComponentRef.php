<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

/** A typed NSH component API mounted with Nsh(componentRef: true). */
final readonly class NshComponentRef
{
    public function __construct(
        public string $id,
    ) {
        if ($id === '' || trim($id) !== $id) {
            throw new InvalidArgumentException(
                'NSH reference IDs must be non-empty and have no surrounding whitespace.',
            );
        }
    }

    /** @param list<array|\stdClass|string|int|float|bool|null> $arguments */
    public function call(string $method, array $arguments = [], ?Closure $then = null): string
    {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9]*\z/', $method)) {
            throw new InvalidArgumentException('NSH component calls require a method name and a list of arguments.');
        }
        Json::assertList($arguments, 'NSH component calls require a method name and a list of arguments.');
        return Nsh::call('Component.call', [$this->id, $method, ...$arguments], $then);
    }
}
