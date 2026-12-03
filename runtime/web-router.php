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
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && hash_equals('/__surface_launch/' . $surfaceToken, $surfaceUri)) {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    setcookie($surfaceCookie, $surfaceToken, [
        'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    ]);
    header('Location: /', true, 303);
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
chdir($surfacePublic);
require $surfaceEntry;
