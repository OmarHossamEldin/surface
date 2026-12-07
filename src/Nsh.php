<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;
use JsonException;

/**
 * A generic NSH component node.
 *
 * Renders any upstream NSH component without a dedicated SurfacePHP wrapper.
 * `component` is the exact upstream NSH export name (e.g. `Button`, `Checkbox`,
 * `Switch`, `Slider`, `Progress`, `Input`, `Scroll`, `View`, `Text`); it is
 * passed through verbatim, case-sensitively, and never rewritten. `attributes`
 * is a JSON object of NSH props forwarded verbatim; `class` is a standard
 * `Node` property (not part of `attributes`) and is passed to NSH Tailwind
 * class resolution. `children` are regular `Node`s. `handlers` are keyed by
 * NSH event name (e.g. `press`, `change`, `pressDown`) and receive the event's
 * JSON value.
 *
 * Styling is NSH Tailwind classes on `class`; there is no style-resolver layer.
 */
final readonly class Nsh extends Node
{
    /**
     * @param string $component exact upstream NSH export name
     * @param array<string, array|\stdClass|string|int|float|bool|null> $attributes JSON object of NSH props forwarded verbatim
     * @param list<Node> $children regular SurfacePHP child nodes
     * @param array<string, string|bool|int|float|null> $data
     * @param array<string, Closure(array|\stdClass|string|int|float|bool|null $value): void> $handlers keyed by NSH event name
     * @param array<string, Node> $slots named NSH slots
     * @param array<string, Closure(array|\stdClass|string|int|float|bool|null $value, string $idPrefix): Node> $renderers native render callbacks
     */
    public function __construct(
        string $id,
        private string $component,
        private array $attributes = [],
        private array $children = [],
        string $class = '',
        array $data = [],
        private array $handlers = [],
        private array $slots = [],
        private array $renderers = [],
        private bool $componentRef = false,
    ) {
        parent::__construct($id, $class, $data);

        if (
            trim($component) === ''
            || trim($component) !== $component
            || str_contains($component, "\0")
            || strlen($component) > 255
        ) {
            throw new InvalidArgumentException(
                'NSH component must be a non-empty upstream export name with no surrounding whitespace or NUL bytes.',
            );
        }

        NshDefinition::validateAttributes($attributes);
        self::validateChildren($children, 'NSH');
        NshDefinition::validateBindings($handlers, $slots, $renderers, $attributes);
    }

    public function type(): string
    {
        return 'nsh';
    }

    public function props(): array
    {
        return (
            [
                'component' => $this->component,
                'attributes' => (object) $this->attributes,
                'events' => array_keys($this->handlers),
            ]
            + ($this->renderers === [] ? [] : ['renderers' => array_keys($this->renderers)])
            + ($this->componentRef ? ['componentRef' => true] : [])
        );
    }

    /** @return list<Node> */
    public function children(): array
    {
        return $this->children;
    }

    /** @return array<string, Node> */
    public function slots(): array
    {
        return $this->slots;
    }

    public static function ref(string $id): NshRef
    {
        return new NshRef($id);
    }

    public static function componentRef(string $id): NshComponentRef
    {
        return new NshComponentRef($id);
    }

    /**
     * Register a PHP closure as a handle accepted by native callback parameters.
     * @return array{'$nshCallback': string}
     */
    public static function callback(Closure $callback): array
    {
        return App::registerNshCallback($callback);
    }

    /** @param array<string, array|\stdClass|string|int|float|bool|null> $handle */
    public static function releaseCallback(array $handle): void
    {
        App::releaseNshCallback($handle);
    }

    /** @param list<array|\stdClass|string|int|float|bool|null> $arguments */
    public static function module(string $module, string $method, array $arguments = [], ?Closure $then = null): string
    {
        Json::assertList($arguments, 'NSH module arguments must be a list.');
        return self::call('Module.call', [$module, $method, ...$arguments], $then);
    }

    public static function constant(string $module, string $name, Closure $then): string
    {
        return self::call('Module.constant', [$module, $name], $then);
    }

    /** @internal Execute a native render callback on the PHP worker. */
    public function renderCallback(
        string $name,
        array|\stdClass|string|int|float|bool|null $value,
        string $idPrefix,
    ): Node {
        $renderer = $this->renderers[$name] ?? throw new InvalidArgumentException("Unknown NSH renderer '{$name}'.");
        return $renderer($value, $idPrefix);
    }

    /**
     * Call a native NSH runtime service on the UI engine thread.
     *
     * @param list<array|\stdClass|string|int|float|bool|null> $arguments JSON arguments
     * @param ?Closure(array|\stdClass|string|int|float|bool|null $value, ?string $error): void $then
     */
    public static function call(string $method, array $arguments = [], ?Closure $then = null): string
    {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_.]*\z/', $method)) {
            throw new InvalidArgumentException('NSH service calls require a method name and a list of arguments.');
        }
        Json::assertList($arguments, 'NSH service calls require a method name and a list of arguments.');
        try {
            json_encode($arguments, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('NSH service arguments must be JSON-encodable.', previous: $error);
        }
        Json::value($arguments, 'arguments');
        return App::queueNshCall($method, $arguments, $then);
    }

    public function handle(string $event, array|\stdClass|string|int|float|bool|null $value): void
    {
        $handler = $this->handlers[$event] ?? throw new InvalidArgumentException(
            "Unsupported event '{$event}' for node '{$this->id}'.",
        );

        $handler($value);
    }
}
