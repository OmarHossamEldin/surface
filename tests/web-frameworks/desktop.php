<?php
declare(strict_types=1);
require __DIR__.'/server.php';
$public = realpath(ROOT.'/tests/fixtures/web/public');
$dir = workspace('web');
$address = freeAddress();
$token = bin2hex(random_bytes(32));
$env = ['SURFACE_WEB_HOST' => $address, 'SURFACE_WEB_TOKEN' => $token, 'SURFACE_WEB_ENTRY' => "$public/index.php", 'SURFACE_WEB_PUBLIC' => $public];
$server = proc_open([PHP_BINARY, '-n', '-d', 'session.save_path='.str_replace('\\', '/', $dir), '-S', $address, '-t', $public,
    ROOT.'/runtime/web-router.php'], [STDIN, STDOUT, STDERR], $pipes, null, $env + getenv());
try {
    waitServer($server, $address);
    putenv("SURFACE_TEST_URL=http://$address/__surface_launch/$token");
    putenv("SURFACE_TEST_PROFILE=$dir");
    putenv('SURFACE_TEST_SCRIPT='.file_get_contents(__DIR__.'/desktop.js'));
    $probe = proc_open(array_slice($argv, 1), [STDIN, STDOUT, STDERR], $pipes);
    try {
        $status = until(function () use ($probe) {
            $status = proc_get_status($probe);
            return $status['running'] ? null : $status;
        }, 'WebView host', 90);
        ensure($status['exitcode'] === 0, 'WebView host failed');
    } finally {
        stopTest($probe);
    }
} finally {
    stopTest($server);
}
