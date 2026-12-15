<?php

declare(strict_types=1);

require __DIR__ . '/display.php';

function sizing(TestDisplay $ui): void
{
    $measure = function (string $label) use ($ui) {
        $path = $ui->shot("sizing-$label");
        $width = getimagesize($path)[0];
        $pixels = output(['magick', $path, '-depth', '8', 'rgb:-']);
        $boxes = [];
        foreach (['fb2c36', '2b7fff', '00c950'] as $color) {
            $rgb = hex2bin($color);
            $left = $width;
            $right = -1;
            $top = PHP_INT_MAX;
            $offset = 0;
            while (($i = strpos($pixels, $rgb, $offset)) !== false) {
                $offset = $i + 1;
                if (($i % 3) !== 0) {
                    continue;
                }
                $point = intdiv($i, 3);
                $left = min($left, $point % $width);
                $right = max($right, $point % $width);
                $bottom = intdiv($point, $width);
                $top = min($top, $bottom);
            }
            if ($right < 0) {
                return null;
            }
            $boxes[] = [$left, $top, $right - $left + 1, $bottom - $top + 1];
        }
        return $boxes;
    };
    [$button, $field, $fill] = until(fn() => $measure('before'), 'Control colors');
    ensure(array_slice($button, 2) === [96, 48] && array_slice($field, 2) === [160, 48], 'Initial control dimensions');
    $ui->command('click', $button[0] + 48, $button[1] + 24);
    $field[0] += 96;
    $fill[0] += 96;
    $fill[2] -= 96;
    $button[2] = 192;
    $expected = [$button, $field, $fill];
    until(fn() => $measure('after') === $expected, 'Flex resize');
    $ui->command('click', $field[0] + 30, $field[1] + 24);
    $ui->type('surface');
    until(fn() => array_any(
        $ui->rows('sizing-input'),
        fn($r) => strtolower($r['text']) === 'surface' && ($r['y'] - ($r['height'] / 2)) > ($field[1] + 48),
    ), 'Input echo');
    ensure($measure('typed') === $expected, 'Typing changed layout');
}

function gpu(TestDisplay $ui): void
{
    $check = function (string $name, array $colors) use ($ui) {
        $image = $ui->shot("gpu-$name");
        foreach ($colors as $i => $expected) {
            $pixel = output([
                'magick',
                $image,
                '-crop',
                '1x1+100+' . (56 + (76 * $i)),
                '+repage',
                '-depth',
                '8',
                'rgb:-',
            ]);
            foreach ($expected as $channel => $value) {
                if (abs((ord($pixel[$channel]) / 255) - $value) >= .12) {
                    return false;
                }
            }
        }
        return true;
    };
    $red = [1, 0, 0];
    $green = [0, 1, 0];
    $blue = [0, 0, 1];
    until(fn() => $check('initial', [$red, $red, $blue]), 'Initial GPU frame');
    $ui->press('Change');
    until(fn() => $check('props', [$green, $red, $blue]), 'GPU props');
    $ui->visible('gpu-event', 'drawn 1');
    $ui->press('Animate');
    until(fn() => $check('animated', [$green, $green, [1, 0, 1]]), 'GPU animation');
}

function reportRows(string $path): array
{
    $rows = [];
    foreach (is_file($path) ? file($path) : [] as $line) {
        if (str_ends_with($line, "\n")) {
            $rows[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        }
    }
    return $rows;
}

function pluginUI(TestDisplay $ui, string $report): void
{
    until(fn() => count(reportRows($report)) >= 11, 'Plugin responses');
    until(function () use ($ui) {
        $image = $ui->shot('plugins');
        $width = getimagesize($image)[0];
        $pixels = output(['magick', $image, '-depth', '8', 'rgb:-']);
        $region = function ($x, $y, $w, $h) use ($pixels, $width) {
            $bytes = '';
            for ($i = 0; $i < $h; ++$i) {
                $bytes .= substr($pixels, 3 * ((($y + $i) * $width) + $x), 3 * $w);
            }
            return $bytes;
        };
        $bars = array_map(fn($x) => substr_count($region($x, 324, 1, 128), hex2bin('2b7fff')), [76, 204, 332]);
        $blue = fn($area) => array_any(str_split($area, 3), fn($rgb) => ord($rgb[2]) > 180);
        $syntax = $region(425, 116, 180, 34);
        return (
            $bars === [32, 128, 64]
            && $blue($region(12, 458, 384, 132))
            && max(unpack('C*', $region(570, 12, 70, 44))) > 200
            && $blue($syntax)
            && array_any(str_split($syntax, 3), fn($rgb) => ord($rgb[1]) > (ord($rgb[0]) + 30))
        );
    }, 'Chart bars, line, formula and syntax highlighting');
    $ui->command('click', 420, 231);
    until(fn() => in_array('emoji', array_column(reportRows($report), 0), true), 'Emoji click');
    foreach (reportRows($report) as [$name, $value, $error]) {
        ensure(
            in_array($name, ['recent', 'register'], true) ? (bool) $error : $error === null,
            "$name: " . json_encode($error),
        );
        $values[$name] = $value;
    }
    ensure(
        $values['editor'] === 'Changed'
        && $values['rich']['content'][0]['content'][0]['text'] === 'Inserted'
        && rtrim($values['terminal']) === 'Written'
        && $values['emoji']['emoji'] === '😀',
        'UI plugin response',
    );
    ensure(
        $values['thread'] == ['banner' => true, 'list' => false, 'sound' => true, 'badge' => false]
        && $values['push'] === false
        && $values['speech'] === false
        && $values['photos'] === 'unavailable'
        && $values['picker'] === false
        && $values['recognize'] == ['type' => 'end', 'error' => 'unavailable'],
        'Platform capabilities',
    );
}

function reloadUI(TestDisplay $ui): void
{
    $project = "$ui->dir/reload";
    mkdir($project);
    $source = <<<'APP'
        <?php
        require getenv('SURFACE_AUTOLOAD');
        $count = new Surface\Signal(0);
        Surface\App::run(fn () => new Surface\Column('root', [
            new Surface\Text('hello', 'Reload one'),
            new Surface\Text('count', 'Count: '.$count->get()),
            new Surface\Button('increment', 'Increment', fn () => $count->value++),
        ], padding: 24), 'Surface Reload', 480, 320);
        APP;
    file_put_contents("$project/app.php", $source);
    $ui->start([SDK, 'run', $project], 'Surface Reload');
    $ui->visible('reload-one', 'Reload one');
    $ui->press('Increment');
    $ui->visible('reload-count', 'Count: 1');
    file_put_contents(
        "$project/app.php",
        str_replace(
            ['Reload one', '$count = new'],
            ['Reload two', "\ntouch(__DIR__.'/reloaded.tmp');\n\$count = new"],
            $source,
        ),
    );
    until(fn() => is_file("$project/reloaded.tmp"), 'Reloaded process');
    $ui->focus('Surface Reload');
    $ui->visible('reload-two', 'Reload two');
    $ui->visible('reload-restored', 'Count: 1');
}

$ui = new TestDisplay($argv[1] ?? ROOT . '/.surface/gui-test');
$runtime = getenv('SURFACE_RUNTIME');
$launch = function (string $entry, ?string $title) use ($runtime, $ui) {
    $path = ROOT . "/$entry";
    $ui->start($runtime ? [$runtime, $path] : [SDK, 'run', dirname($path)], $title);
};
if (getenv('SURFACE_CONTRACTS_ONLY') === '1' || getenv('SURFACE_PLUGINS_ONLY') === '1') {
    $contracts = getenv('SURFACE_CONTRACTS_ONLY') === '1';
    $ui->env['SURFACE_DATA_DIR'] = $ui->artifacts;
    $report = $ui->artifacts . ($contracts ? '/contracts.jsonl' : '/results.jsonl');
    if (is_file($report)) {
        unlink($report);
    }
    if ($contracts) {
        $ui->env['SURFACE_CATALOG'] = "$ui->dir/catalog.json";
        file_put_contents($ui->env['SURFACE_CATALOG'], output([$runtime ?: SDK, '--nsh-api']));
        $launch('tests/runtime/native-contract/app.php', null);
        until(fn() => in_array(['complete', true, null], reportRows($report), true), 'Native contracts', 40);
        $rows = reportRows($report);
        foreach ($rows as $row) {
            ensure((bool) $row[1], json_encode($row));
        }
        echo (count($rows) - 1) . " native checks passed\n";
    } else {
        $launch('tests/runtime/plugin-ui/app.php', 'Plugin probe');
        pluginUI($ui, $report);
    }
} elseif (getenv('SURFACE_SIZING_ONLY') === '1') {
    $launch('tests/runtime/control-sizing/app.php', 'Control sizing');
    sizing($ui);
} elseif (getenv('SURFACE_GPU_ONLY') === '1') {
    $launch('tests/runtime/gpu/app.php', 'Surface GPU Probe');
    gpu($ui);
} elseif (getenv('SURFACE_RELOAD_ONLY') === '1') {
    reloadUI($ui);
} elseif (getenv('SURFACE_FINANCE_ONLY') === '1') {
    $launch('examples/finance/app.php', 'Ledger / SurfacePHP');
    $ui->press('Description');
    $ui->type('Groceries');
    $ui->press('Amount');
    $ui->type('25');
    $ui->press('Add');
    $ledger = "$ui->dir/data/surface-finance/transactions.json";
    $items = until(fn() => is_file($ledger) ? readJson($ledger) : null, 'Transaction');
    ensure($items[0]->description === 'Groceries' && $items[0]->cents === 2500, 'Wrong transaction');
    $ui->press('Delete');
    until(fn() => readJson($ledger) === [], 'Transaction removal');
    $ui->shot('finance-deleted');
} else {
    $launch('examples/todo/app.php', 'Surface Todo');
    $ui->press('Add', -100);
    $ui->type('surface test');
    $ui->press('Add');
    $storage = "$ui->dir/data/surface-todo/tasks.json";
    $tasks = until(fn() => is_file($storage) ? (array) readJson($storage) : null, 'Task storage');
    $key = array_key_first($tasks);
    ensure((array) $tasks[$key] == ['title' => 'surface test', 'done' => false], 'Wrong task');
    $ui->visible('added', 'Delete');
    [$x, $y] = $ui->point('test');
    $ui->command('click', max(30, $x - 70), $y);
    until(fn() => ((array) readJson($storage))[$key]->done === true, 'Task completion');
    $ui->press('Delete');
    until(fn() => readJson($storage) === [], 'Task removal');
    $ui->shot('deleted');
    $launch('examples/controls/app.php', 'SurfacePHP');
    $ui->press('settings');
    ensure(str_contains($ui->visible('controls-settings', '35%'), 'Settings'), 'Settings page');
    $width = getimagesize("$ui->artifacts/controls-settings.png")[0] - 48;
    $ui->command('drag', 24 + round($width * .35), $ui->point('35%')[1] + 32, 24 + round($width * .8));
    until(fn() => preg_match('/(\d+)%/', textOf($ui->rows('controls-slider')), $m) && $m[1] > 65, 'Slider drag');
    $ui->press('Back');
    ensure(str_contains($ui->visible('controls-back', 'Controls'), 'Open'), 'Back navigation');
    if ($runtime) {
        $launch('examples/nsh.php', 'Surface NSH');
        foreach ([
            ['Native',   'Pressed: 1'],
            ['Native',   'Pressed: 2'],
            ['Platform', 'linux'],
        ] as [$button, $label]) {
            $ui->press($button);
            $ui->visible("nsh-$button", $label);
        }
        $ui->press('Measure');
        until(fn() => preg_match(
            '/Button width:\s*[1-9]\d* pt/',
            textOf($ui->rows('nsh-measure')),
        ), 'Button measurement');
        $ui->press('Rendered');
        $ui->visible('nsh-renderer', 'Rendered 1');
        $launch('examples/nsh-editor.php', 'Surface Editor');
        $ui->press('Replace');
        $ui->visible('editor-updated', 'Editor updated');
        $ui->press('Read');
        $ui->visible('editor-read', 'Read: Updated from PHP');
        $launch('examples/nsh-native.php', 'Surface Native');
        $ui->press('Create');
        $ui->visible('native-class', 'Native class count: 1');
        $ui->press('Animate');
        $ui->visible('native-animation', 'Animation done');
        $ui->press('Play');
        until(fn() => str_contains(output([
            'tesseract',
            $ui->shot('native-motion'),
            'stdout',
        ]), 'Motion done'), 'Motion playback');
    }
}
echo "GUI interaction tests passed\n";
