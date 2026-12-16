<?php

declare(strict_types=1);

require_once __DIR__ . '/cli.php';

const POLL_US = 350_000;

function webConfig(string $project): ?object
{
    try {
        return readJson("$project/surface.web.json");
    } catch (Throwable) {
        return null; // Editors can briefly leave a partial file during a save.
    }
}

function snapshotFiles(string $project): array
{
    clearstatcache();
    $source = webConfig($project)->source ?? '.';
    $roots = [$project];
    if (is_string($source) && $source !== '.') {
        $path = realpath(str_starts_with($source, '/') ? $source : "$project/$source");
        if ($path && is_dir($path) && $path !== $project) {
            $roots[] = $path;
        }
    }
    $files = [];
    foreach ($roots as $root) {
        $tree = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $item) use ($root): bool {
                if ($item->isLink()) {
                    return false;
                }
                $name = $item->getFilename();
                if (!$item->isDir()) {
                    return !preg_match('/(\.log|\.sqlite3?|\.tmp|~)$/D', $name);
                }
                return (
                    !in_array(
                        $name,
                        ['.git', '.surface', 'vendor', 'node_modules', 'target', 'dist', 'storage', '__pycache__'],
                        true,
                    )
                    && !(
                        $item->getPath() === $root . DIRECTORY_SEPARATOR . 'var'
                        && in_array($name, ['cache', 'log', 'sessions'], true)
                    )
                    && !($item->getPath() === $root . DIRECTORY_SEPARATOR . 'bootstrap' && $name === 'cache')
                );
            },
        );
        foreach (new RecursiveIteratorIterator(
            $tree,
            flags: RecursiveIteratorIterator::CATCH_GET_CHILD,
        ) as $path => $item) {
            $stat = @stat($path);
            if (!$stat || !$item->isFile()) {
                continue;
            }
            // PHP timestamps have one-second precision. Catch same-size edits too.
            $files[$path] = [
                $stat['mtime'],
                $stat['size'],
                $stat['ino'],
                $stat['size'] <= 1048576 ? @hash_file('xxh3', $path) : null,
            ];
        }
    }
    return $files;
}

function onInterrupt(callable $callback): void
{
    if (function_exists('pcntl_async_signals')) {
        pcntl_async_signals(true);
        pcntl_signal(SIGINT, $callback);
        pcntl_signal(SIGTERM, $callback);
    } elseif (function_exists('sapi_windows_set_ctrl_handler')) {
        sapi_windows_set_ctrl_handler($callback);
    }
}

function launchProcess(array $command, array $descriptors, &$pipes, ?string $cwd = null)
{
    if (function_exists('posix_setsid') && function_exists('pcntl_exec')) {
        // Start the session in the child, before exec, to include launcher descendants.
        array_unshift(
            $command,
            PHP_BINARY,
            '-r',
            'if (posix_setsid() < 0) exit(1); pcntl_exec($argv[1], array_slice($argv, 2)); exit(1);',
            '--',
        );
    } elseif (PHP_OS_FAMILY === 'Linux') {
        array_unshift($command, 'setsid');
    }
    $process = proc_open($command, $descriptors, $pipes, $cwd, options: ['create_process_group' => true]);
    return $process;
}

function stopProcess(&$process): void
{
    if (!$process) {
        return;
    }
    $status = proc_get_status($process);
    if ($status['running']) {
        $pid = $status['pid'];
        if ($pid <= 0) {
            proc_terminate($process);
        } elseif (PHP_OS_FAMILY === 'Windows') {
            $taskkill = getenv('SystemRoot') . '\\System32\\taskkill.exe';
            $kill = proc_open([$taskkill, '/PID', (string) $pid, '/T', '/F'], [
                STDIN, ['file', 'NUL', 'w'], ['file', 'NUL', 'w'],
            ], $pipes);
            if (!$kill || proc_close($kill) !== 0) {
                proc_terminate($process);
            }
        } else {
            $signal = static function (int $sig) use ($pid, $process): void {
                if (function_exists('posix_kill')) {
                    if (!posix_kill(-$pid, $sig)) {
                        proc_terminate($process, $sig);
                    }
                } else {
                    $kill = proc_open(['/bin/kill', "-$sig", '--', "-$pid"], [
                        STDIN, STDOUT, ['file', '/dev/null', 'w'],
                    ], $pipes);
                    if (!$kill || proc_close($kill) !== 0) {
                        proc_terminate($process, $sig);
                    }
                }
            };
            $signal(15);
            for ($i = 0; $i < 80 && proc_get_status($process)['running']; ++$i) {
                usleep(50_000);
            }
            if (proc_get_status($process)['running']) {
                $signal(9);
            }
        }
    }
    proc_close($process);
    $process = null;
}

if (realpath($argv[0]) !== __FILE__) {
    return;
}
$deploy = $argv[1] === '--deploy';
$index = $deploy ? 2 : 1;
$project = realpath($argv[$index]);
$command = array_slice($argv, $index + 2);
ensure($project && $command && $argv[$index + 1] === '--', 'Expected a project directory and launch command');
ensure(
    is_file("$project/app.php") || is_file("$project/surface.web.json"),
    'Project must contain app.php or surface.web.json',
);
$state = null;
putenv('SURFACE_RELOAD_STATE_FILE');
if (!$deploy && (!is_file("$project/surface.web.json") || (webConfig($project)->mode ?? '') === 'hybrid')) {
    $state = temporary(sys_get_temp_dir(), 'surface-reload-');
    putenv("SURFACE_RELOAD_STATE_FILE=$state/signals.json");
}
$process = null;
$running = true;
onInterrupt(static function () use (&$running): void {
    $running = false;
});
try {
    $previous = snapshotFiles($project);
    echo "SurfacePHP live reload enabled. Ctrl+C to stop.\n";
    $launch = static fn() => launchProcess($command, [STDIN, STDOUT, STDERR], $pipes);
    $process = $launch();
    while ($running) {
        usleep(POLL_US);
        $current = snapshotFiles($project);
        if ($previous != $current) {
            do {
                $previous = $current;
                usleep(POLL_US);
                $current = snapshotFiles($project);
            } while ($running && $previous != $current);
            if (!$running) {
                break;
            }
            echo "Source changed; reloading application...\n";
            stopProcess($process);
            $process = $launch();
        } elseif ($process && !($status = proc_get_status($process))['running']) {
            stopProcess($process);
            if ($status['exitcode'] !== 0) {
                echo "Application exited with an error; waiting for source changes.\n";
            } elseif (!$deploy) {
                break;
            }
        }
    }
} finally {
    stopProcess($process);
    if ($state) {
        removeTree($state);
    }
}
exit($running ? 0 : 130);
