<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

final class Navigator
{
    /** @var non-empty-list<string> */
    private array $routes;

    public function __construct(string $initialRoute = '/')
    {
        $this->routes = [$this->validate($initialRoute)];
    }

    public function current(): string
    {
        return $this->routes[array_key_last($this->routes)];
    }

    public function push(string $route): void
    {
        $this->routes[] = $this->validate($route);
    }

    public function pop(): string
    {
        $routes = array_slice($this->routes, offset: 0, length: -1);
        if ($routes !== []) {
            $this->routes = $routes;
        }

        return $this->current();
    }

    public function replace(string $route): void
    {
        $this->routes = [...array_slice($this->routes, offset: 0, length: -1), $this->validate($route)];
    }

    public function canPop(): bool
    {
        return count($this->routes) > 1;
    }

    private function validate(string $route): string
    {
        if ($route === '' || trim($route) !== $route) {
            throw new InvalidArgumentException('Routes must be non-empty and have no surrounding whitespace.');
        }

        return $route;
    }
}
