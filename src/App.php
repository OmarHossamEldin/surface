<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;
use LogicException;
use UnexpectedValueException;

final class App
{
    private static Node|Closure|null $root = null;
    /** @var array{title: string, width: int, height: int} */
    private static array $window = ['title' => 'SurfacePHP', 'width' => 1024, 'height' => 768];

    /** @var array<string, Node>|null */
    private static ?array $nodes = null;

    public static function run(Node|Closure $root, string $title = 'SurfacePHP', int $width = 1024, int $height = 768): void
    {
        if (trim($title) === '' || str_contains($title, "\0") || $width < 1 || $height < 1 || $width > 16384 || $height > 16384) {
            throw new InvalidArgumentException('Window title or dimensions are invalid.');
        }
        self::$root = $root;
        self::$window = ['title' => $title, 'width' => $width, 'height' => $height];
        self::$nodes = null;
    }

    public static function snapshot(): string
    {
        $root = self::$root ?? throw new LogicException('No Surface application registered.');
        $root = $root instanceof Closure ? $root() : $root;
        if (!$root instanceof Node) {
            throw new UnexpectedValueException('The application root must be a Surface node.');
        }

        $nodes = [];
        $snapshot = json_encode([
            'version' => 1,
            'window' => self::$window,
            'root' => self::serialize($root, $nodes),
        ], JSON_THROW_ON_ERROR);

        self::$nodes = $nodes;

        return $snapshot;
    }

    public static function dispatch(string $id, string $event, mixed $value = null): string
    {
        if (self::$nodes === null) {
            self::snapshot();
        }
        $node = self::$nodes[$id] ?? throw new InvalidArgumentException("Unknown node ID '$id'.");
        $node->handle($event, $value);

        return self::snapshot();
    }

    /** @param array<string, Node> $nodes */
    private static function serialize(Node $node, array &$nodes): array
    {
        if (isset($nodes[$node->id])) {
            throw new InvalidArgumentException("Duplicate node ID '{$node->id}'.");
        }
        $nodes[$node->id] = $node;
        $children = [];
        foreach ($node->children() as $child) {
            $children[] = self::serialize($child, $nodes);
        }

        return [
            'id' => $node->id,
            'type' => $node->type(),
            'props' => (object) $node->props(),
            'children' => $children,
        ];
    }
}
