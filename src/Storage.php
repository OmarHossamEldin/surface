<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;
use RuntimeException;

/**
 * App-private file storage. The host may supply an app-specific SURFACE_DATA_DIR;
 * otherwise the application ID is used beneath the OS user data directory.
 */
final class Storage
{
    private readonly string $directory;

    public function __construct(string $appId = 'SurfacePHP')
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', $appId)) {
            throw new InvalidArgumentException('Invalid application ID.');
        }
        self::validateSegment($appId);

        $directory = self::environment('SURFACE_DATA_DIR');
        if ($directory === null) {
            $base = match (PHP_OS_FAMILY) {
                'Windows' => self::environment('APPDATA'),
                'Darwin' => self::environment('HOME') !== null
                    ? self::environment('HOME').'/Library/Application Support' : null,
                default => self::environment('XDG_DATA_HOME')
                    ?? (self::environment('HOME') !== null ? self::environment('HOME').'/.local/share' : null),
            };
            if ($base === null) {
                throw new RuntimeException('No application data directory is configured.');
            }
            $directory = $base.DIRECTORY_SEPARATOR.$appId;
        }
        if (!self::isAbsolute($directory)) {
            throw new RuntimeException('Application data directory must be absolute.');
        }
        self::ensureDirectory($directory);
        $resolved = realpath($directory);
        if ($resolved === false) {
            throw new RuntimeException('Cannot resolve application data directory.');
        }
        $this->directory = $resolved;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function exists(string $path): bool
    {
        return is_file($this->resolve($path));
    }

    public function read(string $path): string
    {
        $file = $this->resolve($path);
        if (!is_file($file) || ($contents = @file_get_contents($file)) === false) {
            throw new RuntimeException("Cannot read storage file '$path'.");
        }
        return $contents;
    }

    public function write(string $path, string $contents): void
    {
        $file = $this->resolve($path, create: true);
        if (file_exists($file) && !is_file($file)) {
            throw new RuntimeException("Cannot replace storage file '$path'.");
        }

        // Create the temporary file in the destination directory so rename is atomic.
        $temporary = @tempnam(dirname($file), '.surface-');
        if ($temporary === false) {
            throw new RuntimeException("Cannot create temporary storage file for '$path'.");
        }
        try {
            if (realpath(dirname($temporary)) !== realpath(dirname($file))
                || @file_put_contents($temporary, $contents) !== strlen($contents)
                || !@rename($temporary, $file)) {
                throw new RuntimeException("Cannot write storage file '$path'.");
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function readJson(string $path): mixed
    {
        return json_decode($this->read($path), true, flags: JSON_THROW_ON_ERROR);
    }

    public function writeJson(string $path, mixed $value): void
    {
        $this->write($path, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** Returns false when the file does not exist. */
    public function delete(string $path): bool
    {
        $file = $this->resolve($path);
        if (!file_exists($file)) {
            return false;
        }
        if (!is_file($file) || !@unlink($file)) {
            throw new RuntimeException("Cannot delete storage file '$path'.");
        }
        return true;
    }

    private function resolve(string $path, bool $create = false): string
    {
        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            self::validateSegment($segment);
        }

        $file = $this->directory;
        foreach ($segments as $index => $segment) {
            $file = rtrim($file, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$segment;
            clearstatcache(true, $file);
            if (is_link($file)) {
                throw new RuntimeException("Symbolic links are not allowed in storage paths.");
            }
            if ($index < count($segments) - 1) {
                if (file_exists($file) && !is_dir($file)) {
                    throw new RuntimeException("Storage parent is not a directory.");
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
        if ($segment === '' || $segment === '.' || $segment === '..'
            || preg_match('/[\x00-\x1f\x7f<>:"\\\\|?*]/', $segment)
            || str_ends_with($segment, '.') || str_ends_with($segment, ' ')
            || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $segment)) {
            throw new InvalidArgumentException('Invalid relative storage path.');
        }
    }

    private static function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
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
