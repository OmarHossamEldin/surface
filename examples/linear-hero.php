<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__).'/autoload.php';

use Surface\{App, Button, Column, Icon, Row, Signal, Text};

App::colorScheme('dark');

$started = new Signal(false);
$selected = new Signal('Overview');

function navLabel(string $id, string $label): Text
{
    return new Text($id, $label, class: 'text-sm font-medium text-[#a1a1aa]');
}

function issue(string $id, string $number, string $title, string $status, string $color): Row
{
    return new Row($id, [
        new Column("$id-dot", class: "size-[9px] rounded-full bg-[$color]".($status === 'In progress' ? ' animate-pulse' : '')),
        new Text("$id-number", $number, class: 'w-[76px] text-xs text-[#71717a]'),
        new Text("$id-title", $title, class: 'flex-1 text-sm font-medium text-[#e4e4e7]'),
        new Row("$id-badge", [
            new Text("$id-status", $status, class: 'text-xs text-[#a1a1aa]'),
        ], class: 'rounded-md border border-white/10 px-2 py-1'),
    ], class: 'min-h-[42px] w-full items-center gap-3 px-4');
}

App::run(fn () => new Column('page', [
    new Row('navigation', [
        new Row('brand', [
            new Column('brand-icon', [
                new Icon('brand-mark', 'M13 2L3 14h8l-1 8 11-12h-8z', 17, class: 'text-white'),
            ], class: 'size-8 items-center justify-center rounded-lg bg-[#7167dc]'),
            new Text('brand-name', 'surface.', class: 'text-xl font-semibold tracking-tight text-white'),
        ], class: 'items-center gap-2'),
        new Row('nav-links', [
            navLabel('nav-product', 'Product'),
            navLabel('nav-docs', 'Developers'),
            navLabel('nav-changelog', 'Changelog'),
        ], class: 'items-center gap-7'),
        new Row('nav-actions', [
            navLabel('nav-signin', 'GitHub'),
            new Button('nav-start', 'Get started', fn () => $started->set(true),
                class: 'rounded-md bg-[#e4e4e7] px-4 py-2 text-sm font-medium text-[#18181b] hover:bg-white transition-all duration-300 ease-out hover:scale-105 active:scale-95'),
        ], class: 'items-center gap-5'),
    ], class: 'mx-auto h-[64px] w-full max-w-[1120px] items-center justify-between px-8'),

    new Column('hero', [
        new Row('announcement', [
            new Column('announcement-dot', class: 'size-[7px] rounded-full bg-[#a59aff] animate-pulse'),
            new Text('announcement-text', 'Introducing the native PHP runtime', class: 'text-xs font-medium text-[#d4d4d8]'),
            new Text('announcement-arrow', '→', class: 'text-sm text-[#a59aff]'),
        ], class: 'items-center gap-2 rounded-full border border-white/10 bg-white/5 px-4 py-2'),
        new Column('headline', [
            new Text('headline-first', 'Build software.', class: 'text-[66px] font-semibold leading-[72px] tracking-tight text-white text-center'),
            new Text('headline-second', 'Make it feel native.', class: 'text-[66px] font-semibold leading-[72px] tracking-tight text-[#b4adfa] text-center'),
        ], class: 'items-center gap-0'),
        new Column('subtitle', [
            new Text('subtitle-first', 'A new standard for building cross-platform apps.', class: 'text-lg text-[#a1a1aa] text-center leading-7'),
            new Text('subtitle-second', 'Pure PHP, native performance, beautiful by default.', class: 'text-lg text-[#a1a1aa] text-center leading-7'),
        ], class: 'items-center gap-0'),
        new Row('hero-actions', [
            new Button('primary', $started->get() ? 'Workspace ready ✓' : 'Start building  →',
                fn () => $started->set(true),
                class: 'h-11 rounded-lg bg-[#7267e8] px-6 text-sm font-medium text-white hover:bg-[#887df2] active:bg-[#6256d4] shadow-md transition-all duration-300 ease-out hover:scale-105 active:scale-95'),
            new Button('secondary', 'Explore the demo', fn () => $selected->set('Issues'),
                class: 'h-11 rounded-lg border border-white/10 bg-[#18181b] px-6 text-sm font-medium text-[#e4e4e7] hover:bg-[#27272a] transition-all duration-300 ease-out hover:scale-105 active:scale-95'),
        ], class: 'items-center gap-3'),
    ], class: 'mx-auto w-full max-w-[1000px] items-center gap-5 pt-12 pb-10'),

    new Column('preview-frame', [
        new Column('preview', [
            new Row('preview-topbar', [
                new Row('traffic-lights', [
                    new Column('traffic-red', class: 'size-[9px] rounded-full bg-[#ef7777]'),
                    new Column('traffic-yellow', class: 'size-[9px] rounded-full bg-[#dfb76b]'),
                    new Column('traffic-green', class: 'size-[9px] rounded-full bg-[#76b393]'),
                ], class: 'items-center gap-2'),
                new Text('preview-title', 'Surface Workspace', class: 'text-xs font-medium text-[#a1a1aa]'),
                new Text('preview-online', '●  All systems operational', class: 'text-xs text-[#7cbd9b]'),
            ], class: 'h-11 w-full items-center justify-between px-4'),
            new Row('workspace', [
                new Column('sidebar', [
                    new Row('workspace-brand', [
                        new Column('workspace-avatar', [
                            new Text('workspace-letter', 'S', class: 'text-sm font-semibold text-white'),
                        ], class: 'size-7 items-center justify-center rounded-md bg-[#6558c6]'),
                        new Text('workspace-name', 'Surface', class: 'text-sm font-semibold text-white'),
                    ], class: 'items-center gap-2 px-2 py-2'),
                    new Text('sidebar-label', 'WORKSPACE', class: 'px-2 pt-4 pb-1 text-[10px] font-semibold tracking-wider text-[#71717a]'),
                    ...array_map(fn ($label) => new Button(
                        'sidebar-'.strtolower($label),
                        $label,
                        fn () => $selected->set($label),
                        class: 'w-full rounded-md px-3 py-2 text-sm font-medium transition-colors duration-300 ease-in-out '.($selected->get() === $label
                            ? 'bg-white/10 text-white'
                            : 'bg-transparent text-[#a1a1aa] hover:bg-white/5'),
                    ), ['Overview', 'Issues', 'Projects', 'Settings']),
                ], class: 'w-[205px] shrink-0 gap-1 p-3'),
                new Column('workspace-main', [
                    new Row('workspace-header', [
                        new Column('workspace-heading', [
                            new Text('workspace-section', $selected->get(), class: 'text-xl font-semibold text-white'),
                            new Text('workspace-description', 'Your work, in one place.', class: 'text-xs text-[#71717a]'),
                        ], class: 'gap-1'),
                        new Button('new-issue', '+ New issue', fn () => $started->set(true),
                            class: 'rounded-md bg-[#292a30] px-3 py-2 text-xs font-medium text-white hover:bg-[#383941] transition-all duration-200 ease-out active:scale-95'),
                    ], class: 'w-full items-center justify-between px-5 py-4'),
                    issue('issue-one', 'SF-104', 'Native rendering engine', 'In progress', '#a59aff'),
                    issue('issue-two', 'SF-103', 'Cross-platform plugin API', 'Done', '#76b393'),
                    issue('issue-three', 'SF-102', 'Release build pipeline', 'In review', '#dfb76b'),
                    issue('issue-four', 'SF-101', 'Utility-first styling', 'Done', '#76b393'),
                ], class: 'flex-1'),
            ], class: 'min-h-[240px] w-full'),
        ], class: 'w-full'),
    ], class: 'mx-auto w-full max-w-[1060px] rounded-2xl border border-[#383842] bg-[#101113] p-2 shadow-xl shadow-indigo-950/40'),
    new Row('features', [
        ...array_map(fn ($feature) => new Column('feature-'.$feature[0], [
            new Text('feature-'.$feature[0].'-title', $feature[1], class: 'text-sm font-semibold text-white'),
            new Text('feature-'.$feature[0].'-detail', $feature[2], class: 'text-xs text-[#a1a1aa]'),
        ], class: 'flex-1 gap-2 rounded-xl border border-white/10 p-4 transition-all duration-300 ease-out hover:bg-white/5 hover:-translate-y-1'), [
            ['php', 'Pure PHP', 'One language. Familiar tools.'],
            ['gpu', 'Native GPU', 'Smooth, accelerated rendering.'],
            ['platforms', 'Cross-platform', 'Desktop and mobile runtimes.'],
        ]),
    ], class: 'mx-auto w-full max-w-[1060px] gap-3 py-5'),
    new Text('footer', 'Native apps. Pure PHP. Everywhere.', class: 'w-full text-center text-xs text-[#71717a] pb-6'),
], class: 'relative h-full w-full overflow-y-auto bg-[#09090b] px-6'), 'Surface — Native by design', 1280, 880);
