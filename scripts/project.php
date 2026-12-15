<?php

declare(strict_types=1);

require __DIR__ . '/cli.php';

function ask(string $label, string $default): string
{
    echo "$label [$default]: ";
    $input = fgets(STDIN);
    ensure($input !== false, 'Unexpected end of input');
    return trim($input) ?: $default;
}

function expand(string $path): string
{
    return $path === '~' || str_starts_with($path, '~/') ? getenv('HOME') . substr($path, 1) : $path;
}

function webRoot(string $project): string
{
    return is_file("$project/public/index.php") ? 'public' : '.';
}

function prepareWeb(string $project, array $args, ?string $destination = null): void
{
    $public = webRoot($project);
    $assets = "$project/$public";
    ensure(is_file("$assets/index.php"), 'Expected public/index.php or index.php');
    $requirements = [];
    if (is_file("$project/composer.json")) {
        $requirements = (array) (readJson("$project/composer.json")->require ?? []);
        ensure(
            is_file("$project/vendor/autoload.php"),
            'Composer dependencies are missing; run composer install in the project first',
        );
        if (is_file("$project/composer.lock")) {
            $metadata = "$project/vendor/composer/installed.json";
            $installed = is_file($metadata) ? readJson($metadata) : [];
            $versions = array_column($installed->packages ?? (array) $installed, 'version', 'name');
            $missing = [];
            foreach (readJson("$project/composer.lock")->packages ?? [] as $package) {
                if (($versions[$package->name] ?? null) !== ($package->version ?? null)) {
                    $missing[] = $package->name;
                }
            }
            ensure(
                !$missing,
                'Composer dependencies are missing or outdated: ' . implode(', ', $missing) . '; run composer install',
            );
        }
    }
    $framework = match (true) {
        isset($requirements['laravel/framework']), is_file("$project/artisan") => 'laravel',
        isset($requirements['symfony/framework-bundle']), is_file("$project/bin/console") => 'symfony',
        default => 'php',
    };
    $hasBuild = is_file("$project/package.json") && isset(readJson("$project/package.json")->scripts->build);
    if (isset($args['build-assets'])) {
        ensure($hasBuild, 'No npm build script found in package.json');
        ensure(is_dir("$project/node_modules"), 'node_modules is missing; install npm dependencies first');
        run(['npm', 'run', 'build'], $project);
    }
    if ($hasBuild) {
        $paths = match (true) {
            (bool) glob("$project/vite.config.*") => [
                "$assets/build/manifest.json",
                "$assets/build/.vite/manifest.json",
                "$project/dist/index.html",
                "$assets/dist/index.html",
            ],
            is_file("$project/webpack.config.js") => [
                "$assets/build/entrypoints.json",
                "$assets/build/manifest.json",
                "$assets/build/index.js",
            ],
            default => ["$assets/build", "$assets/dist", "$assets/assets", "$project/dist"],
        };
        ensure(
            array_any($paths, fn($p) => is_file($p) || is_dir($p) && count(scandir($p)) > 2),
            'No existing asset build found; run npm run build or use --build-assets',
        );
    }
    $config = [
        'mode' => 'web',
        'public' => $public,
        'entry' => 'index.php',
        'title' => $args['title'] ?? basename($project),
        'framework' => $framework,
    ];
    if ($destination !== null) {
        $config['source'] = $project;
    }
    $file = ($destination ?? $project) . '/surface.web.json';
    if (file_exists($file)) {
        $existing = readJson($file);
        foreach (['mode', 'public', 'entry'] as $key) {
            ensure(
                ($existing->$key ?? null) === $config[$key],
                'surface.web.json already exists with a different entry; edit it directly',
            );
        }
    } else {
        writeJson($file, $config);
    }
    echo "Prepared $file\n";
}

$action = $argv[1];
array_splice($argv, 1, 1);
if (in_array($action, ['source', 'mode', 'bundle'], true)) {
    $project = realpath($argv[1]);
    $config = readJson("$project/surface.web.json");
    ensure(in_array($config->mode, ['web', 'hybrid'], true), 'Expected web or hybrid mode');
    if ($action === 'bundle') {
        unset($config->source);
        writeJson($argv[2], $config);
    } elseif ($action === 'mode') {
        echo $config->mode;
    } else {
        $path = $config->source ?? '.';
        $source = realpath(str_starts_with($path, '/') ? $path : "$project/$path");
        ensure($source !== false && is_dir($source), 'Web source is not a directory');
        ensure(
            $config->mode !== 'hybrid' || $source === $project && is_file("$source/app.php"),
            'Hybrid projects require app.php and a same-project web source',
        );
        echo $source;
    }
    exit();
}
if ($action === 'wrap') {
    $args = options(['title'], ['build-assets']);
    prepareWeb(realpath($args[0]), $args);
    exit();
}
$modes = ['native', 'web', 'hybrid'];
$args = options(['mode', 'source', 'title'], [...$modes, 'build-assets']);
$selected = array_intersect(array_keys($args), [...$modes, 'mode']);
ensure(count($selected) <= 1, 'Choose only one application mode');
$mode = $args['mode'] ?? reset($selected);
$candidate = expand($args['source'] ?? $args[0] ?? '.');
if (!$selected) {
    echo
        "1. Native App — PHP components and GPU rendering\n2. Web App — an existing PHP website\n3. Hybrid App — native screens and a local PHP website\n";
    $choice = ask('Application mode', is_file("$candidate/" . webRoot($candidate) . '/index.php') ? '2' : '1');
    $mode = ['1' => 'native', '2' => 'web', '3' => 'hybrid'][$choice] ?? null;
}
ensure(in_array($mode, $modes, true), 'Choose native, web or hybrid');
if ($mode !== 'web') {
    $hybrid = $mode === 'hybrid';
    ensure(
        !$hybrid || !array_intersect(['source', 'title', 'build-assets'], array_keys($args)),
        'Hybrid setup takes a new directory only',
    );
    $dest = expand(
        $args[0] ?? ($hybrid ? 'my-hybrid-app' : ($selected ? 'my-app' : ask('Application directory', 'my-app'))),
    );
    run([__DIR__ . '/surface', 'new', $dest]);
    if ($hybrid) {
        copyTree(__DIR__ . '/templates/hybrid', $dest);
    }
    exit();
}
$source = realpath(
    !$selected && !isset($args['source']) ? expand(ask('PHP website directory', $candidate)) : $candidate,
);
ensure($source !== false && is_dir($source), "Website directory does not exist: $candidate");
$dest = expand($args[0] ?? ($selected ? $source : ask('Surface project directory', $source)));
if (!$selected) {
    $args['title'] ??= ask('Application name', basename($source));
}
if (realpath($dest) === $source) {
    prepareWeb($source, $args);
} else {
    ensure(!file_exists($dest) && !is_link($dest), "Destination already exists: $dest");
    directory($dest);
    try {
        $dest = realpath($dest);
        ensure(
            !str_starts_with($dest . '/', rtrim($source, '/') . '/'),
            'Separate Surface project must be outside the website directory',
        );
        prepareWeb($source, $args, $dest);
    } catch (Throwable $error) {
        @rmdir($dest);
        throw $error;
    }
}
echo "Run: surface run $dest\n";
