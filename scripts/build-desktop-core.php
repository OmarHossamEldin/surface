<?php

declare(strict_types=1);

require __DIR__ . '/prepare-nsh.php';

$args = options(['target', 'profile'], ['without-webview']);
$linux = PHP_OS_FAMILY === 'Linux';
$windows = PHP_OS_FAMILY === 'Windows';
$mac = PHP_OS_FAMILY === 'Darwin';
ensure($linux || !isset($args['without-webview']), '--without-webview requires Linux');
$binary = $windows ? 'surface-app' : 'surface';
$profile = $args['profile'] ?? 'release';
$target = getenv('CARGO_TARGET_DIR') ?: 'target';
$paths = json_encode(overlays('', $linux), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$command = [
    'cargo',
    '--config',
    "paths=$paths",
    $mac ? 'rustc' : 'build',
    '--locked',
    '--no-default-features',
    '--profile',
    $profile,
    '--bin',
    $binary,
];
if (isset($args['target'])) {
    $target .= '/' . $args['target'];
    array_push($command, '--target', $args['target']);
}
if ($mac) {
    array_push($command, '--', '-C', 'link-arg=-Wl,-rpath,@executable_path/../Frameworks');
} elseif ($linux && !isset($args['without-webview'])) {
    array_push($command, '--features', 'linux-webview');
}
if (!getenv('CARGO_BUILD_JOBS')) {
    putenv('CARGO_BUILD_JOBS=1');
}
run($command, ROOT);
$folder = $profile === 'dev' ? 'debug' : $profile;
$source = "$target/$folder/$binary" . ($windows ? '.exe' : '');
if (!preg_match('~^(?:/|[A-Za-z]:)~', $source)) {
    $source = ROOT . '/' . $source;
}
copy($source, $args[0]);
chmod($args[0], 0755);
