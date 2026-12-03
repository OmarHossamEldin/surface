<?php
// WebView requests stay local, including form submissions, frames and fetches.
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; base-uri 'self'; object-src 'none'");
return require __DIR__ . '/web-router.php';
