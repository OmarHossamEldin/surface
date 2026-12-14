<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

/** Native window commands. Pass a completion to handle platform errors. */
final class SystemWindow
{
    /** A value from 0 to 1; null restores the previous brightness. */
    public static function brightness(?float $level, ?Closure $then = null): string
    {
        if ($level !== null && (!is_finite($level) || $level < 0 || $level > 1)) {
            throw new InvalidArgumentException('Brightness must be between 0 and 1.');
        }
        return Nsh::call('Screen.brightness', [$level], $then);
    }

    public static function preventScreenshots(bool $enabled, ?Closure $then = null): string
    {
        return Nsh::call('Screen.preventScreenshots', [$enabled], $then);
    }

    public static function privacyShield(bool $enabled, ?Closure $then = null): string
    {
        return Nsh::call('Screen.privacyShield', [$enabled], $then);
    }

    public static function homeIndicatorAutoHidden(bool $hidden, ?Closure $then = null): string
    {
        return Nsh::call('Screen.homeIndicatorAutoHidden', [$hidden], $then);
    }

    public static function pictureInPicture(int $width = 16, int $height = 9, ?Closure $then = null): string
    {
        if (
            $width < 1
            || $height < 1
            || $width > 16_384
            || $height > 16_384
            || ($width / $height) > 2.39
            || ($height / $width) > 2.39
        ) {
            throw new InvalidArgumentException('Invalid picture-in-picture aspect ratio.');
        }
        return Nsh::call('Screen.pictureInPicture', [$width, $height], $then);
    }

    /** Android window points, before UI scaling. An empty list restores system gestures.
     * @param list<array{x: int|float, y: int|float, width: int|float, height: int|float}> $rectangles
     */
    public static function gestureExclusion(array $rectangles, ?Closure $then = null): string
    {
        Json::assertList($rectangles, 'Expected a list of gesture exclusions.');
        if (count($rectangles) > 32) {
            throw new InvalidArgumentException('Too many gesture exclusions.');
        }
        foreach ($rectangles as $rect) {
            foreach (['x', 'y', 'width', 'height'] as $key) {
                $value = ScreenData::number($rect, $key, $key === 'width' || $key === 'height' ? PHP_FLOAT_MIN : 0.0);
                if ($value > 65_536) {
                    throw new InvalidArgumentException('Gesture exclusion outside supported range.');
                }
            }
        }
        return Nsh::call('Screen.gestureExclusion', [$rectangles], $then);
    }
}
