<?php

declare(strict_types=1);

function surface_native_call(string $plugin, string $operation, string $payload): string
{
    if ($plugin !== 'device') {
        return '{"ok":false,"error":"Plugin not found"}';
    }
    return match ($operation) {
        'info' => '{"ok":true,"value":{"platform":"linux","architecture":"x86_64","family":"unix"}}',
        'echo' => '{"ok":true,"value":' . $payload . '}',
        'null' => '{"ok":true,"value":null}',
        'bad-json' => '{',
        'bad-envelope' => '{"ok":true}',
        'ambiguous' => '{"ok":true,"value":null,"error":"failed"}',
        default => '{"ok":false,"error":"Unknown operation"}',
    };
}
