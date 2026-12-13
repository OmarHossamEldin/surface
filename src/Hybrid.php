<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;
use LogicException;

final class Hybrid
{
    /** @param array<array-key, Closure(): void> $actions Explicit page actions via window.nsh.postMessage(name). */
    public static function view(
        string $id,
        string $path = '/',
        array $actions = [],
        string $class = 'flex-1 w-full',
    ): Nsh {
        $launch = getenv('SURFACE_HYBRID_URL');
        if (
            !is_string($launch)
            || !preg_match('~\A(http://127\.0\.0\.1:[1-9][0-9]{0,4})/__surface_launch/[a-f0-9]{64}\z~', $launch, $match)
        ) {
            throw new LogicException('Hybrid::view requires a local hybrid host.');
        }
        if (
            !str_starts_with($path, '/')
            || str_starts_with($path, '//')
            || str_starts_with($path, '/__surface_launch/')
            || preg_match('/[\x00-\x20\x7f\\\\]/', $path)
        ) {
            throw new InvalidArgumentException('Expected a local absolute path.');
        }
        foreach ($actions as $name => $action) {
            if (
                !is_string($name)
                || !preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,63}\z/', $name)
                || !$action instanceof Closure
            ) {
                throw new InvalidArgumentException('Expected named hybrid action closures.');
            }
        }
        return new Nsh(
            $id,
            'WebView',
            [
                'url' => $launch . '?to=' . rawurlencode($path),
                'allowOrigin' => $match[1],
                'allowNavigation' => ['127.0.0.1'],
                'incognito' => true,
            ],
            class: $class,
            handlers: $actions === []
                ? []
                : [
                    'message' => static function (array|\stdClass|string|int|float|bool|null $name) use (
                        $actions,
                    ): void {
                        if (is_string($name) && array_key_exists($name, $actions)) {
                            $actions[$name]();
                        }
                    },
                ],
        );
    }
}
