<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

final readonly class Button extends Node
{
    /**
     * @param Closure(): void $onClick
     * @param array<string, string|bool|int|float|null> $data
     */
    public function __construct(
        string $id,
        private string $text,
        private Closure $onClick,
        private bool $disabled = false,
        string $class = '',
        array $data = [],
    ) {
        parent::__construct($id, $class, $data);
    }

    public function type(): string
    {
        return 'button';
    }

    public function props(): array
    {
        return ['text' => $this->text] + ($this->disabled ? ['disabled' => true] : []);
    }

    public function handle(string $event, array|\stdClass|string|int|float|bool|null $value): void
    {
        if ($event !== 'click' || $value !== null) {
            throw new InvalidArgumentException("Node '{$this->id}' expects a click event without a value.");
        }

        if ($this->disabled) {
            return;
        }

        ($this->onClick)();
    }
}
