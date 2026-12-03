<?php
namespace Surface;

// Registration must be available during initial app script execution.
$native = new \ReflectionFunction('surface_native_call');
if (!$native->isInternal() || (string) $native->getReturnType() !== 'string'
    || array_map(fn ($p) => $p->getName(), $native->getParameters()) !== ['plugin', 'operation', 'payload']) {
    throw new \RuntimeException('Invalid native call registration');
}
foreach ([
    ['../bad', 'get', '{}'],
    ['demo', 'bad/op', '{}'],
    ['demo', 'get', '{'],
    ['demo', 'get', "\xff"],
    ["demo\0", 'get', '{}'],
] as $args) {
    $reply = json_decode(\surface_native_call(...$args), true, flags: JSON_THROW_ON_ERROR);
    if ($reply['ok'] !== false || !is_string($reply['error'])) {
        throw new \RuntimeException('Expected native plugin error envelope');
    }
}

final class App
{
    public static function snapshot(float $value = 0.0): string
    {
        return json_encode(['version' => 1, 'root' => [
            'id' => 'root',
            'type' => 'column',
            'props' => ['spacing' => 8, 'padding' => 16],
            'children' => [
                ['id' => 'title', 'type' => 'text', 'props' => ['text' => 'Numeric controls', 'fontSize' => 20], 'children' => []],
                ['id' => 's', 'type' => 'slider', 'props' => ['value' => $value, 'min' => 0, 'max' => 10, 'step' => 0.5], 'children' => []],
                ['id' => 'gap', 'type' => 'spacer', 'props' => ['size' => 20], 'children' => []],
                ['id' => 'p', 'type' => 'progress', 'props' => ['value' => $value, 'min' => 0, 'max' => 10], 'children' => []],
                ['id' => 'p2', 'type' => 'progress', 'props' => ['value' => 75], 'children' => []],
                ['id' => 'b', 'type' => 'button', 'props' => ['text' => 'Disabled', 'disabled' => true], 'children' => []],
            ],
        ]], JSON_THROW_ON_ERROR);
    }

    public static function dispatch(string $id, string $event, mixed $value): string
    {
        if ($id !== 's' || $event !== 'change' || !is_float($value)) {
            throw new \RuntimeException('Expected numeric slider change as a PHP double');
        }
        return self::snapshot($value);
    }
}
