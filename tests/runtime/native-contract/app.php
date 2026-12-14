<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload ? $autoload : dirname(__DIR__, levels: 3) . '/autoload.php';

use Surface\App;
use Surface\Nsh;
use Surface\NshClass;
use Surface\Text;

App::run(static fn() => new Text('status', 'Native contracts'), 'Native contracts', 480, 320);

$report = getenv('SURFACE_DATA_DIR') . '/contracts.jsonl';
$record = static function (string $name, bool $ok, ?string $error = null) use ($report): void {
    file_put_contents($report, json_encode([$name, $ok, $error], JSON_THROW_ON_ERROR) . "\n", FILE_APPEND);
};
$checks = [];
foreach ([
    'Accessibility.isScreenReaderEnabled',
    'Accessibility.isReduceMotionEnabled',
    'Platform.shadersAvailable',
    'WebView.isAvailable',
    'WebView.inputAvailable',
    'WebView.evaluateAvailable',
    'ColorPicker.canPick',
    'Camera.available',
    'Location.available',
    'Photos.pickerAvailable',
    'Share.available',
    'Push.available',
    'Speech.available',
    'AppSettings.available',
    'Sound.available',
    'AudioPlayer.available',
] as $method) {
    $checks[] = [$method, [], is_bool(...)];
}
foreach (['Keyboard.getHeight', 'Keyboard.getDuration', 'Platform.wakeCount'] as $method) {
    $checks[] = [$method, [], static fn($v) => is_numeric($v) && $v >= 0];
}
$checks[] = ['Platform.info', [], static fn($v) => ($v['os'] ?? null) === 'linux' && $v['pixelRatio'] > 0];
$checks[] = ['Appearance.getColorScheme', [], static fn($v) => in_array($v, ['light', 'dark'], strict: true)];
$checks[] = ['Locale.get', [], static fn($v) => is_string($v) && $v !== ''];
$checks[] = ['Platform.lifecycle', [], static fn($v) => is_string($v) && $v !== ''];
$checks[] = ['Text.measure', ['Surface', '16px sans-serif'], static fn($v) => is_numeric($v) && $v > 0];
$checks[] = ['Animation.motionPresets', [], static fn($v) => in_array('fadeInUp', $v, strict: true)];
$checks[] = ['Animation.create', ['contract', 1], static fn($v) => $v === 'contract'];
$checks[] = ['Animation.set', ['contract', 3], is_null(...)];
$checks[] = ['Animation.value', ['contract'], static fn($v) => (float) $v === 3.0];
$checks[] = ['Animation.derive', ['double', 'contract', 'mul', 2], static fn($v) => $v === 'double'];
$checks[] = ['Animation.dispose', ['double'], is_null(...)];
$checks[] = ['Animation.timing', ['contract', 9, 100, 'linear'], static fn($v) => $v === true];
$checks[] = ['Animation.value', ['contract'], static fn($v) => (float) $v === 9.0];
$checks[] = ['Animation.dispose', ['contract'], is_null(...)];

$path = dirname(getenv('SURFACE_CATALOG')) . '/native-io';
$key = 'contract-' . bin2hex(random_bytes(8));
foreach ([
    ['Os', 'platform', [], static fn($v) => $v === 'linux'],
    ['Os', 'arch', [], static fn($v) => is_string($v) && $v !== ''],
    ['Storage', 'setItem', [$key, 'typed'], is_null(...)],
    ['Storage', 'getItem', [$key], static fn($v) => $v === 'typed'],
    ['Storage', 'keys', [], static fn($v) => in_array($key, $v, strict: true)],
    ['Storage', 'removeItem', [$key], is_null(...)],
    ['Storage', 'getItem', [$key], is_null(...)],
    ['RichEditorApi', 'starterSchema', [], static fn($v) => ($v['class'] ?? null) === 'RichSchema'],
    ['RichEditorApi', 'createRichEditor', [], static fn($v) => ($v['class'] ?? null) === 'RichEditorSession'],
] as [$module, $name, $args, $validate]) {
    $checks[] = ['Module.call', [$module, $name, ...$args], $validate];
}

// Standalone NSH does not grant Fs access to the harness's temporary directory.
$checks[] = ['Module.call', ['Fs', 'readFile', $path], 'capabilities.fs.read'];
$checks[] = ['Module.call', ['Fs', 'writeFile', $path, 'test'], 'capabilities.fs.write'];
foreach (json_decode(
    file_get_contents(getenv('SURFACE_CATALOG')),
    associative: true,
    flags: JSON_THROW_ON_ERROR,
)['classes'] as $class) {
    if (
        in_array('configure', array_column($class['members'], 'name'), strict: true)
        && $class['name'] !== 'RichExtension'
    ) {
        $checks[] = [
            'Class.static',
            [$class['name'], 'configure'],
            static fn($v) => ($v['class'] ?? null) === 'RichExtension',
        ];
    }
}

$next = static function () use (&$checks, &$next, $record): void {
    if (!$checks) {
        $record('complete', ok: true);
        return;
    }
    [$method, $args, $validate] = array_shift($checks);
    $label = match ($method) {
        'Class.static' => $args[0] . '::configure',
        'Module.call' => $args[0] . '.' . $args[1],
        default => $method,
    };
    Nsh::call($method, $args, static function ($value, $error) use ($label, $validate, $record, &$next): void {
        $ok = is_string($validate) ? str_contains($error ?? '', $validate) : $error === null && $validate($value);
        $record($label, $ok, $ok ? null : $error ?? json_encode($value));
        if (is_array($value) && array_key_exists('$nshClass', $value)) {
            new NshClass($value)->dispose(static function ($value, $error) use ($record, &$next): void {
                $record('Class.dispose', $error === null, $error);
                $next();
            });
        } else {
            $next();
        }
    });
};
$next();
