<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

/** @internal Validate screen data from the renderer or a Surface Go client. */
final class ScreenData
{
    /** @return array{safeArea?: false, avoidKeyboard?: true, autoScale?: true} */
    public static function options(bool $safeArea, bool $avoidKeyboard, bool $autoScale): array
    {
        return (
            ($safeArea ? [] : ['safeArea' => false])
            + ($avoidKeyboard ? ['avoidKeyboard' => true] : [])
            + ($autoScale ? ['autoScale' => true] : [])
        );
    }

    /** @return array{top: float, right: float, bottom: float, left: float} */
    public static function insets(array $data): array
    {
        $area = Json::value($data['safeArea'] ?? null);
        if (!is_array($area)) {
            throw new InvalidArgumentException('Invalid screen insets.');
        }
        return [
            'top' => self::number($area, 'top'),
            'right' => self::number($area, 'right'),
            'bottom' => self::number($area, 'bottom'),
            'left' => self::number($area, 'left'),
        ];
    }

    /** @return list<array{kind: string, x: float, y: float, width: float, height: float}> */
    public static function regions(array $data): array
    {
        $regions = Json::value($data['reservedRegions'] ?? null);
        if (!is_array($regions) || !array_is_list($regions)) {
            throw new InvalidArgumentException('Invalid screen geometry.');
        }
        $reserved = [];
        foreach (Json::items($regions) as $region) {
            if (!is_array($region)) {
                throw new InvalidArgumentException('Invalid screen region.');
            }
            $reserved[] = [
                'kind' => self::choice($region, 'kind', ['occlusion', 'division']),
                'x' => self::number($region, 'x', -INF),
                'y' => self::number($region, 'y', -INF),
                'width' => self::number($region, 'width'),
                'height' => self::number($region, 'height'),
            ];
        }
        return $reserved;
    }

    public static function number(array $data, string $key, float $min = 0.0): float
    {
        $value = Json::value($data[$key] ?? null);
        if (!is_float($value) && !is_int($value) || !is_finite($value) || $value < $min) {
            throw new InvalidArgumentException("Invalid screen measurement: {$key}.");
        }
        return (float) $value;
    }

    public static function flag(array $data, string $key): bool
    {
        $value = Json::value($data[$key] ?? null);
        return is_bool($value) ? $value : throw new InvalidArgumentException("Invalid screen flag: {$key}.");
    }

    /** @param list<string> $choices */
    public static function choice(array $data, string $key, array $choices): string
    {
        $value = Json::value($data[$key] ?? null);
        if (!is_string($value) || !in_array($value, $choices, strict: true)) {
            throw new InvalidArgumentException("Invalid screen value: {$key}.");
        }
        return $value;
    }
}
