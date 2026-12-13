<?php

declare(strict_types=1);

namespace Surface;

use JsonException;
use RuntimeException;

final class Native
{
    /**
     * Begin a native operation. Plugins may return an immediate result or
     * reserve the value {"request":"id"} as a pending handle. Pending plugins
     * implement poll({"request":"id"}) returning {"done":false} or
     * {"done":true,"value":...} in the normal response envelope.
     *
     * @param array<array-key, array|\stdClass|string|int|float|bool|null> $payload
     */
    public static function request(string $plugin, string $operation, array $payload = []): NativeRequest
    {
        self::validate($plugin, $operation, $payload);
        if (!function_exists('surface_native_call') && getenv('SURFACE_PREVIEW_HOST') === '1') {
            return NativeRequest::remote($plugin, $operation, $payload);
        }
        if (!self::prepare($plugin, $operation)) {
            return NativeRequest::preparing($plugin, $operation, $payload);
        }
        return NativeRequest::fromValue($plugin, $operation, self::invoke($plugin, $operation, $payload));
    }

    /** @internal Windows prepares native libraries without blocking the application thread. */
    public static function prepare(string $plugin, string $operation): bool
    {
        if (!function_exists('surface_native_prepare')) {
            return true;
        }
        $ready = self::decode(\surface_native_prepare($plugin), $plugin, $operation);
        if (!is_bool($ready)) {
            throw new RuntimeException("Native plugin '{$plugin}' returned an invalid preparation status.");
        }
        return $ready;
    }

    /** @param array<array-key, array|\stdClass|string|int|float|bool|null> $payload */
    public static function call(
        string $plugin,
        string $operation,
        array $payload = [],
    ): array|\stdClass|string|int|float|bool|null {
        self::validate($plugin, $operation, $payload);
        return self::invoke($plugin, $operation, $payload);
    }

    private static function validate(string $plugin, string $operation, array $payload): void
    {
        if (
            !preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $plugin)
            || !preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,127}\z/', $operation)
        ) {
            throw new \InvalidArgumentException('Invalid native plugin or operation name.');
        }
        Json::value($payload);
    }

    private static function invoke(
        string $plugin,
        string $operation,
        array $payload,
    ): array|\stdClass|string|int|float|bool|null {
        if (!function_exists('surface_native_call')) {
            throw new RuntimeException('The Surface native host is unavailable.');
        }

        return self::decode(
            \surface_native_call($plugin, $operation, json_encode($payload, JSON_THROW_ON_ERROR)),
            $plugin,
            $operation,
        );
    }

    private static function decode(
        string $response,
        string $plugin,
        string $operation,
    ): array|\stdClass|string|int|float|bool|null {
        $context = "Native plugin '{$plugin}' operation '{$operation}'";
        try {
            $envelope = Json::decode($response);
        } catch (JsonException $error) {
            throw new RuntimeException("{$context} returned invalid JSON.", previous: $error);
        }

        if (is_array($envelope)) {
            if (
                ($envelope['ok'] ?? null) === true
                && array_key_exists('value', $envelope)
                && !array_key_exists('error', $envelope)
            ) {
                return Json::value($envelope['value']);
            }
            if (
                ($envelope['ok'] ?? null) === false
                && is_string($envelope['error'] ?? null)
                && !array_key_exists('value', $envelope)
            ) {
                throw new NativePluginException($plugin, $operation, $envelope['error']);
            }
        }

        throw new RuntimeException("{$context} returned an invalid response envelope.");
    }
}
