<?php

declare(strict_types=1);

require_once __DIR__ . '/../scripts/build.php';

function workspace(string $prefix = 'test'): string
{
    $dir = temporary(sys_get_temp_dir(), "surface-$prefix-");
    register_shutdown_function(static function () use ($dir) {
        if (is_dir($dir)) {
            removeTree($dir);
        }
    });
    return $dir;
}

function until(callable $probe, string $description, float $timeout = 30, int $interval = 250000): mixed
{
    $deadline = microtime(true) + $timeout;
    do {
        clearstatcache();
        if ($result = $probe()) {
            return $result;
        }
        usleep($interval);
    } while (microtime(true) < $deadline);
    throw new RuntimeException("Timed out: $description");
}

function stopTest($process): void
{
    if (proc_get_status($process)['running']) {
        proc_terminate($process);
        for ($i = 0; $i < 100 && proc_get_status($process)['running']; ++$i) {
            usleep(50000);
        }
        if (proc_get_status($process)['running']) {
            proc_terminate($process, 9);
        }
    }
    proc_close($process);
}

function startPreview(string $sdk, string $project, int $port = 0): array
{
    $server = proc_open([$sdk, 'go', $project, '--port', (string) $port], [STDIN, ['pipe', 'w'], STDERR], $pipes);
    $url = trim(substr(fgets($pipes[1]), strlen('Surface Go: ')));
    $token = trim(substr(fgets($pipes[1]), strlen('Pairing token: ')));
    ensure(
        str_starts_with($url, 'http://127.0.0.1:') && parse_url($url, PHP_URL_PORT) && strlen($token) === 43,
        'Invalid pairing details',
    );
    return [$server, $url, $token, $pipes];
}

function previewRequest(
    string $url,
    #[SensitiveParameter]
    string $token,
    string $protocol = '',
    string $features = '',
    string $action = 'snapshot',
    bool $readUntilEof = false,
): array {
    $headers = ["Authorization: Bearer $token", 'Content-Type: application/json'];
    if ($protocol !== '') {
        $headers[] = "Surface-Preview-Protocol: $protocol";
    }
    $headers[] = "Surface-Preview-Features: $features";
    $curl = curl_init("$url/preview");
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_IGNORE_CONTENT_LENGTH => $readUntilEof,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode(compact('action')),
    ]);
    $response = curl_exec($curl);
    ensure($response !== false, curl_error($curl));
    [$head, $body] = explode("\r\n\r\n", $response, 2);
    preg_match('/Surface-Preview-Protocol: (\d+)/i', $head, $match);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    return [$status, $match[1] ?? null, $status === 200 ? json_decode($body, true, flags: JSON_THROW_ON_ERROR) : null];
}
