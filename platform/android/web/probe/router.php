<?php
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/static.txt') {
    return false;
}
require __DIR__ . '/public/index.php';
