<?php

declare(strict_types=1);

namespace Surface;

use League\Flysystem\Local\LocalFilesystemAdapter;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;
use RuntimeException;

/**
 * App-private file storage. The host may supply an app-specific SURFACE_DATA_DIR;
 * otherwise the application ID is used beneath the OS user data directory.
 */
final class Storage
{
    private readonly StorageDirectory $directory;
    private readonly LocalFilesystemAdapter $filesystem;

    public function __construct(string $appId = 'SurfacePHP')
    {
        $this->directory = new StorageDirectory($appId);
        // Storage exposes bytes rather than content sniffing; an extension
        // detector works on legacy embedded runtimes without fileinfo too.
        $this->filesystem = new LocalFilesystemAdapter(
            $this->directory->path,
            mimeTypeDetector: new ExtensionMimeTypeDetector(),
        );
    }

    public function directory(): string
    {
        return $this->directory->path;
    }

    public function exists(string $path): bool
    {
        $this->directory->resolve($path);
        return $this->filesystem->fileExists($path);
    }

    public function read(string $path): string
    {
        $file = $this->directory->resolve($path);
        if (!is_file($file)) {
            throw new RuntimeException("Cannot read storage file '{$path}'.");
        }
        return $this->filesystem->read($path);
    }

    public function write(string $path, string $contents): void
    {
        $file = $this->directory->resolve($path, create: true);
        if (file_exists($file) && !is_file($file)) {
            throw new RuntimeException("Cannot replace storage file '{$path}'.");
        }

        // Create the temporary file in the destination directory so rename is atomic.
        $temporary = @tempnam(dirname($file), prefix: '.surface-');
        if ($temporary === false) {
            throw new RuntimeException("Cannot create temporary storage file for '{$path}'.");
        }
        try {
            if (
                realpath(dirname($temporary)) !== realpath(dirname($file))
                || @file_put_contents($temporary, $contents) !== strlen($contents)
                || !@rename($temporary, $file)
            ) {
                throw new RuntimeException("Cannot write storage file '{$path}'.");
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function readJson(string $path): array|\stdClass|string|int|float|bool|null
    {
        return Json::decode($this->read($path));
    }

    public function writeJson(string $path, array|object|string|int|float|bool|null $value): void
    {
        $this->write($path, json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    /** Returns false when the file does not exist. */
    public function delete(string $path): bool
    {
        $file = $this->directory->resolve($path);
        if (!file_exists($file)) {
            return false;
        }
        if (!is_file($file)) {
            throw new RuntimeException("Cannot delete storage file '{$path}'.");
        }
        $this->filesystem->delete($path);
        return true;
    }
}
