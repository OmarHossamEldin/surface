<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/plugins/device/src/Device.php';

use Surface\Native;
use Surface\Device\Device;

function expectNativeError(string $message, Closure $call): void
{
    try {
        $call();
    } catch (RuntimeException $error) {
        if (str_contains($error->getMessage(), $message)) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException("Expected native error: $message");
}

expectNativeError('host is unavailable', Device::info(...));

if (!function_exists('surface_native_call')) {
    function surface_native_call(string $plugin, string $operation, string $payload): string
    {
        if ($plugin !== 'device') {
            return '{"ok":false,"error":"Plugin not found"}';
        }

        return match ($operation) {
            'info' => '{"ok":true,"value":{"platform":"linux","architecture":"x86_64","family":"unix"}}',
            'echo' => '{"ok":true,"value":'.$payload.'}',
            'null' => '{"ok":true,"value":null}',
            'bad-json' => '{',
            'bad-envelope' => '{"ok":true}',
            default => '{"ok":false,"error":"Unknown operation"}',
        };
    }
}

if (Device::info() !== ['platform' => 'linux', 'architecture' => 'x86_64', 'family' => 'unix']
    || Native::call('device', 'echo', ['hello' => '世界']) !== ['hello' => '世界']
    || Native::call('device', 'null') !== null) {
    throw new RuntimeException('Unexpected native result.');
}

expectNativeError('Plugin not found', fn () => Native::call('missing', 'info'));
expectNativeError('Unknown operation', fn () => Native::call('device', 'missing'));
expectNativeError('invalid JSON', fn () => Native::call('device', 'bad-json'));
expectNativeError('invalid response envelope', fn () => Native::call('device', 'bad-envelope'));

echo "Native plugin PHP tests passed.\n";
