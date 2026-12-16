<?php

declare(strict_types=1);

require is_file(__DIR__ . '/../cli.php') ? __DIR__ . '/../cli.php' : __DIR__ . '/../../scripts/cli.php';

[, $action, $stage, $template] = $argv;
$files = [];
// Gradle packages AAR JNI binaries itself. Record the exact bytes for the
// same post-signing verification used for our own staged libraries.
if ($action === 'append' && is_file("$stage/maven.json")) {
    $unsigned = new ZipArchive();
    ensure($unsigned->open("$stage/unaligned.apk") === true, 'Cannot read Gradle APK');
    for ($i = 0; $i < $unsigned->numFiles; ++$i) {
        $entry = $unsigned->getNameIndex($i);
        if (!str_starts_with($entry, 'lib/')) {
            continue;
        }
        ensure(preg_match('~^lib/(arm64-v8a|x86_64)/lib[\w.+-]+\.so$~D', $entry) === 1
            && is_dir(dirname("$stage/$entry")) && !file_exists("$stage/$entry"), "Unexpected JNI library: $entry");
        $bytes = $unsigned->getFromIndex($i);
        ensure($bytes !== false && file_put_contents("$stage/$entry", $bytes) === strlen($bytes), "Cannot stage $entry");
        ensure($unsigned->deleteIndex($i), "Cannot transfer $entry");
    }
    ensure($unsigned->close(), 'Cannot update Gradle APK');
}
$includeAssets = $action !== 'append' || is_dir("$stage/libraries");
foreach ($includeAssets ? ['lib', 'assets'] : ['lib'] as $directory) {
    $tree = new RecursiveDirectoryIterator("$stage/$directory", FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($tree) as $path => $item) {
        if ($item->isFile()) {
            $files[substr($path, strlen($stage) + 1)] = $path;
        }
    }
}
if (is_dir("$stage/java-resources")) {
    $root = "$stage/java-resources/";
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $path => $item) {
        $name = substr($path, strlen($root));
        ensure(!isset($files[$name]) && !preg_match('~^(lib/|assets/|classes\d*\.dex$|AndroidManifest.xml$|resources\.arsc$)~', $name),
            "Reserved Java resource: $name");
        $files[$name] = $path;
    }
}
$base = glob("$template/classes*.dex");
foreach ($base as $path) {
    $files[basename($path)] = $path;
}
$index = count($base) + 1;
foreach ($template === "$stage/dex" ? [] : glob("$stage/dex/classes*.dex") as $path) {
    $files["classes$index.dex"] = $path;
    ++$index;
}
$apk = new ZipArchive();
if ($action === 'append') {
    ensure($apk->open("$stage/unaligned.apk") === true, 'Cannot open APK');
    $stored = is_file("$stage/stored-assets.txt")
        ? array_flip(file("$stage/stored-assets.txt", FILE_IGNORE_NEW_LINES)) : [];
    foreach ($files as $name => $path) {
        ensure($apk->locateName($name) === false, "Duplicate APK entry: $name");
        ensure($apk->addFile($path, $name), "Cannot add $name");
        if (isset($stored[$name])) {
            ensure($apk->setCompressionName($name, ZipArchive::CM_STORE), "Cannot store $name");
        }
    }
    ensure($apk->close(), 'Cannot write APK');
    exit();
}
[, , , , $output, $aapt] = $argv;
ensure($apk->open($output, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true, 'Corrupt APK');
$dex = [];
for ($i = 0; $i < $apk->numFiles; ++$i) {
    $entry = $apk->statIndex($i);
    $name = $entry['name'];
    // A debug runtime alone can exceed half of PHP's default memory limit.
    $stream = $apk->getStreamIndex($i);
    ensure(is_resource($stream), "Cannot read APK entry: $name");
    $crc = hash_init('crc32b');
    $digest = isset($files[$name]) ? hash_init('sha256') : null;
    while (!feof($stream)) {
        $chunk = fread($stream, 65536);
        ensure($chunk !== false && ($chunk !== '' || feof($stream)), "Cannot read $name");
        hash_update($crc, $chunk);
        if ($digest) {
            hash_update($digest, $chunk);
        }
    }
    fclose($stream);
    ensure(hexdec(hash_final($crc)) === $entry['crc'], "Corrupt APK entry: $name");
    if (str_starts_with($name, 'lib/') && str_ends_with($name, '.so')) {
        ensure(isset($files[$name]), "Unexpected library: $name");
    }
    if (isset($files[$name])) {
        ensure(hash_final($digest) === hash_file('sha256', $files[$name]), "Changed: $name");
        unset($files[$name]);
    }
    if (preg_match('/^classes\d*\.dex$/D', $name)) {
        $dex[] = $apk->getFromIndex($i);
    }
}
ensure(!$files, 'Missing APK entries: ' . implode(', ', array_keys($files)));
foreach (readJson("$stage/assets/surface-plugins.json") as $class) {
    $descriptor = 'L' . str_replace('.', '/', $class) . ';';
    ensure(array_any($dex, fn($contents) => str_contains($contents, $descriptor)), "Missing Java plugin class: $class");
}
$process = proc_open([$aapt, 'dump', 'permissions', $output], [STDIN, ['pipe', 'w'], STDERR], $pipes);
$dump = stream_get_contents($pipes[1]);
fclose($pipes[1]);
ensure(proc_close($process) === 0, 'Cannot inspect APK permissions');
preg_match_all("/uses-permission: name='([^']+)'/", $dump, $matches);
$manifest = new DOMDocument();
$manifest->load("$stage/AndroidManifest.xml");
$expected = [];
foreach ($manifest->getElementsByTagName('uses-permission') as $node) {
    $expected[] = $node->getAttributeNS('http://schemas.android.com/apk/res/android', 'name');
}
ensure(!array_diff($expected, $matches[1]) && !array_diff($matches[1], $expected), 'Unexpected APK permissions');
echo "APK payload verified: $apk->numFiles entries\n";
