<?php

declare(strict_types=1);

require __DIR__ . '/support.php';

$dir = workspace('go-repack');
chdir($dir);
mkdir('apps/surface-go', 0755, true);
$prefix = 'assets/surface-app/app/project/';
$zip = new ZipArchive();
ensure($zip->open('original.apk', ZipArchive::CREATE) === true, 'Cannot create fixture');
foreach (['app.php', 'removed.php', 'vendor/autoload.php', 'branding/logo.svg'] as $file) {
    $zip->addFromString($prefix . $file, 'original');
}
$zip->addFromString('META-INF/CERT.SF', 'obsolete');
$zip->addFromString('lib/arm64-v8a/libnsh.so', 'native');
$zip->close();
file_put_contents('apps/surface-go/app.php', 'updated');
file_put_contents('apps/surface-go/new.php', 'added');
file_put_contents('files', "app.php\0new.php\0");
run([PHP_BINARY, ROOT . '/scripts/repack-go.php', 'original.apk', 'files']);
ensure($zip->open('original.apk') === true, 'Invalid repacked archive');
ensure($zip->getFromName($prefix . 'app.php') === 'updated', 'Old entrypoint');
ensure($zip->getFromName($prefix . 'new.php') === 'added', 'Missing new file');
ensure($zip->getFromName($prefix . 'removed.php') === false, 'Removed PHP survived');
ensure($zip->getFromName('META-INF/CERT.SF') === false, 'Expired signature survived');
ensure($zip->getFromName($prefix . 'vendor/autoload.php') === 'original', 'Vendor changed');
ensure($zip->getFromName($prefix . 'branding/logo.svg') === 'original', 'Asset changed');
ensure($zip->getFromName('lib/arm64-v8a/libnsh.so') === 'native', 'Runtime changed');
$zip->close();
chdir(ROOT);
echo "Surface Go repack checks passed\n";
