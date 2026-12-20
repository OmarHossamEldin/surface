<?php

declare(strict_types=1);

require __DIR__ . '/support.php';
$dir = workspace();
file_put_contents("$dir/app.php", <<<'APP'
    <?php
    require getenv('SURFACE_AUTOLOAD');
    Surface\App::run(new Surface\Text('title', 'Hello'));
    APP);
[$server, $url, $token, $pipes] = startPreview($argv[1], $dir);
try {
    ensure(previewRequest($url, 'wrong', '9')[0] === 401, 'Authentication must precede negotiation');
    ensure(array_slice(previewRequest($url, $token, '9'), 0, 2) === [426, '1'], 'Missing upgrade response');
    // The first snapshot spawns a worker. It must not keep the HTTP response open.
    ensure(previewRequest($url, $token, readUntilEof: true)[2]['ok'], 'Legacy client rejected');
    ensure(array_slice(previewRequest($url, $token, '2, 1'), 0, 2) === [200, '1'], 'Protocol negotiation failed');
    file_put_contents("$dir/app.php", <<<'APP'
        <?php
        require getenv('SURFACE_AUTOLOAD');
        Surface\Screen::keepAwake(true);
        Surface\App::run(fn() => new Surface\Text('screen', Surface\App::screen()?->breakpoint() ?? 'Starting'));
        APP);
    until(
        function () use ($url, $token) {
            $reply = previewRequest($url, $token, '1', '', 'tick')[2];
            return (
                !$reply['ok']
                && str_contains($reply['error'], 'Update Surface Go')
                && str_contains($reply['error'], 'App::screen()')
            );
        },
        'Missing adaptive API check',
        5,
        100000,
    );
    for ($i = 0; $i < 2; ++$i) {
        ensure(
            str_contains(previewRequest($url, $token, '1', 'adaptive-ui')[2]['error'], 'Screen.keepAwake'),
            'Lost pending call',
        );
    }
    $features = 'adaptive-ui, window-controls';
    $snapshot = previewRequest($url, $token, '1', $features)[2]['snapshot'];
    ensure($snapshot['watchScreen'] && $snapshot['calls'][0]['method'] === 'Screen.keepAwake', 'Missing screen state');
    ensure(!isset(previewRequest($url, $token, '1', $features)[2]['snapshot']['calls']), 'Duplicate calls');
    echo "Preview protocol, authentication and reload passed\n";
} finally {
    stopTest($server);
}
