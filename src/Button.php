<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

final readonly class Button extends Node
{
    public function __construct(string $id, private string $text, private Closure $onClick, private bool $disabled = false)
    {
        parent::__construct($id);
    }

    public function type(): string
    {
        return 'button';
    }

    public function props(): array
    {
        return ['text' => $this->text] + ($this->disabled ? ['disabled' => true] : []);
    }

    public function handle(string $event, mixed $value): void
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
