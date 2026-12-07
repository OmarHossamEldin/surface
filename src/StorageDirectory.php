<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;
use RuntimeException;

/** @internal Resolve and validate paths inside the application-private directory. */
final readonly class StorageDirectory
{
    public string $path;

    public function __construct(string $appId = 'SurfacePHP')
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', $appId)) {
            throw new InvalidArgumentException('Invalid application ID.');
        }
        self::validateSegment($appId);

        $directory = self::environment('SURFACE_DATA_DIR');
        if ($directory === null) {
            $home = self::environment('HOME');
            $base = match (PHP_OS_FAMILY) {
                'Windows' => self::environment('APPDATA'),
                'Darwin' => $home !== null ? $home . '/Library/Application Support' : null,
                default => self::environment('XDG_DATA_HOME') ?? ($home !== null ? $home . '/.local/share' : null),
            };
            if ($base === null) {
                throw new RuntimeException('No application data directory is configured.');
            }
            $directory = $base . DIRECTORY_SEPARATOR . $appId;
        }
        if (!self::isAbsolute($directory)) {
            throw new RuntimeException('Application data directory must be absolute.');
        }
        self::ensureDirectory($directory);
        $resolved = realpath($directory);
        if ($resolved === false) {
            throw new RuntimeException('Cannot resolve application data directory.');
        }
        $this->path = $resolved;
    }

    public function resolve(string $path, bool $create = false): string
    {
        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            self::validateSegment($segment);
        }

        $file = $this->path;
        foreach ($segments as $index => $segment) {
            $file = rtrim($file, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $segment;
            clearstatcache(true, $file);
            if (is_link($file)) {
                throw new RuntimeException('Symbolic links are not allowed in storage paths.');
            }
            if ($index < (count($segments) - 1)) {
                if (file_exists($file) && !is_dir($file)) {
                    throw new RuntimeException('Storage parent is not a directory.');
                }
                if ($create) {
                    self::ensureDirectory($file);
                }
            }
        }
        return $file;
    }

    private static function validateSegment(string $segment): void
    {
        if (
            $segment === ''
            || $segment === '.'
            || $segment === '..'
            || preg_match('/[\x00-\x1f\x7f<>:"\\\\|?*]/', $segment)
            || str_ends_with($segment, '.')
            || str_ends_with($segment, ' ')
            || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $segment)
        ) {
            throw new InvalidArgumentException('Invalid relative storage path.');
        }
    }

    private static function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, permissions: 0o700, recursive: true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create application data directory.');
        }
    }

    private static function environment(string $name): ?string
    {
        $value = getenv($name);
        return $value === false || $value === '' ? null : $value;
    }

    private static function isAbsolute(string $path): bool
    {
        return PHP_OS_FAMILY === 'Windows'
            ? preg_match('~\A(?:[A-Za-z]:[/\\\\]|[/\\\\]{2})~', $path) === 1
            : str_starts_with($path, '/');
    }
}
