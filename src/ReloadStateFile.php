<?php

declare(strict_types=1);

namespace Surface;

/** @internal Read and atomically write a bounded live-reload state file. */
final class ReloadStateFile
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private ?string $lastCheckpoint = null;
    /** @var array<string, string> */
    private array $inspected = [];

    public function __construct(
        private readonly string $path,
    ) {}

    /** @return array<string, array{type: string, value: array|\stdClass|string|int|float|bool|null}> */
    public function load(): array
    {
        $path = $this->path;
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size > self::MAX_BYTES) {
            return [];
        }
        $contents = @file_get_contents($path);
        if ($contents === false) {
            return [];
        }
        try {
            $state = Json::decode($contents);
        } catch (\JsonException|\InvalidArgumentException) {
            return [];
        }
        $saved = [];
        if (is_array($state) && ($state['version'] ?? null) === 1 && is_array($state['signals'] ?? null)) {
            foreach (Json::items($state['signals']) as $id => $record) {
                if (
                    !(
                        is_string($id)
                        && is_array($record)
                        && is_string($record['type'] ?? null)
                        && array_key_exists('value', $record)
                    )
                ) {
                    continue;
                }

                $saved[$id] = ['type' => $record['type'], 'value' => Json::value($record['value'])];
            }
            $this->lastCheckpoint = $contents;
        }
        return $saved;
    }

    /** @param array<string, array{type: string, value: array|object|string|int|float|bool|null}> $values */
    public function write(array $values): void
    {
        try {
            $json = json_encode([
                'version' => 1,
                'signals' => $values,
            ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } catch (\JsonException) {
            return;
        }
        if (strlen($json) > self::MAX_BYTES || $json === $this->lastCheckpoint) {
            return;
        }
        if (getenv('SURFACE_DEVTOOLS') === '1' && getenv('SURFACE_PREVIEW_HOST') === '1') {
            $next = [];
            $changes = 0;
            foreach ($values as $id => $record) {
                $next[$id] = hash('xxh3', json_encode($record, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
                if (($this->inspected[$id] ?? null) === $next[$id] || ++$changes > 50) {
                    continue;
                }
                $key = preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u', ' ', $id) ?? '';
                $type = get_debug_type($record['value']);
                fwrite(STDERR, '[State] ' . substr($key, 0, 100) . " : $type changed\n");
            }
            $removed = count(array_diff_key($this->inspected, $next));
            if ($removed > 0 || $changes > 50) {
                fwrite(STDERR, "[State] $changes changed, $removed removed\n");
            }
            $this->inspected = $next;
        }
        $temporary = @tempnam(dirname($this->path), prefix: '.reload-');
        if ($temporary === false) {
            return;
        }
        try {
            @chmod($temporary, permissions: 0o600);
            if (@file_put_contents($temporary, $json) === strlen($json) && @rename($temporary, $this->path)) {
                $this->lastCheckpoint = $json;
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
