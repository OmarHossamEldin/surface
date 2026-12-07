<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

/** @internal Track native render callback instances and their addressable nodes. */
final class NshRenderers
{
    /** @var array<string, Node> */
    private static array $renderedNodes = [];
    /** @var array<string, list<string>> */
    private static array $renderedInstances = [];

    public static function node(string $id): ?Node
    {
        return self::$renderedNodes[$id] ?? null;
    }

    public static function release(array|\stdClass|string|int|float|bool|null $value): void
    {
        self::releaseRenderer(self::rendererInstance($value));
    }

    /** @psalm-assert array $value */
    private static function rendererInstance(array|\stdClass|string|int|float|bool|null $value): string
    {
        if (
            !is_array($value)
            || !is_string($value['instance'] ?? null)
            || !preg_match('/\A[0-9]+\z/', $value['instance'])
        ) {
            throw new InvalidArgumentException('Invalid NSH renderer instance.');
        }
        return $value['instance'];
    }

    /**
     * @param array<string, Node>|null $appNodes
     * @param array{title: string, width: int, height: int} $window
     */
    public static function render(
        string $id,
        array|\stdClass|string|int|float|bool|null $value,
        ?array $appNodes,
        array $window,
    ): string {
        $instance = self::rendererInstance($value);
        $node = $appNodes[$id] ?? self::$renderedNodes[$id] ?? null;
        if (!$node instanceof Nsh || !is_string($value['renderer'] ?? null)) {
            throw new InvalidArgumentException("Invalid NSH renderer target '{$id}'.");
        }
        $prefix = '@nsh:' . $instance . ':';
        $content = $node->renderCallback($value['renderer'], Json::value($value['data'] ?? null), $prefix);
        $nodes = [];
        $snapshot = NodeSnapshot::encode(NodeSnapshot::serialize($content, $nodes, $prefix), $window);
        foreach ($nodes as $nodeId => $_) {
            if (array_key_exists($nodeId, $appNodes ?? [])) {
                throw new InvalidArgumentException("NSH renderer ID '{$nodeId}' conflicts with an application node.");
            }
        }
        self::releaseRenderer($instance);
        self::$renderedInstances[$instance] = array_keys($nodes);
        self::$renderedNodes += $nodes;
        return $snapshot;
    }

    private static function releaseRenderer(string $instance): void
    {
        foreach (self::$renderedInstances[$instance] ?? [] as $id) {
            unset(self::$renderedNodes[$id]);
        }
        unset(self::$renderedInstances[$instance]);
    }
}
