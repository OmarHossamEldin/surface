<?php

declare(strict_types=1);

session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/submit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    $message = $_POST['message'] ?? '';
    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf'], $token)
        || !is_string($message)
        || trim($message) === ''
        || strlen($message) > 200
    ) {
        http_response_code(400);
        exit('Invalid form submission');
    }
    $_SESSION['message'] = $message;
    $_SESSION['submissions'] = ($_SESSION['submissions'] ?? 0) + 1;
    header('Location: /', replace: true, response_code: 303);
    exit();
}

if ($path !== '/') {
    http_response_code(404);
    exit('Not found');
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, encoding: 'UTF-8');
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Surface Web Mode</title>
    <link rel="stylesheet" href="/assets/app.css">
    <script src="/assets/app.js" defer></script>
</head>
<body>
    <main>
        <h1>Surface Web Mode</h1>
        <p id="frontend">Frontend pending</p>
        <form action="/submit" method="post">
            <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
            <label for="message">Message (required)</label>
            <input id="message" name="message" type="text" maxlength="200" required>
            <button type="submit">Save</button>
        </form>
        <p>Saved: <?= escape($_SESSION['message'] ?? 'none') ?></p>
        <p>Submissions: <?= (int) ($_SESSION['submissions'] ?? 0) ?></p>
    </main>
</body>
</html>
