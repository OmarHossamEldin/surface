<?php

declare(strict_types=1);

require_once __DIR__ . '/cli.php';

const FEATURES = [
    'clipboard',
    'files',
    'haptics',
    'notifications',
    'network',
    'camera',
    'location',
    'photos',
    'push',
    'share',
    'speech',
    'editor',
    'rich-editor',
    'charts',
    'terminal',
    'highlight',
    'math',
    'emoji-picker',
];

function installedPackages(string $project): array
{
    $file = "$project/vendor/composer/installed.json";
    if (!$project || !is_file($file)) {
        return [];
    }
    $metadata = readJson($file);
    ensure(is_array($metadata->packages ?? null), "Expected Composer 2 installed.json: $file");
    return $metadata->packages;
}

function nativeFeatures(string $project): array
{
    $packages = installedPackages($project);
    $manifest = "$project/composer.json";
    if ($project && is_file($manifest)) {
        $root = readJson($manifest);
        ensure(is_object($root), "Expected Composer object: $manifest");
        ensure(
            !property_exists($root, 'require') || is_object($root->require),
            "Invalid Composer requirements: $manifest",
        );
        if (!is_file("$project/vendor/composer/installed.json")) {
            foreach ($root->require ?? [] as $name => $_) {
                ensure(
                    !str_starts_with($name, 'surfacephp/') || $name === 'surfacephp/surface',
                    'Missing installed packages; run composer install',
                );
            }
        }
        $packages[] = $root;
    }
    $selected = [];
    foreach ($packages as $package) {
        ensure(is_object($package), 'Invalid Composer package');
        $name = $package->name ?? '';
        $extra = (array) ($package->extra ?? []);
        $metadata = array_key_exists('surfacephp', $extra) ? $extra['surfacephp'] : new stdClass();
        ensure(is_object($metadata), "Invalid SurfacePHP metadata for $name");
        // A standalone plugin supplies its own implementation.
        if (!property_exists($metadata, 'plugin') && str_starts_with($name, 'surfacephp/')) {
            $feature = substr($name, strlen('surfacephp/'));
            if (in_array($feature, FEATURES, true)) {
                $selected[$feature] = true;
            }
        }
        $requested = property_exists($metadata, 'features') ? $metadata->features : [];
        ensure(
            is_array($requested) && array_all($requested, fn($f) => in_array($f, FEATURES, true)),
            "Invalid native features for $name",
        );
        foreach ($requested as $feature) {
            $selected[$feature] = true;
        }
    }
    ksort($selected);
    return array_keys($selected);
}

// Only the plugin's own explicitly named build variables may enter a bundle.
function pluginSettings(string $id, mixed $settings): array
{
    ensure(is_object($settings), "Expected a settings object for '$id'");
    $values = [];
    foreach ($settings as $key => $value) {
        ensure(preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', $key) === 1, "Invalid setting name for '$id'");
        if (is_object($value)) {
            $env = $value->env ?? '';
            $prefix = 'SURFACE_' . strtoupper($id) . '_';
            ensure(
                is_string($env) && str_starts_with($env, $prefix) && preg_match('/^[A-Z0-9_]+$/D', $env),
                "Invalid environment variable for '$id'",
            );
            $pattern = $value->pattern ?? '.+';
            ensure(is_string($pattern) && !str_contains($pattern, '#'), "Invalid pattern for $env");
            $value = getenv($env);
            ensure(
                is_string($value) && $value !== '' && preg_match("#^(?:$pattern)$#D", $value),
                "Missing or invalid $env for plugin '$id'",
            );
        }
        ensure(is_string($value) || is_bool($value) || is_int($value), "Invalid value for $key");
        $values[$key] = $value;
    }
    return $values;
}

function androidPlugin(string $project, object $package, string $id, mixed $android): array
{
    ensure(is_object($android), "Invalid Android metadata for plugin '$id'");
    $class = $android->class ?? null;
    ensure(
        is_string($class) && preg_match('/^(?:[A-Za-z_$][\w$]*\.)+[A-Za-z_$][\w$]*$/D', $class),
        "Invalid Android class for plugin '$id'",
    );
    $name = $package->name ?? null;
    ensure(
        is_string($name) && preg_match('~^[a-z0-9]+(?:[_.-][a-z0-9]+)*/[a-z0-9]+(?:[_.-][a-z0-9]+)*$~D', $name),
        "Invalid Composer package name for plugin '$id'",
    );
    $vendor = realpath("$project/vendor");
    $install = $package->{'install-path'} ?? "../$name";
    ensure(is_string($install) && !preg_match('~^[/\\\\]|:~', $install), "Invalid install path for plugin '$id'");
    $base = realpath("$vendor/composer/$install");
    ensure(
        $base && str_starts_with($base, $vendor . DIRECTORY_SEPARATOR),
        "Plugin '$id' must be installed inside vendor",
    );
    $relative = $android->sources ?? null;
    ensure(
        is_string($relative)
        && $relative !== ''
        && !str_starts_with($relative, '/')
        && !strpbrk($relative, '\\:')
        && !in_array('..', explode('/', $relative), true),
        "Invalid Android sources path for plugin '$id'",
    );
    $sources = realpath("$base/$relative");
    ensure(
        $sources && is_dir($sources) && ($sources === $base || str_starts_with($sources, $base . DIRECTORY_SEPARATOR)),
        "Missing or unsafe Android sources for plugin '$id'",
    );
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $sources,
        FilesystemIterator::SKIP_DOTS,
    )) as $file) {
        if ($file->getExtension() === 'java') {
            ensure(!$file->isLink() && $file->isFile(), "Missing or unsafe Java files for plugin '$id'");
            $files[] = $file->getPathname();
        }
    }
    ensure($files !== [], "Missing or unsafe Java files for plugin '$id'");
    sort($files);
    $android = (array) $android + ['permissions' => [], 'features' => [], 'libraries' => []];
    $permissions = $android['permissions'];
    ensure(
        is_array($permissions)
        && array_all(
            $permissions,
            fn($p) => is_string($p) && preg_match('/^android\.permission\.[A-Z][A-Z0-9_]*$/D', $p),
        ),
        "Invalid Android permissions for plugin '$id'",
    );
    $libraries = $android['libraries'];
    ensure(is_array($libraries) && array_is_list($libraries), "Invalid libraries for '$id'");
    foreach ($libraries as $index => $path) {
        if ($path === 'zxing-core') {
            continue;
        }
        ensure(
            is_string($path)
            && preg_match('~^(?:[\w.-]+/)*[\w.-]+\.(jar|aar|dex)$~D', $path)
            && !in_array('..', explode('/', $path), true),
            "Invalid Android library for '$id'",
        );
        $file = realpath("$base/$path");
        ensure(
            $file && is_file($file) && !is_link("$base/$path") && str_starts_with($file, $base . DIRECTORY_SEPARATOR),
            "Missing or unsafe Android library '$path' for '$id'",
        );
        $libraries[$index] = $file;
    }
    $maven = $android['maven'] ?? [];
    ensure(
        is_array($maven)
        && array_is_list($maven)
        && array_all(
            $maven,
            fn($entry) => (
                is_string($entry)
                && preg_match('/^[\w.-]+:[\w.-]+:\d[\w.-]*$/D', $entry)
                && !str_contains($entry, '..')
                && !str_ends_with(strtoupper($entry), '-SNAPSHOT')
            ),
        ),
        "Expected pinned Maven coordinates for '$id'",
    );
    $metadata = $android['metadata'] ?? new stdClass();
    $features = [];
    ensure(is_array($android['features']), "Invalid Android features for plugin '$id'");
    foreach ($android['features'] as $entry) {
        $feature = is_string($entry) ? $entry : $entry->name ?? null;
        $required = is_object($entry) && property_exists($entry, 'required') ? $entry->required : false;
        ensure(
            is_string($feature)
            && preg_match('/^android\.(hardware|software)\.[a-zA-Z0-9_.]+$/D', $feature)
            && is_bool($required),
            "Invalid Android feature for plugin '$id'",
        );
        $features[$feature] = $required;
    }
    return compact('class', 'sources', 'files', 'permissions', 'libraries', 'features', 'maven', 'metadata');
}

function androidSettings(array $plugins): array
{
    $metadata = $maven = [];
    foreach ($plugins as $id => $plugin) {
        foreach (pluginSettings($id, $plugin['metadata']) as $name => $value) {
            ensure(!isset($metadata[$name]) || $metadata[$name] === $value, "Conflicting Android metadata: $name");
            $metadata[$name] = $value;
        }
        foreach ($plugin['maven'] as $entry) {
            $module = substr($entry, 0, strrpos($entry, ':'));
            ensure(!isset($maven[$module]) || $maven[$module] === $entry, "Conflicting versions for $module");
            $maven[$module] = $entry;
        }
    }
    return [$metadata, $maven];
}

function discover(string $project): array
{
    $plugins = [];
    foreach (installedPackages($project) as $package) {
        $meta = $package->extra->surfacephp ?? null;
        if (!is_object($meta) || !property_exists($meta, 'plugin')) {
            continue;
        }
        $id = $meta->plugin;
        ensure(is_string($id) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $id), 'Invalid SurfacePHP plugin id');
        ensure(!property_exists($meta, 'abi') || $meta->abi === 1, "Unsupported native plugin ABI for '$id'");
        ensure(!array_key_exists($id, $plugins), "Duplicate SurfacePHP plugin id: $id");
        $plugins[$id] = property_exists($meta, 'android')
            ? androidPlugin($project, $package, $id, $meta->android)
            : null;
    }
    ksort($plugins);
    return $plugins;
}

/** v0.1.0 and the bundled launcher have no icon assets. */
function devClientBranding(string $project): ?string
{
    foreach (installedPackages($project) as $package) {
        if (($package->name ?? null) !== 'surfacephp/dev-client') {
            continue;
        }
        $vendor = realpath("$project/vendor");
        $dir = realpath("$project/vendor/surfacephp/dev-client/branding");
        if (!$dir) {
            return null;
        }
        ensure(
            $vendor && str_starts_with($dir, $vendor . DIRECTORY_SEPARATOR),
            'Invalid Dev Client branding directory',
        );
        return $dir;
    }
    return null;
}

function stageDevIcons(string $branding, string $destination, array $files): void
{
    foreach ($files as $file) {
        $source = realpath("$branding/$file");
        ensure(
            $source && str_starts_with($source, $branding . DIRECTORY_SEPARATOR) && is_file($source),
            "Missing or invalid Dev Client icon: $file",
        );
        directory(dirname("$destination/$file"));
        ensure(copy($source, "$destination/$file"), "Cannot stage Dev Client icon: $file");
    }
}

/** Stage only the pairing launcher. The developer's PHP project runs on the host. */
function stageDevClient(string $project, string $app, string $label): void
{
    ensure(
        $project !== '' && is_file("$project/app.php") && !is_file("$project/surface.web.json"),
        'Dev Client requires a native app.php project',
    );
    ensure(
        getenv('SURFACE_ANDROID_UNSIGNED') !== '1' && getenv('SURFACE_APPLE_RELEASE') !== '1',
        'A Dev Client cannot be packaged for release',
    );
    ensure(is_file("$app/src/DevClient.php"), 'Update the SDK to build a Dev Client');
    $plugins = [];
    foreach (installedPackages($project) as $package) {
        if (($package->name ?? null) === 'surfacephp/dev-client') {
            $vendor = realpath("$project/vendor");
            $source = realpath("$project/vendor/surfacephp/dev-client/src/DevClient.php");
            ensure(
                $vendor && $source && is_file($source) && str_starts_with($source, $vendor . DIRECTORY_SEPARATOR),
                'Install surfacephp/dev-client inside vendor to use the custom launcher',
            );
            ensure(copy($source, "$app/src/DevClient.php"), 'Could not stage the Dev Client launcher');
            continue;
        }
        $id = $package->extra->surfacephp->plugin ?? null;
        if ($id === null) {
            continue;
        }
        ensure(is_string($id) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $id), 'Invalid Dev Client plugin ID');
        $plugins[$id] = null;
    }
    $manifest = is_file("$project/composer.json") ? readJson("$project/composer.json") : new stdClass();
    $custom = $manifest->extra->surfacephp->devClient ?? new stdClass();
    ensure(is_object($custom), 'Expected an object at extra.surfacephp.devClient');
    foreach ($custom as $id => $operations) {
        ensure(array_key_exists($id, $plugins), "Dev Client plugin '$id' is not installed");
        ensure(
            is_array($operations)
            && array_is_list($operations)
            && array_all(
                $operations,
                static fn($op) => (
                    is_string($op)
                    && $op !== 'poll'
                    && preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,127}$/D', $op)
                ),
            ),
            "Invalid Dev Client operations for '$id'",
        );
        $plugins[$id] = $operations;
    }
    ksort($plugins);
    $arguments = var_export($label, true) . ', ' . var_export($plugins, true);
    directory("$app/app");
    file_put_contents(
        "$app/app/dev.php",
        "<?php\nrequire getenv('SURFACE_AUTOLOAD');\n" . "\\Surface\\DevClient::run($arguments);\n",
    );
    echo 'Dev Client: ' . (implode(', ', array_keys($plugins)) ?: 'no native plugins') . PHP_EOL;
    if (!array_key_exists('qr_scanner', $plugins)) {
        echo "Manual pairing enabled. Install surfacephp/qr-scanner for QR pairing.\n";
    }
}

function selectedLibrary(string $platform, string $name): ?string
{
    $index = __DIR__ . '/plugin-assets.json';
    if (!is_file($index)) {
        return null;
    }
    $key = "$platform/$name";
    $hash = readJson($index)->$key ?? null;
    if ($hash === null) {
        return null;
    }
    ensure(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash), "Invalid checksum for $key");
    $base = getenv('SURFACE_PLUGIN_DOWNLOAD_CACHE');
    if (!$base) {
        $home = getenv('LOCALAPPDATA') ?: getenv('XDG_CACHE_HOME')
        ?: (getenv('HOME') ? getenv('HOME') . '/.cache' : '');
        ensure($home !== '', 'Set SURFACE_PLUGIN_DOWNLOAD_CACHE to a writable directory');
        $base = "$home/surfacephp/plugins";
    }
    $cache = "$base/$hash";
    $file = "$cache/$name";
    if (is_file($file)) {
        ensure(!is_link($file) && hash_file('sha256', $file) === $hash, "Corrupt cached plugin: $file");
        return $file;
    }
    $version = trim(file_get_contents(__DIR__ . '/sdk-version'));
    ensure(preg_match('/^\d+\.\d+\.\d+(?:-[a-z0-9.]+)?$/D', $version) === 1, 'Invalid SDK version');
    $asset = str_replace('/', '-', $key);
    $local = getenv('SURFACE_PLUGIN_ASSETS');
    $url = $local
        ? 'file://' . (PHP_OS_FAMILY === 'Windows' ? '/' : '') . str_replace('\\', '/', "$local/$asset")
        : "https://github.com/SurfacePHP/surface/releases/download/v$version/$asset";
    directory($cache);
    $temp = temporary($cache, '.download-');
    try {
        $stream = fopen("$temp/binary", 'xb');
        try {
            download($url, $stream, 134217728);
        } finally {
            fclose($stream);
        }
        ensure(hash_file('sha256', "$temp/binary") === $hash, "Checksum mismatch for $asset");
        if (!is_file($file)) {
            rename("$temp/binary", $file);
        }
        ensure(!is_link($file) && hash_file('sha256', $file) === $hash, "Invalid cached plugin: $file");
        return $file;
    } finally {
        removeTree($temp);
    }
}

function stagePlugins(string $project, string $platform, string $destination, string $fallback): void
{
    ensure(
        in_array(
            $platform,
            ['linux', 'android/arm64-v8a', 'android/x86_64', 'macos/arm64', 'macos/x86_64', 'windows/x64'],
            true,
        ),
        "Unsupported plugin platform: $platform",
    );
    directory($destination);
    $override = getenv('SURFACE_PLUGIN_CACHE');
    $caches = $override ? [$override] : ["$project/.surface/plugins", $fallback];
    // These mobile packages have no desktop library. Keep native dependencies
    // such as Device mandatory even when a project also targets Android.
    $mobileOnly = [
        'background_tasks',
        'ble',
        'calendar',
        'contacts',
        'force_update',
        'native_maps',
        'nfc',
        'qr_scanner',
        'screenshots',
        'shortcuts',
        'text_to_speech',
    ];
    $unavailable = [];
    foreach (discover($project) as $id => $android) {
        $name = match (explode('/', $platform)[0]) {
            'windows' => "surface_plugin_$id.dll",
            'macos' => "libsurface_plugin_$id.dylib",
            default => "libsurface_plugin_$id.so",
        };
        foreach ($caches as $cache) {
            $path = "$cache/$platform/$name";
            if (is_file($path)) {
                ensure(
                    dirname(realpath($path)) === realpath(dirname($path)),
                    "Plugin binary is outside its cache directory: $path",
                );
                copy($path, "$destination/$name");
                continue 2;
            }
        }
        if (!$override && ($library = selectedLibrary($platform, $name)) !== null) {
            copy($library, "$destination/$name");
            continue;
        }
        if ($android !== null && str_starts_with($platform, 'android/')) {
            continue;
        }
        if ($android !== null && in_array($id, $mobileOnly, true)) {
            $unavailable[] = $id;
            continue;
        }
        throw new RuntimeException(
            "Missing binary for SurfacePHP plugin '$id' on $platform (set SURFACE_PLUGIN_CACHE or build the plugin)",
        );
    }
    if ($unavailable) {
        fwrite(STDERR, "Mobile plugins unavailable on $platform: " . implode(', ', $unavailable) . "\n");
    }
}

if (realpath($argv[0]) === __FILE__) {
    switch ($argv[1]) {
        case 'features':
            echo implode(',', nativeFeatures($argv[2])) . "\n";
            break;
        case 'all':
            echo implode(',', FEATURES) . "\n";
            break;
        case 'discover':
            echo json_encode((object) discover($argv[2]), JSON_THROW_ON_ERROR);
            break;
        case 'stage':
            stagePlugins(...array_slice($argv, 2));
            break;
        default:
            throw new RuntimeException('Expected features, all, discover or stage');
    }
}
