<?php

declare(strict_types=1);

namespace Surface;

use WeakReference;

/** @internal Development-only state transfer between PHP runtime launches. */
final class ReloadState
{
    private static bool $initialized = false;
    private static ?ReloadStateFile $file = null;
    /** @var array<string, array{type: string, value: array|\stdClass|string|int|float|bool|null}> */
    private static array $saved = [];
    /** @var array<string, array{signal: WeakReference<Signal>, type: string}> */
    private static array $signals = [];

    public static function register(Signal $signal, ?string $key): void
    {
        self::initialize();
        if (self::$file === null || !ReloadSignalValue::supported($signal->value)) {
            return;
        }

        if ($key === null) {
            $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, limit: 2);
            $caller = is_array($trace[1] ?? null) ? $trace[1] : [];
            $file = is_string($caller['file'] ?? null) ? $caller['file'] : '';
            $line = is_int($caller['line'] ?? null) ? $caller['line'] : 0;
            $id = ReloadSignalKey::automatic($file, $line);
        } else {
            $id = 'key:' . $key;
            if (array_key_exists($id, self::$signals) && self::$signals[$id]['signal']->get() !== null) {
                throw new \InvalidArgumentException("Duplicate live-reload signal key '{$key}'.");
            }
        }

        $type = get_debug_type($signal->value);
        $saved = self::$saved[$id] ?? null;
        unset(self::$saved[$id]);
        if ($saved !== null && $saved['type'] === $type && get_debug_type($saved['value']) === $type) {
            $signal->value = $saved['value'];
        }
        self::$signals[$id] = ['signal' => WeakReference::create($signal), 'type' => $type];
    }

    private static function initialize(): void
    {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;
        $path = getenv('SURFACE_RELOAD_STATE_FILE');
        if (!is_string($path) || $path === '') {
            return;
        }
        self::$file = new ReloadStateFile($path);
        self::$saved = self::$file->load();
    }

    public static function checkpoint(): void
    {
        self::initialize();
        $file = self::$file;
        if ($file === null) {
            return;
        }
        $values = [];
        $bytes = 64;
        foreach (self::$signals as $id => $entry) {
            $signal = $entry['signal']->get();
            if ($signal === null) {
                unset(self::$signals[$id]);
                continue;
            }
            if (ReloadSignalValue::supported($signal->value)) {
                $record = ['type' => $entry['type'], 'value' => $signal->value];
                try {
                    $size = strlen(json_encode([$id => $record], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
                } catch (\JsonException) {
                    continue;
                }
                if (($bytes + $size) <= ReloadStateFile::MAX_BYTES) {
                    $values[$id] = $record;
                    $bytes += $size;
                }
            }
        }
        $file->write($values);
    }
}
