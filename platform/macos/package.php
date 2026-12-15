<?php

declare(strict_types=1);

require __DIR__ . '/plugins.php';

[, $template, $source, $output] = $argv;
$project = realpath($source);
ensure(
    $project && is_file("$project/app.php") && !file_exists("$project/surface.web.json"),
    'Expected a native project containing app.php',
);
ensure(str_ends_with($output, '.app') && !file_exists($output) && !is_link($output), 'Output must be a new .app path');
$identifier = getenv('SURFACE_MACOS_APP_ID') ?: 'dev.surfacephp.app';
ensure((bool) preg_match('/^[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+$/D', $identifier), 'Invalid SURFACE_MACOS_APP_ID');
$label = getenv('SURFACE_MACOS_LABEL') ?: basename($output, '.app');
directory(dirname($output));
$temp = temporary(realpath(dirname($output)), '.surface-build-');
try {
    $build = $temp . '/' . basename($output);
    copyTree($template, $build);
    $core = __DIR__ . '/surface-core.bin';
    $minimal = getenv('SURFACE_FULL_RUNTIME') !== '1' && is_file($core) && !nativeFeatures($project);
    if ($minimal) {
        copy($core, "$build/Contents/MacOS/surface.bin");
    }
    $plugins = "$build/Contents/Frameworks/plugins";
    stagePlugins($project, 'macos/' . php_uname('m'), $plugins, __DIR__ . '/plugins');
    foreach (glob("$plugins/*.dylib") as $lib) {
        run(['codesign', '--force', '--sign', '-', $lib]);
    }
    $app = "$build/Contents/Resources/app";
    removeTree($app);
    copyTree($project, $app, static function (SplFileInfo $item) use ($temp, $project): bool {
        $name = $item->getFilename();
        return (
            $item->getPathname() !== $temp
            && $name !== '.git'
            && $name !== '.env'
            && !str_starts_with($name, '.env.')
            && !str_ends_with($name, '.app')
            && !($item->getPath() === $project && in_array($name, ['dist', 'build', 'target', '.surface'], true))
        );
    });
    $plist = "$build/Contents/Info.plist";
    if ($minimal) {
        $remove = ['NSMicrophoneUsageDescription', 'NSSpeechRecognitionUsageDescription'];
        if (!is_file("$plugins/libsurface_plugin_location.dylib")) {
            array_push($remove, 'NSLocationUsageDescription', 'NSLocationWhenInUseUsageDescription');
        }
        foreach ($remove as $key) {
            run(['plutil', '-remove', $key, $plist]);
        }
    }
    foreach ([
        'CFBundleIdentifier' => $identifier,
        'CFBundleName' => $label,
        'CFBundleDisplayName' => $label,
    ] as $key => $value) {
        run(['plutil', $key === 'CFBundleDisplayName' ? '-insert' : '-replace', $key, '-string', $value, $plist]);
    }
    run(['codesign', '--force', '--sign', '-', $build]);
    run(['codesign', '--verify', '--deep', '--strict', $build]);
    rename($build, $output);
    echo "$output\n";
} finally {
    removeTree($temp);
}
