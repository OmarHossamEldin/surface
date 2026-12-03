<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

final class Container
{
    /** @var array<string, object|string> */
    private array $bindings = [];

    /** @var array<string, true> */
    private array $resolving = [];

    public function bind(string $id, object|string $concrete): void
    {
        $this->bindings[$id] = $concrete;
    }

    public function get(string $id): object
    {
        if (isset($this->resolving[$id])) {
            throw new RuntimeException("Circular dependency while resolving '$id'.");
        }

        $this->resolving[$id] = true;

        try {
            $concrete = $this->bindings[$id] ?? $id;
            if ($concrete instanceof Closure) {
                $service = $concrete($this);
                if (!is_object($service)) {
                    throw new RuntimeException("Factory for '$id' must return an object.");
                }
            } elseif (is_object($concrete)) {
                $service = $concrete;
            } elseif ($concrete !== $id) {
                $service = $this->get($concrete);
            } else {
                $service = $this->autowire($id);
            }

            if ((class_exists($id) || interface_exists($id)) && !$service instanceof $id) {
                throw new RuntimeException("Binding for '$id' returned an incompatible object.");
            }

            return $service;
        } finally {
            unset($this->resolving[$id]);
        }
    }

    private function autowire(string $class): object
    {
        if (!class_exists($class)) {
            throw new RuntimeException("No binding or concrete class for '$class'.");
        }

        $reflection = new ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new RuntimeException("Class '$class' is not instantiable.");
        }

        $arguments = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->isVariadic()) {
                continue;
            }

            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $name = match ($type->getName()) {
                    'self' => $parameter->getDeclaringClass()->getName(),
                    'parent' => $parameter->getDeclaringClass()->getParentClass()->getName(),
                    default => $type->getName(),
                };

                if (isset($this->bindings[$name]) || class_exists($name) || !$parameter->isDefaultValueAvailable()) {
                    $arguments[] = $this->get($name);
                    continue;
                }
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }

            throw new RuntimeException("Cannot autowire parameter '{$parameter->getName()}' of '$class'.");
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
