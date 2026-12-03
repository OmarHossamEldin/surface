<?php

declare(strict_types=1);

namespace Surface;

use JsonException;
use RuntimeException;

final class Native
{
    public static function call(string $plugin, string $operation, array $payload = []): mixed
    {
        if (!function_exists('surface_native_call')) {
            throw new RuntimeException('The Surface native host is unavailable.');
        }

        $response = \surface_native_call($plugin, $operation, json_encode($payload, JSON_THROW_ON_ERROR));
        $context = "Native plugin '$plugin' operation '$operation'";
        if (!is_string($response)) {
            throw new RuntimeException("$context returned an invalid response.");
        }

        try {
            $envelope = json_decode($response, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException("$context returned invalid JSON.", previous: $error);
        }

        if (is_array($envelope)) {
            if (($envelope['ok'] ?? null) === true && array_key_exists('value', $envelope)) {
                return $envelope['value'];
            }
            if (($envelope['ok'] ?? null) === false && is_string($envelope['error'] ?? null)) {
                throw new RuntimeException("$context failed: ".$envelope['error']);
            }
        }

        throw new RuntimeException("$context returned an invalid response envelope.");
    }
}
