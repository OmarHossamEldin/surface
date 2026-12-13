<?php

declare(strict_types=1);

header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Surface Hybrid</title>
<h1>Local PHP page</h1>
<p><?= htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8') ?></p>
<button id="home" type="button">Return to native</button>
<script src="/page.js"></script>
</html>
