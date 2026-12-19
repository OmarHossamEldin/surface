<?php

declare(strict_types=1);

namespace Surface;

/** Reusable Canvas geometry. addPath copies the current commands of its source. */
final class Path2D implements \JsonSerializable
{
    private array $commands = [];

    public function __construct(string|Path2D $path = '')
    {
        if ($path instanceof self) {
            $this->commands = $path->commands;
        } elseif ($path !== '') {
            $this->commands[] = ['svg', $path];
        }
    }

    public function addPath(Path2D $path): self
    {
        $this->commands = array_merge($this->commands, $path->commands);
        return $this;
    }

    public function moveTo(float $x, float $y): self
    {
        return $this->append(['moveTo', $x, $y]);
    }

    public function lineTo(float $x, float $y): self
    {
        return $this->append(['lineTo', $x, $y]);
    }

    public function rect(float $x, float $y, float $width, float $height): self
    {
        return $this->append(['rect', $x, $y, $width, $height]);
    }

    public function roundRect(float $x, float $y, float $width, float $height, float|array $radius): self
    {
        $r = array_map(
            static function (mixed $v): float {
                if (!is_float($v) && !is_int($v) || $v < 0) {
                    throw new \InvalidArgumentException('Invalid corner radius.');
                }
                return $v;
            },
            is_array($radius) ? array_values($radius) : [$radius],
        );
        $corners = match (count($r)) {
            1 => array_fill(0, count: 4, value: $r[0]),
            2 => [...$r, ...$r],
            3 => [...$r, $r[1]],
            4 => $r,
            default => throw new \InvalidArgumentException('Expected one to four corner radii.'),
        };
        return $this->append(['roundRectCorners', $x, $y, $width, $height, ...$corners]);
    }

    public function arc(
        float $x,
        float $y,
        float $radius,
        float $start,
        float $end,
        bool $counterclockwise = false,
    ): self {
        return $this->append([$counterclockwise ? 'arcCounterclockwise' : 'arc', $x, $y, $radius, $start, $end]);
    }

    public function arcTo(float $x1, float $y1, float $x2, float $y2, float $radius): self
    {
        return $this->append(['arcTo', $x1, $y1, $x2, $y2, $radius]);
    }

    public function ellipse(
        float $x,
        float $y,
        float $rx,
        float $ry,
        float $rotation,
        float $start,
        float $end,
        bool $counterclockwise = false,
    ): self {
        return $this->append(['ellipse', $x, $y, $rx, $ry, $rotation, $start, $end, $counterclockwise]);
    }

    public function quadraticCurveTo(float $cx, float $cy, float $x, float $y): self
    {
        return $this->append(['quadraticCurveTo', $cx, $cy, $x, $y]);
    }

    public function bezierCurveTo(float $x1, float $y1, float $x2, float $y2, float $x, float $y): self
    {
        return $this->append(['bezierCurveTo', $x1, $y1, $x2, $y2, $x, $y]);
    }

    public function closePath(): self
    {
        return $this->append(['closePath']);
    }

    private function append(array $command): self
    {
        Json::value($command);
        $this->commands[] = $command;
        return $this;
    }

    public function jsonSerialize(): array
    {
        return ['$nshPath' => $this->commands];
    }
}
