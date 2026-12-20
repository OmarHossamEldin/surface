<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;
use UnexpectedValueException;

/** @internal Serialize application and renderer trees into the native protocol. */
final class NodeSnapshot
{
    /** @param Node|Closure(): (object|array|string|int|float|bool|null) $root */
    public static function resolveRoot(Node|Closure $root): Node
    {
        $node = $root instanceof Closure ? $root() : $root;
        if (!$node instanceof Node) {
            throw new UnexpectedValueException('The application root must be a Surface node.');
        }
        return $node;
    }

    /**
     * @param array<string, array|\stdClass|string|int|float|bool|null> $root
     * @param array{title: string, width: int, height: int} $window
     */
    public static function encode(array $root, array $window): string
    {
        return json_encode([
            'version' => Protocol::SNAPSHOT,
            'window' => $window,
            'root' => $root,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, Node> $nodes
     * @return array{id: string, type: string, props: array|\stdClass, children: list<array<string, array|\stdClass|string|int|float|bool|null>>, data?: array}
     */
    public static function serialize(Node $node, array &$nodes, string $prefix = ''): array
    {
        $id = $prefix === '' ? $node->id : $prefix . $node->id;
        if ($prefix === '' && str_starts_with($id, '@nsh:')) {
            throw new InvalidArgumentException('The @nsh: prefix is reserved for native render callback nodes.');
        }
        if (array_key_exists($id, $nodes)) {
            throw new InvalidArgumentException("Duplicate node ID '{$id}'.");
        }
        $nodes[$id] = $node;
        $children = [];
        foreach ($node->children() as $child) {
            $children[] = self::serialize($child, $nodes, $prefix);
        }
        if ($node instanceof Nsh) {
            foreach ($node->slots() as $name => $content) {
                $slot = self::serialize($content, $nodes, $prefix);
                $slot['props'] = (array) $slot['props'];
                $slot['props']['slot'] = $name;
                $children[] = $slot;
            }
        }

        $props = $node->props();
        if ($node->class !== '') {
            $props['class'] = $node->class;
        }

        $result = [
            'id' => $id,
            'type' => $node->type(),
            // Associative arrays already encode as objects. Preserve {} for empty props.
            'props' => array_is_list($props) ? (object) $props : $props,
            'children' => $children,
        ];
        if ($node->data !== []) {
            $result['data'] = $node->data;
        }
        return $result;
    }
}
