<?php

declare(strict_types=1);

namespace Surface;

/** An application UI event that has been handled by its node. */
final readonly class UiEvent
{
    public function __construct(
        public string $id,
        public string $name,
        public array|\stdClass|string|int|float|bool|null $value,
    ) {}
}
