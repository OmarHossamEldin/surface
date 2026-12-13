<?php
// Router for the private Surface web server. Never install this on a public server.
$surfaceHost = getenv('SURFACE_WEB_HOST');
$surfaceToken = getenv('SURFACE_WEB_TOKEN');
$surfaceEntry = getenv('SURFACE_WEB_ENTRY');
$surfacePublic = getenv('SURFACE_WEB_PUBLIC');
$surfaceCookie = 'surface_' . substr($surfaceToken, 0, 24);

if (!$surfaceHost || !$surfaceToken || !$surfaceEntry || !$surfacePublic
    || ($_SERVER['HTTP_HOST'] ?? '') !== $surfaceHost) {
    http_response_code(403);
    exit;
}

$surfaceUri = $_SERVER['REQUEST_URI'] ?? '/';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && hash_equals('/__surface_launch/' . $surfaceToken, explode('?', $surfaceUri, 2)[0])) {
    $target = $_GET['to'] ?? '/';
    if (!is_string($target) || !str_starts_with($target, '/') || str_starts_with($target, '//')
        || preg_match('/[\x00-\x20\x7f\\\\]/', $target) || str_starts_with($target, '/__surface_launch/')) {
        http_response_code(400);
        exit;
    }
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    setcookie($surfaceCookie, $surfaceToken, [
        'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    ]);
    header('Location: ' . $target, true, 303);
    exit;
}
if (!is_string($_COOKIE[$surfaceCookie] ?? null)
    || !hash_equals($surfaceToken, $_COOKIE[$surfaceCookie])) {
    http_response_code(403);
    exit;
}
unset($_COOKIE[$surfaceCookie]);

$surfaceOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
$surfaceFetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
if (($surfaceOrigin !== null && $surfaceOrigin !== 'http://' . $surfaceHost)
    || ($surfaceFetchSite !== null && !in_array($surfaceFetchSite, ['same-origin', 'none'], true))) {
    http_response_code(403);
    exit;
}

$surfacePath = rawurldecode(explode('?', $surfaceUri, 2)[0]);
$surfaceSegments = explode('/', trim($surfacePath, '/'));
foreach ($surfaceSegments as $surfaceSegment) {
    if ($surfaceSegment !== '' && str_starts_with($surfaceSegment, '.')) {
        http_response_code(404);
        exit;
    }
}
$surfaceFile = str_contains($surfacePath, "\0") ? false : realpath($surfacePublic . $surfacePath);
if ($surfacePath !== '/' && $surfaceFile !== false
    && str_starts_with($surfaceFile, $surfacePublic . DIRECTORY_SEPARATOR)
    && is_file($surfaceFile)
    && !preg_match('/\.(?:php[0-9]*|phtml|phar|inc|env|ini|log|sql|sqlite3?|db|lock)$/i', $surfacePath)
    && !preg_match('/\.(?:php[0-9]*|phtml|phar|inc|env|ini|log|sql|sqlite3?|db|lock)$/i', $surfaceFile)) {
    return false; // PHP's own static HTTP handler (MIME types, HEAD, etc.).
}

// Match front-controller variables supplied by conventional web servers.
$_SERVER['DOCUMENT_ROOT'] = $surfacePublic;
$_SERVER['SCRIPT_FILENAME'] = $surfaceEntry;
$_SERVER['SCRIPT_NAME'] = substr($surfaceEntry, strlen($surfacePublic));
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
unset($_SERVER['PATH_INFO'], $_SERVER['PATH_TRANSLATED']);
if (getenv('SURFACE_WEB_SOCKET') && PHP_OS_FAMILY === 'Linux') {
    function surface_native_call(string $plugin, string $operation, string $payload): string
    {
        $request = json_encode([
            'version' => \Surface\Protocol::WEB,
            'plugin' => $plugin,
            'operation' => $operation,
            'payload' => json_decode($payload, false, 512, JSON_THROW_ON_ERROR),
        ], JSON_THROW_ON_ERROR) . "\n";
        if (strlen($request) > 1048576) {
            throw new LengthException('Web plugin request exceeds 1 MiB.');
        }
        $stream = stream_socket_client('unix://' . getenv('SURFACE_WEB_SOCKET'), $errno, $message, 2);
        if (!$stream) {
            throw new RuntimeException('Web plugin host is unavailable.');
        }
        try {
            stream_set_timeout($stream, 30);
            for ($offset = 0; $offset < strlen($request); $offset += $written) {
                $written = fwrite($stream, substr($request, $offset));
                if (!$written) {
                    throw new RuntimeException('Web plugin request interrupted.');
                }
            }
            $response = fgets($stream, 8388609);
            if (!$response || !str_ends_with($response, "\n")) {
                throw new RuntimeException('Incomplete or oversized Web plugin response.');
            }
            return $response;
        } finally {
            fclose($stream);
        }
    }
}
chdir($surfacePublic);
require $surfaceEntry;
