<?php

declare(strict_types=1);

namespace Surface;

use Closure;
use InvalidArgumentException;

/** Current native window in logical points. Also dispatched as a PSR-14 event. */
final readonly class Screen
{
    public float $width;
    public float $height;
    public float $scale;
    public float $uiScale;
    public bool $tablet;
    public bool $multiWindow;
    public bool $pictureInPicture;
    public float $fontScale;
    /** @var array{top: float, right: float, bottom: float, left: float} */
    public array $safeArea;
    /** @var list<array{kind: string, x: float, y: float, width: float, height: float}> */
    public array $reservedRegions;
    /** @var list<FoldingFeature> */
    public array $foldingFeatures;
    public string $horizontalSizeClass;
    public string $verticalSizeClass;
    public float $keyboardHeight;
    public float $keyboardDuration;
    public string $lifecycle;
    public bool $dark;
    public bool $rtl;
    public bool $screenReader;
    public bool $reduceMotion;

    public function landscape(): bool
    {
        return $this->width > $this->height;
    }

    public function availableWidth(): float
    {
        return max(0.0, $this->width - $this->safeArea['left'] - $this->safeArea['right']);
    }

    public function availableHeight(bool $avoidKeyboard = false): float
    {
        $bottom = max($this->safeArea['bottom'], $avoidKeyboard ? $this->keyboardHeight : 0.0);
        return max(0.0, $this->height - $this->safeArea['top'] - $bottom);
    }

    public function breakpoint(): string
    {
        $width = $this->availableWidth();
        return match (true) {
            $width >= 1_200 => 'large',
            $width >= 840 => 'expanded',
            $width >= 600 => 'medium',
            default => 'compact',
        };
    }

    /** Scale a design measurement to the available width, without scaling system text twice. */
    public function scaled(float $points, float $designWidth = 390.0, float $min = 0.8, float $max = 1.3): float
    {
        if (
            !is_finite($points)
            || !is_finite($designWidth)
            || !is_finite($min)
            || !is_finite($max)
            || $designWidth <= 0
            || $min <= 0
            || $max < $min
        ) {
            throw new InvalidArgumentException('Invalid scaling range or design measurement.');
        }
        return $points * min($max, max($min, $this->availableWidth() / $designWidth));
    }

    public static function keepAwake(bool $enabled, ?Closure $then = null): string
    {
        return Nsh::call('Screen.keepAwake', [$enabled], $then);
    }

    /**
     * @param list<string> $orientations
     * @return array{statusBar: array{foreground: string, hidden: bool}, supportedOrientations?: list<string>}
     */
    public static function presentation(
        string $statusBar = 'auto',
        bool $hidden = false,
        array $orientations = [],
    ): array {
        if (!in_array($statusBar, ['auto', 'light', 'dark'], strict: true)) {
            throw new InvalidArgumentException('Invalid status bar foreground.');
        }
        $supported = ['portrait', 'portraitUpsideDown', 'landscape', 'landscapeLeft', 'landscapeRight'];
        $attributes = ['statusBar' => ['foreground' => $statusBar, 'hidden' => $hidden]];
        if ($orientations !== []) {
            Json::assertList($orientations, 'Expected an orientation list.');
            foreach ($orientations as $orientation) {
                if (!in_array($orientation, $supported, strict: true)) {
                    throw new InvalidArgumentException('Invalid screen orientation.');
                }
            }
            $attributes['supportedOrientations'] = array_values(array_unique($orientations));
        }
        return $attributes;
    }

    public static function navigationBar(bool $visible, ?Closure $then = null): string
    {
        return Nsh::call('Screen.navigationBar', [$visible], $then);
    }

    public static function immersive(bool $enabled, ?Closure $then = null): string
    {
        return Nsh::call('Screen.immersive', [$enabled], $then);
    }

    public static function dismissKeyboard(?Closure $then = null): string
    {
        return Nsh::call('Keyboard.dismiss', then: $then);
    }

    public static function announce(string $message, ?Closure $then = null): string
    {
        return Nsh::call('Accessibility.announce', [$message], $then);
    }

    /** @internal */
    public static function fromNative(array|\stdClass|string|int|float|bool|null $data, bool $watching): self
    {
        if (!$watching || !is_array($data)) {
            throw new InvalidArgumentException('Unexpected screen update.');
        }
        return new self($data);
    }

    private function __construct(array $data)
    {
        $this->width = ScreenData::number($data, 'width');
        $this->height = ScreenData::number($data, 'height');
        $this->scale = ScreenData::number($data, 'scale', PHP_FLOAT_MIN);
        $this->uiScale = ScreenData::number($data + ['uiScale' => 1.0], 'uiScale', PHP_FLOAT_MIN);
        $data += ['tablet' => false, 'multiWindow' => false, 'pictureInPicture' => false];
        $this->tablet = ScreenData::flag($data, 'tablet');
        $this->multiWindow = ScreenData::flag($data, 'multiWindow');
        $this->pictureInPicture = ScreenData::flag($data, 'pictureInPicture');
        $this->fontScale = ScreenData::number($data, 'fontScale', PHP_FLOAT_MIN);
        $this->safeArea = ScreenData::insets($data);
        $this->reservedRegions = ScreenData::regions($data);
        $this->foldingFeatures = FoldingFeature::decode($data['foldingFeatures'] ?? []);
        $this->horizontalSizeClass = ScreenData::choice($data, 'horizontalSizeClass', ['compact', 'regular']);
        $this->verticalSizeClass = ScreenData::choice($data, 'verticalSizeClass', ['compact', 'regular']);
        $this->keyboardHeight = ScreenData::number($data, 'keyboardHeight');
        $this->keyboardDuration = ScreenData::number($data, 'keyboardDuration');
        $this->lifecycle = ScreenData::choice($data, 'lifecycle', ['active', 'inactive', 'background']);
        $this->dark = ScreenData::flag($data, 'dark');
        $this->rtl = ScreenData::flag($data, 'rtl');
        $this->screenReader = ScreenData::flag($data, 'screenReader');
        $this->reduceMotion = ScreenData::flag($data, 'reduceMotion');
    }
}
