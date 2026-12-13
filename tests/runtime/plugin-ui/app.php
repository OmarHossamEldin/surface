<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD');
require dirname(__DIR__, levels: 3) . '/apps/surface-go/vendor/autoload.php';

use Surface\App;
use Surface\Charts\Charts;
use Surface\Column;
use Surface\Editor\Editor;
use Surface\EmojiPicker\EmojiPicker;
use Surface\Math\Math;
use Surface\Photos\Photos;
use Surface\Push\Push;
use Surface\RichEditor\RichEditor;
use Surface\Row;
use Surface\Speech\Speech;
use Surface\SyntaxHighlight\SyntaxHighlight;
use Surface\Terminal\Terminal;

function record(string $name): Closure
{
    return static function ($value = null, $error = null) use ($name): void {
        file_put_contents(
            getenv('SURFACE_DATA_DIR') . '/results.jsonl',
            json_encode([$name, $value, $error], JSON_THROW_ON_ERROR) . "\n",
            FILE_APPEND,
        );
    };
}

$rows = [['x' => 1, 'y' => 2], ['x' => 2, 'y' => 8], ['x' => 3, 'y' => 4]];
App::run(
    new Row(
        'root',
        [
            new Column(
                'left',
                [
                    Editor::view('code', 'original', 'php', class: 'w-96 h-24'),
                    RichEditor::view('doc', class: 'w-96 h-24'),
                    Terminal::view('term', class: 'w-96 h-24'),
                    Charts::bar('bars', $rows, 'x', 'y', 'w-96 h-32 fill-blue-500'),
                    Charts::line('line', $rows, 'x', 'y', 'w-96 h-32 stroke-blue-500'),
                ],
                spacing: 8,
            ),
            new Column('right', [
                Math::formula('formula', '\frac{1}{2} + x^2', 'w-96 h-24'),
                SyntaxHighlight::code('syntax', '<?php echo "Surface";', 'php', 'w-96 h-24'),
                EmojiPicker::view('emoji', record('emoji'), class: 'w-96 h-96'),
            ]),
        ],
        spacing: 16,
        padding: 12,
    ),
    'Plugin probe',
    840,
    660,
);

Editor::setValue('code', 'Changed', static fn() => Editor::value('code', record('editor')));
RichEditor::insertText('doc', 'Inserted', static fn() => RichEditor::document('doc', record('rich')));
Terminal::write('term', 'Written', static fn() => Terminal::text('term', record('terminal')));
Push::available(record('push'));
Push::setPresentation(true, false, true, false, 'probe', static fn() => Push::presentation(record('thread'), 'probe'));
Speech::available(record('speech'));
Photos::access(record('photos'));
Photos::pickerAvailable(record('picker'));
Photos::recent(record('recent'));
Push::register(record('register'));
Speech::recognize(static fn(string $session) => Speech::next($session, record('recognize')));
