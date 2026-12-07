<?php

declare(strict_types=1);

namespace Surface;

/** @internal Stable declaration-based identities for live-reload signals. */
final class ReloadSignalKey
{
    /** @var array<string, int> */
    private static array $ordinals = [];
    /** @var array<string, list<string>> */
    private static array $sources = [];

    public static function automatic(string $file, int $line): string
    {
        if (!array_key_exists($file, self::$sources)) {
            $lines = is_file($file) ? @file($file, FILE_IGNORE_NEW_LINES) : false;
            self::$sources[$file] = $lines === false ? [] : array_values($lines);
        }
        $declaration = trim(self::$sources[$file][$line - 1] ?? (string) $line);
        $site = hash('sha256', $file . "\0" . $declaration);
        $ordinal = self::$ordinals[$site] ?? 0;
        self::$ordinals[$site] = $ordinal + 1;
        return "auto:{$site}:{$ordinal}";
    }
}
