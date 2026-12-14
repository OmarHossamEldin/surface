<?php

declare(strict_types=1);

namespace Surface;

/** Root master/detail layout. On small windows choose the visible pane with showDetail. */
final class AdaptivePane
{
    public static function layout(string $id, Node $primary, Node $detail, bool $showDetail = false): Node
    {
        $screen = App::screen();
        if ($screen !== null) {
            foreach ($screen->foldingFeatures as $fold) {
                if (!$fold->separating) {
                    continue;
                }
                $vertical = $fold->vertical();
                $start = $vertical ? $fold->x - $screen->safeArea['left'] : $fold->y - $screen->safeArea['top'];
                $gap = $vertical ? $fold->width : $fold->height;
                $extent = $vertical ? $screen->availableWidth() : $screen->availableHeight();
                if ($start > 0 && ($start + $gap) < $extent) {
                    if ($vertical && $screen->rtl) {
                        $start = $extent - $start - $gap;
                    }
                    return self::split(
                        $id,
                        $primary,
                        $detail,
                        $vertical,
                        $start / $screen->uiScale,
                        $gap / $screen->uiScale,
                    );
                }
            }
            if ($screen->availableWidth() >= 600) {
                return self::split(
                    $id,
                    $primary,
                    $detail,
                    true,
                    min(360.0, ($screen->availableWidth() / $screen->uiScale) * 0.4),
                    0.0,
                );
            }
        }
        return new Column($id, [$showDetail ? $detail : $primary], class: 'flex-1 w-full');
    }

    private static function split(
        string $id,
        Node $primary,
        Node $detail,
        bool $vertical,
        float $start,
        float $gap,
    ): Node {
        $axis = $vertical ? 'w' : 'h';
        $children = [
            new Column("{$id}-primary", [$primary], class: "{$axis}-[{$start}px] shrink-0 overflow-hidden"),
            new Column("{$id}-detail", [$detail], class: 'flex-1 min-w-0 min-h-0 overflow-hidden'),
        ];
        return $vertical
            ? new Row($id, $children, spacing: $gap, class: 'flex-1 w-full items-stretch')
            : new Column($id, $children, spacing: $gap, class: 'flex-1 w-full items-stretch');
    }
}
