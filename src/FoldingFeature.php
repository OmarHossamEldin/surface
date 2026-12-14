<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

/** A fold or physical hinge, in window points before application scaling. */
final readonly class FoldingFeature
{
    public string $type;
    public string $state;
    public bool $separating;
    public float $x;
    public float $y;
    public float $width;
    public float $height;

    private function __construct(array $data)
    {
        $this->type = ScreenData::choice($data, 'type', ['fold', 'hinge']);
        $this->state = ScreenData::choice($data, 'state', ['flat', 'halfOpened']);
        $this->separating = ScreenData::flag($data, 'separating');
        $this->x = ScreenData::number($data, 'x');
        $this->y = ScreenData::number($data, 'y');
        $this->width = ScreenData::number($data, 'width');
        $this->height = ScreenData::number($data, 'height');
        if (
            $this->width === 0.0 && $this->height === 0.0
            || $this->separating !== ($this->type === 'hinge' || $this->state === 'halfOpened')
        ) {
            throw new InvalidArgumentException('Invalid fold geometry or state.');
        }
    }

    public function vertical(): bool
    {
        return $this->height > $this->width;
    }

    /**
     * @internal
     * @return list<self>
     */
    public static function decode(mixed $features): array
    {
        if (!is_array($features) || !array_is_list($features) || count($features) > 32) {
            throw new InvalidArgumentException('Invalid folding features.');
        }
        $result = [];
        foreach (Json::items($features) as $feature) {
            if (!is_array($feature)) {
                throw new InvalidArgumentException('Invalid folding feature.');
            }
            $result[] = new self($feature);
        }
        return $result;
    }
}
