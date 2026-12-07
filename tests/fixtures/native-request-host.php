<?php

declare(strict_types=1);

function surface_native_prepare(string $plugin): string
{
    static $attempts = [];
    if ($plugin === 'prepare_failure') {
        return '{"ok":false,"error":"Library could not be loaded"}';
    }
    $attempts[$plugin] = ($attempts[$plugin] ?? 0) + 1;
    return json_encode([
        'ok' => true,
        'value' => $plugin === 'example' || $attempts[$plugin] >= 3,
    ], JSON_THROW_ON_ERROR);
}

function surface_native_call(string $plugin, string $operation, string $payload): string
{
    static $polls = [];
    $data = json_decode($payload, associative: true, flags: JSON_THROW_ON_ERROR);
    if ($operation === 'start') {
        return json_encode(['ok' => true, 'value' => ['request' => $data['id']]], JSON_THROW_ON_ERROR);
    }
    if ($operation === 'immediate') {
        return json_encode(['ok' => true, 'value' => $data['value']], JSON_THROW_ON_ERROR);
    }
    $id = $data['request'];
    if ($id === 'failed') {
        return '{"ok":false,"error":"Operation failed"}';
    }
    $polls[$id] = ($polls[$id] ?? 0) + 1;
    return json_encode([
        'ok' => true,
        'value' => $polls[$id] === 1 ? ['done' => false] : ['done' => true, 'value' => 'completed'],
    ], JSON_THROW_ON_ERROR);
}
