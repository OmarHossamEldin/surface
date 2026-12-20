<?php

declare(strict_types=1);

set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, 'surface: ' . $error->getMessage() . PHP_EOL);
    exit(1);
});
set_error_handler(static function (int $level, string $message): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new RuntimeException($message);
});

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function options(array $values, array $flags = []): array
{
    global $argv;
    $args = array_slice($argv, 1);
    $result = [];
    while ($args) {
        $arg = array_shift($args);
        if (!str_starts_with($arg, '-')) {
            ensure(!isset($result[0]), "Unexpected argument: $arg");
            $result[] = $arg;
            continue;
        }
        [$key, $value] = array_pad(explode('=', $arg, 2), 2, null);
        $key = substr($key, 2);
        ensure(str_starts_with($arg, '--') && !isset($result[$key]), "Invalid option: $arg");
        if (in_array($key, $values, true)) {
            $value ??= array_shift($args);
            ensure($value !== null && !str_starts_with($value, '--'), "Missing value for --$key");
            $result[$key] = $value;
        } else {
            ensure(in_array($key, $flags, true) && $value === null, "Unknown option: $arg");
            $result[$key] = true;
        }
    }
    return $result;
}

function readJson(string $file): mixed
{
    return json_decode(file_get_contents($file), false, flags: JSON_THROW_ON_ERROR);
}

function writeJson(string $file, mixed $data): void
{
    file_put_contents(
        $file,
        json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
    );
}

function download(string $url, $output, int $limit): void
{
    if (str_starts_with($url, 'https://')) {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_FILE => $output,
                CURLOPT_FAILONERROR => true,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 8,
                CURLOPT_MAXFILESIZE_LARGE => $limit,
                CURLOPT_PROTOCOLS_STR => 'https',
                CURLOPT_REDIR_PROTOCOLS_STR => 'https',
            ]);
            ensure(curl_exec($curl) === true, 'Download failed: ' . curl_error($curl));
        } else {
            // The minimal macOS runtime uses the system TLS and certificate store.
            $command = [
                '/usr/bin/curl',
                '--proto',
                '=https',
                '--proto-redir',
                '=https',
                '-fsSL',
                '--max-time',
                '60',
                '--max-filesize',
                (string) $limit,
                $url,
            ];
            $process = proc_open($command, [STDIN, $output, STDERR], $pipes);
            ensure(proc_close($process) === 0, 'Download failed');
        }
    } else {
        ensure(str_starts_with($url, 'file://'), 'Release URLs must use HTTPS or an explicitly configured local file');
        $input = fopen(rawurldecode($url), 'rb');
        stream_copy_to_stream($input, $output, $limit + 1);
        fclose($input);
    }
    ensure(fstat($output)['size'] <= $limit, 'Download exceeds the size limit');
}

function directory(string $path): void
{
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
    }
}

function temporary(string $parent, string $prefix): string
{
    $path = $parent . '/' . $prefix . bin2hex(random_bytes(12));
    mkdir($path, 0700);
    return $path;
}

function removeTree(string $path): void
{
    if (is_link($path) || !is_dir($path)) {
        unlink($path);
        return;
    }
    foreach (new FilesystemIterator($path) as $item) {
        removeTree($item->getPathname());
    }
    rmdir($path);
}

function copyTree(string $source, string $target, ?callable $include = null): void
{
    directory($target);
    foreach (new FilesystemIterator($source) as $file) {
        if ($include && !$include($file)) {
            continue;
        }
        $path = $file->getPathname();
        $dest = $target . '/' . $file->getFilename();
        ensure(!$file->isLink(), "Symlink not supported: $path");
        if ($file->isDir()) {
            copyTree($path, $dest, $include);
        } else {
            ensure($file->isFile(), "Unsupported file: $path");
            copy($path, $dest);
            chmod($dest, $file->getPerms() & 0777);
        }
    }
}

function run(array $command, ?string $cwd = null): void
{
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $cwd);
    ensure(proc_close($process) === 0, "$command[0] failed");
}

function composerCommand(): array
{
    if (PHP_OS_FAMILY !== 'Windows') {
        return ['composer'];
    }
    // Resolve Composer before changing into the staging directory. Windows
    // installations ship a batch shim next to composer.phar or composer.
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $entry) {
        $dir = trim($entry, '"');
        if ($dir === '' || !is_dir($dir)) {
            continue;
        }
        foreach (['composer.bat', 'composer.cmd', 'composer.exe'] as $shim) {
            if (!is_file("$dir/$shim")) {
                continue;
            }
            foreach (['composer.phar', 'composer'] as $file) {
                if (is_file("$dir/$file")) {
                    return [PHP_BINARY, realpath("$dir/$file")];
                }
            }
            return [realpath("$dir/$shim")];
        }
    }
    throw new RuntimeException('Composer is required on PATH');
}

function stagePhpSdk(string $source, string $destination, bool $prebuilt): void
{
    copyTree("$source/src", "$destination/src");
    foreach (['Container.php', 'ContainerException.php', 'ContainerNotFoundException.php'] as $name) {
        if (is_file("$destination/src/$name")) {
            unlink("$destination/src/$name");
        }
    }
    copy("$source/autoload.php", "$destination/autoload.php");
    if ($prebuilt) {
        ensure(
            is_file("$source/vendor/composer/autoload_real.php"),
            'Prebuilt SDK is missing its Composer runtime dependencies',
        );
        copyTree("$source/vendor", "$destination/vendor");
        return;
    }
    foreach (['composer.json', 'composer.lock'] as $name) {
        copy("$source/$name", "$destination/$name");
    }
    run([
        ...composerCommand(),
        'install',
        '--no-dev',
        '--no-interaction',
        '--no-progress',
        '--prefer-dist',
        '--no-scripts',
        '--no-plugins',
    ], realpath($destination));
}
