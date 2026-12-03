<?php
session_start();
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/redirect') {
    header('Location: /result', true, 303);
    exit;
}
header('Content-Type: text/plain; charset=utf-8');
if ($path === '/submit') {
    $_SESSION['value'] = $_POST['value'] ?? null;
    http_response_code(201);
    echo $_SERVER['REQUEST_METHOD'], ':', file_get_contents('php://input'), ':', $_SESSION['value'];
} elseif ($path === '/result') {
    echo 'session:', $_SESSION['value'] ?? 'missing';
} elseif ($path === '/probe') {
    echo 'SurfacePHP WebView ready ', PHP_VERSION, ' ', PHP_SAPI;
} else {
    http_response_code(404);
}
