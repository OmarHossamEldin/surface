<?php

declare(strict_types=1);

require __DIR__ . '/support.php';
require_once ROOT . '/scripts/plugins.php';
require ROOT . '/autoload.php';

use Surface\App;
use Surface\DevClient;
use Surface\PreviewPlugins;

final class DevClientProbe
{
    public static array $calls = [];
    public static string $code = '';
}

function surface_native_call(string $plugin, string $operation, string $json): string
{
    if ($plugin === 'qr_scanner' && $operation === 'scan') {
        return json_encode(['ok' => true, 'value' => DevClientProbe::$code], JSON_THROW_ON_ERROR);
    }
    DevClientProbe::$calls[] = "$plugin.$operation";
    ensure($plugin === 'fixture' && $operation === 'read', 'Unexpected native operation');
    return '{"ok":true,"value":"device-result"}';
}

$dir = workspace('dev-client');
$sdk = "$dir/sdk";
$project = "$dir/project";
directory($sdk);
directory("$project/vendor/composer");
symlink(realpath(ROOT), "$sdk/sdk");
symlink(PHP_BINARY, "$sdk/php.bin");
foreach (['cli.php', 'preview-server.php', 'preview-worker.php', 'watch-project.php'] as $script) {
    copy(ROOT . "/scripts/$script", "$sdk/$script");
}
copy(ROOT . '/scripts/surface-cli.sh', "$sdk/surface");
chmod("$sdk/surface", 0755);
$source = <<<'PHP'
    <?php
    use Surface\{App, Native, Signal, Text};
    $client = new Surface\DevHttpClient(new GuzzleHttp\Client([
        'handler' => new GuzzleHttp\Handler\MockHandler([new GuzzleHttp\Psr7\Response(204)]),
    ]));
    $client->sendRequest(new GuzzleHttp\Psr7\Request('GET', 'https://example.org/private-path?secret=private-query'));
    $secret = new Signal('private-signal', key: 'session');
    $result = new Signal('pending', key: false);
    Native::request('fixture', 'read')->then(static fn($value) => $result->set($value));
    App::run(static fn() => new Text('result', 'First: ' . $result->get()));
    PHP;
file_put_contents("$project/app.php", $source);
writeJson("$project/composer.json", ['extra' => ['surfacephp' => ['devClient' => ['fixture' => ['read']]]]]);
writeJson("$project/vendor/composer/installed.json", [
    'packages' => [['name' => 'example/fixture', 'extra' => ['surfacephp' => ['plugin' => 'fixture']]]],
]);
directory("$dir/client/src");
copy(ROOT . '/src/DevClient.php', "$dir/client/src/DevClient.php");
stageDevClient($project, "$dir/client", 'Example (Dev)');
ensure(
    file_get_contents("$dir/client/src/DevClient.php") === file_get_contents(ROOT . '/src/DevClient.php'),
    'Unexpected bundled launcher',
);
$launcherDir = "$project/vendor/surfacephp/dev-client/src";
directory($launcherDir);
$customLauncher = "<?php\n// project launcher\n";
file_put_contents("$launcherDir/DevClient.php", $customLauncher);
$metadata = readJson("$project/vendor/composer/installed.json");
$metadata->packages[] = (object) ['name' => 'surfacephp/dev-client'];
writeJson("$project/vendor/composer/installed.json", (array) $metadata);
directory("$dir/custom/src");
copy(ROOT . '/src/DevClient.php', "$dir/custom/src/DevClient.php");
stageDevClient($project, "$dir/custom", 'Custom (Dev)');
ensure(file_get_contents("$dir/custom/src/DevClient.php") === $customLauncher, 'Custom launcher not staged');
ensure(
    !str_contains(file_get_contents("$dir/custom/app/dev.php"), 'surfacephp/dev-client'),
    'Launcher registered as plugin',
);
putenv('SURFACE_AUTOLOAD=' . ROOT . '/autoload.php');
require "$dir/client/app/dev.php";
ensure(!str_contains(App::snapshot(), 'dev-scan'), 'QR control shown without a scanner');
ensure(str_contains(App::dispatch('dev-manual', 'click'), 'dev-connect'), 'Manual pairing unavailable');
App::dispatch('dev-back', 'click');
ensure(str_contains(App::dispatch('dev-setup', 'click'), 'adb reverse'), 'USB help missing');
ensure(str_contains(App::dispatch('dev-local', 'click'), '127.0.0.1:8765'), 'Missing USB address');
foreach ([new PreviewPlugins(), new PreviewPlugins([]), new PreviewPlugins(['fixture' => []])] as $stock) {
    $snapshot = (object) ['calls' => [(object) [
        'id' => 'test',
        'method' => 'Preview.plugin',
        'arguments' => ['fixture', 'read', new stdClass()],
    ]]];
    $blocked = null;
    $stock->process($snapshot, static function ($response) use (&$blocked) {
        $blocked = $response;
    });
    ensure($blocked['ok'] === false && !DevClientProbe::$calls, 'The default preview permissions were widened');
}
foreach (['https://example.com:80', 'http://8.8.8.8:8765', 'http://127.0.0.1:8765/path'] as $bad) {
    try {
        DevClient::pairing(
            'surfacego://connect?' . http_build_query(['server' => $bad, 'token' => str_repeat('a', 43)]),
        );
        throw new RuntimeException('Invalid pairing accepted');
    } catch (InvalidArgumentException) {
    }
}
$process = proc_open(
    [$sdk . '/surface', 'dev', $project, '--port', '0', '--inspect'],
    [STDIN, ['pipe', 'w'], ['file', "$dir/inspect.log", 'w']],
    $pipes,
);
try {
    $url = trim(substr(fgets($pipes[1]), strlen('Surface Go: ')));
    $token = trim(substr(fgets($pipes[1]), strlen('Pairing token: ')));
    $code = 'surfacego://connect?' . http_build_query(['server' => $url, 'token' => $token]);
    ensure(DevClient::pairing($code) === [$url, $token], 'Pairing did not round trip');
    DevClientProbe::$code = $code;
    DevClient::run('QR test', ['qr_scanner' => null, 'fixture' => ['read']]);
    ensure(str_contains(App::snapshot(), 'dev-scan'), 'Missing QR control');
    ensure(str_contains(App::snapshot(), 'dev-qr-icon'), 'Missing QR icon');
    ensure(str_contains(App::dispatch('dev-plugins', 'click'), 'fixture'), 'Missing native plugin list');
    App::dispatch('dev-back', 'click');
    App::dispatch('dev-scan', 'press');
    ensure(str_contains(App::tick() ?? '', 'dev-connect'), 'Scan must wait for user confirmation');
    $snapshot = App::dispatch('dev-connect', 'click');
    ensure(str_contains($snapshot, 'Dev Client') && !str_contains($snapshot, $token), 'Failed to pair');
    until(fn() => str_contains(App::tick() ?? '', 'First: device-result'), 'preview plugin response', 8);
    ensure(DevClientProbe::$calls === ['fixture.read'], 'Unexpected plugin dispatch count');
    file_put_contents("$project/app.php", str_replace('First:', 'Reloaded:', $source));
    until(fn() => str_contains(App::tick() ?? '', 'Reloaded: device-result'), 'hot reload', 8);
    $home = json_decode($snapshot)->root->children[0]->children[1]->id;
    $launcher = App::dispatch($home, 'click');
    ensure(str_contains($launcher, 'dev-scan') && !str_contains($launcher, $token), 'Home not restored');
    ensure(!str_contains(App::dispatch('dev-manual', 'click'), $token), 'Pairing token persisted');
} finally {
    stopTest($process);
}
$logs = file_get_contents("$dir/inspect.log");
foreach ([
    '[UI] text #result',
    '[State] key:session',
    '[HTTP] GET example.org → 204',
    'DEV: snapshot',
    'fixture.read completed',
] as $marker) {
    ensure(str_contains($logs, $marker), "Missing inspector output: $marker");
}
ensure(!str_contains($logs, 'private-') && !str_contains($logs, $token), 'Private values reached the inspector');
echo "Dev Client pairing, native permissions, request dispatch, hot reload and Home passed\n";
