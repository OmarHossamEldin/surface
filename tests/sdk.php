<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Surface\{App, Button, Checkbox, Column, Container, Input, Navigator, Progress, Row, Signal, Slider, Spacer, Storage, Text};

function expectSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected '.var_export($expected, true).', got '.var_export($actual, true));
    }
}

/** @param class-string<Throwable> $exception */
function expectException(string $exception, Closure $call): void
{
    try {
        $call();
    } catch (Throwable $error) {
        if ($error instanceof $exception) {
            return;
        }

        throw $error;
    }

    throw new RuntimeException("Expected $exception");
}

function root(string $snapshot): array
{
    $data = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
    expectSame(1, $data['version']);
    return $data['root'];
}

expectException(LogicException::class, App::snapshot(...));
expectException(LogicException::class, fn () => App::dispatch('none', 'click'));
App::run(new Text('window', 'Window'), title: 'My app', width: 800, height: 600);
expectSame(['title' => 'My app', 'width' => 800, 'height' => 600], json_decode(App::snapshot(), true)['window']);
expectException(InvalidArgumentException::class, fn () => App::run(new Text('x', 'x'), width: 0));

require dirname(__DIR__).'/examples/counter.php';
expectSame([
    'id' => 'counter',
    'type' => 'column',
    'props' => ['spacing' => 8, 'padding' => 16],
    'children' => [
        ['id' => 'count', 'type' => 'text', 'props' => ['text' => 'Count: 0'], 'children' => []],
        ['id' => 'increment', 'type' => 'button', 'props' => ['text' => 'Increment'], 'children' => []],
    ],
], root(App::snapshot()));
expectSame('Count: 0', root(App::snapshot())['children'][0]['props']['text']);
expectSame('Count: 1', root(App::dispatch('increment', 'click'))['children'][0]['props']['text']);
expectSame('Count: 2', root(App::dispatch('increment', 'click'))['children'][0]['props']['text']);

require dirname(__DIR__).'/examples/forms.php';
$form = root(App::snapshot());
expectSame(['value' => '', 'placeholder' => 'Your name'], $form['children'][1]['props']);
expectSame(['text' => 'Subscribe to updates', 'value' => false], $form['children'][2]['props']);
expectSame('row', $form['children'][3]['type']);
$form = root(App::dispatch('name', 'change', '世界'));
expectSame('世界', $form['children'][1]['props']['value']);
$form = root(App::dispatch('subscribe', 'change', true));
expectSame(true, $form['children'][2]['props']['value']);
expectSame('Hello 世界! Subscribed.', $form['children'][3]['children'][1]['props']['text']);
foreach ([
    ['name', 'change', true],
    ['subscribe', 'change', 'true'],
    ['subscribe', 'click', null],
    ['reset', 'click', false],
    ['heading', 'click', null],
    ['absent', 'click', null],
] as [$id, $event, $value]) {
    expectException(InvalidArgumentException::class, fn () => App::dispatch($id, $event, $value));
}
expectSame($form, root(App::snapshot()));
$form = root(App::dispatch('reset', 'click'));
expectSame('', $form['children'][1]['props']['value']);
expectSame(false, $form['children'][2]['props']['value']);

$items = new Signal(['a', 'b', 'c']);
$clicked = new Signal([]);
App::run(fn () => new Column('list', [
    ...array_map(fn ($item) => new Button("item-$item", $item, function () use ($item, $items, $clicked): void {
        $clicked->value[] = $item;
        $items->set(array_values(array_filter($items->get(), fn ($id) => $id !== $item)));
    }), $items->get()),
    new Button('reverse', 'Reverse', fn () => $items->set(array_reverse($items->get()))),
]));
expectSame(['item-a', 'item-b', 'item-c', 'reverse'], array_column(root(App::snapshot())['children'], 'id'));
expectSame(['item-c', 'item-b', 'item-a', 'reverse'], array_column(root(App::dispatch('reverse', 'click'))['children'], 'id'));
expectSame(['item-c', 'item-a', 'reverse'], array_column(root(App::dispatch('item-b', 'click'))['children'], 'id'));
expectException(InvalidArgumentException::class, fn () => App::dispatch('item-b', 'click'));
expectSame(['item-a', 'reverse'], array_column(root(App::dispatch('item-c', 'click'))['children'], 'id'));
expectSame(['b', 'c'], $clicked->get());

expectException(InvalidArgumentException::class, fn () => new Text('', 'Empty ID'));
expectException(InvalidArgumentException::class, fn () => new Text(' id ', 'Whitespace ID'));
expectException(InvalidArgumentException::class, fn () => new Row('invalid', ['not a node']));
expectException(InvalidArgumentException::class, fn () => new Column('invalid', ['key' => new Text('x', 'x')]));
expectException(InvalidArgumentException::class, fn () => new Row('invalid', spacing: -1));
expectException(InvalidArgumentException::class, fn () => new Row('invalid', padding: INF));
App::run(new Column('duplicate', [new Row('nested', [new Text('duplicate', 'Duplicate')])]));
expectException(InvalidArgumentException::class, App::snapshot(...));
App::run(fn () => 42);
expectException(UnexpectedValueException::class, App::snapshot(...));
App::run(new Text('unicode', 'Hello "世界"'));
expectSame('Hello "世界"', root(App::snapshot())['props']['text']);
App::run(new Text('bad-utf8', "\xFF"));
expectException(JsonException::class, App::snapshot(...));
App::run(new Button('fail', 'Fail', fn () => throw new DomainException('Click failed')));
expectException(DomainException::class, fn () => App::dispatch('fail', 'click'));

$value = new Signal(0.5);
$clicks = new Signal(0);
App::run(fn () => new Column('controls', [
    new Text('title', 'Volume', fontSize: 18.5),
    new Spacer('gap', 12),
    new Slider('slider', $value->get(), $value->set(...), min: 0, max: 1, step: 0.25),
    new Progress('progress', $value->get(), max: 1),
    new Button('disabled', 'Disabled', fn () => $clicks->value++, disabled: true),
]));
$controls = root(App::snapshot())['children'];
expectSame(['text' => 'Volume', 'fontSize' => 18.5], $controls[0]['props']);
expectSame(['id' => 'gap', 'type' => 'spacer', 'props' => ['size' => 12], 'children' => []], $controls[1]);
expectSame(['id' => 'slider', 'type' => 'slider', 'props' => ['value' => 0.5, 'min' => 0, 'max' => 1, 'step' => 0.25], 'children' => []], $controls[2]);
expectSame(['id' => 'progress', 'type' => 'progress', 'props' => ['value' => 0.5, 'min' => 0, 'max' => 1], 'children' => []], $controls[3]);
expectSame(['text' => 'Disabled', 'disabled' => true], $controls[4]['props']);
$controls = root(App::dispatch('slider', 'change', 0.75))['children'];
expectSame(0.75, $controls[2]['props']['value']);
expectSame(0.75, $controls[3]['props']['value']);
expectSame(1, root(App::dispatch('slider', 'change', 1))['children'][3]['props']['value']);
App::dispatch('disabled', 'click');
expectSame(0, $clicks->get());
foreach ([true, '0.5', null, -1, 2, INF, NAN] as $invalid) {
    expectException(InvalidArgumentException::class, fn () => App::dispatch('slider', 'change', $invalid));
}
expectException(InvalidArgumentException::class, fn () => App::dispatch('slider', 'click', 1));
expectException(InvalidArgumentException::class, fn () => App::dispatch('progress', 'change', 1));
expectException(InvalidArgumentException::class, fn () => new Slider('bad', -1, fn () => null));
expectException(InvalidArgumentException::class, fn () => new Slider('bad', 0, fn () => null, max: 0));
expectException(InvalidArgumentException::class, fn () => new Slider('bad', 0, fn () => null, step: 0));
expectException(InvalidArgumentException::class, fn () => new Progress('bad', NAN));
expectException(InvalidArgumentException::class, fn () => new Progress('bad', 101));
expectException(InvalidArgumentException::class, fn () => new Spacer('bad', -1));
expectException(InvalidArgumentException::class, fn () => new Text('bad', 'bad', fontSize: INF));

$navigator = new Navigator('/');
expectSame('/', $navigator->current());
expectSame(false, $navigator->canPop());
$navigator->push('/settings');
$navigator->push('/profile');
$navigator->replace('/account');
expectSame('/account', $navigator->current());
expectSame(true, $navigator->canPop());
expectSame('/settings', $navigator->pop());
expectSame('/', $navigator->pop());
expectSame('/', $navigator->pop());
expectException(InvalidArgumentException::class, fn () => $navigator->push(''));

interface TestService {}
final class TestImplementation implements TestService {}
final class TestConsumer
{
    public function __construct(public TestService $service, public int $count = 2) {}
}
final class TestCycle
{
    public function __construct(public TestCycle $cycle) {}
}
final class TestScalar
{
    public function __construct(public string $name) {}
}
$container = new Container();
expectException(RuntimeException::class, fn () => $container->get(TestConsumer::class));
$container->bind(TestService::class, TestImplementation::class);
$consumer = $container->get(TestConsumer::class);
expectSame(TestImplementation::class, $consumer->service::class);
expectSame(2, $consumer->count);
$container->bind(Navigator::class, $navigator);
expectSame($navigator, $container->get(Navigator::class));
$container->bind('factory', fn (Container $c) => $c->get(Navigator::class));
expectSame($navigator, $container->get('factory'));
expectException(RuntimeException::class, fn () => $container->get(TestCycle::class));
expectException(RuntimeException::class, fn () => $container->get(TestScalar::class));
expectException(RuntimeException::class, fn () => $container->get('missing'));

$storageRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'surface-sdk-'.bin2hex(random_bytes(8));
$originalEnvironment = [];
foreach (['SURFACE_DATA_DIR', 'XDG_DATA_HOME', 'HOME', 'APPDATA'] as $key) {
    $originalEnvironment[$key] = getenv($key);
}
$removeTree = function (string $path) use (&$removeTree): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $removeTree($path.DIRECTORY_SEPARATOR.$entry);
            }
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
};
try {
    putenv('SURFACE_DATA_DIR='.$storageRoot.'/app');
    $storage = new Storage('example.app');
    expectSame(realpath($storageRoot.'/app'), $storage->directory());
    expectSame(false, $storage->exists('settings/世界.json'));
    expectSame(false, $storage->delete('settings/世界.json'));
    expectException(RuntimeException::class, fn () => $storage->read('missing'));
    $settings = ['greeting' => '世界', 'volume' => 1.0, 'enabled' => false];
    $storage->writeJson('settings/世界.json', $settings);
    expectSame($settings, (new Storage('example.app'))->readJson('settings/世界.json'));
    expectSame(true, $storage->exists('settings/世界.json'));
    expectException(JsonException::class, fn () => $storage->writeJson('settings/世界.json', INF));
    expectSame($settings, $storage->readJson('settings/世界.json'));
    $oldFile = PHP_OS_FAMILY !== 'Windows' ? fopen($storageRoot.'/app/settings/世界.json', 'rb') : null;
    $storage->writeJson('settings/世界.json', ['updated' => true]);
    if (is_resource($oldFile)) {
        expectSame($settings, json_decode(stream_get_contents($oldFile), true, flags: JSON_THROW_ON_ERROR));
        fclose($oldFile);
    }
    expectSame(['updated' => true], (new Storage())->readJson('settings/世界.json'));
    expectSame(['.', '..', '世界.json'], scandir($storageRoot.'/app/settings'));
    $storage->write('empty', '');
    expectSame('', $storage->read('empty'));
    $storage->write('broken.json', '{');
    expectException(JsonException::class, fn () => $storage->readJson('broken.json'));
    expectException(RuntimeException::class, fn () => $storage->write('settings', 'not a directory'));
    expectException(RuntimeException::class, fn () => $storage->write('empty/child', 'not a file'));
    expectException(RuntimeException::class, fn () => $storage->delete('settings'));
    foreach (['', '.', '..', '../escape', 'nested/../escape', '/absolute', 'a//b', 'a/', 'C:/escape', 'a\\b', "bad\0name", 'NUL.txt'] as $invalid) {
        expectException(InvalidArgumentException::class, fn () => $storage->write($invalid, 'bad'));
        expectException(InvalidArgumentException::class, fn () => $storage->read($invalid));
        expectException(InvalidArgumentException::class, fn () => $storage->exists($invalid));
        expectException(InvalidArgumentException::class, fn () => $storage->delete($invalid));
    }
    expectException(InvalidArgumentException::class, fn () => new Storage('../escape'));
    if (PHP_OS_FAMILY !== 'Windows') {
        mkdir($storageRoot.'/outside');
        symlink($storageRoot.'/outside', $storageRoot.'/app/link');
        symlink($storageRoot.'/outside/missing', $storageRoot.'/app/dangling');
        expectException(RuntimeException::class, fn () => $storage->write('link/escape', 'bad'));
        expectException(RuntimeException::class, fn () => $storage->write('dangling', 'bad'));
        expectSame(false, file_exists($storageRoot.'/outside/escape'));
    }
    expectSame(true, $storage->delete('settings/世界.json'));
    expectSame(false, $storage->exists('settings/世界.json'));
    putenv('SURFACE_DATA_DIR=relative');
    expectException(RuntimeException::class, fn () => new Storage());
    putenv('SURFACE_DATA_DIR='.$storageRoot.'/app/empty');
    expectException(RuntimeException::class, fn () => new Storage());
    putenv('SURFACE_DATA_DIR');
    putenv('XDG_DATA_HOME='.$storageRoot.'/xdg');
    putenv('HOME='.$storageRoot.'/home');
    putenv('APPDATA='.$storageRoot.'/appdata');
    $fallback = match (PHP_OS_FAMILY) {
        'Windows' => $storageRoot.'/appdata',
        'Darwin' => $storageRoot.'/home/Library/Application Support',
        default => $storageRoot.'/xdg',
    };
    $first = new Storage('first');
    $second = new Storage('second');
    expectSame(realpath($fallback.'/first'), $first->directory());
    $first->write('private', 'first');
    expectSame(false, $second->exists('private'));
    putenv('XDG_DATA_HOME');
    if (!in_array(PHP_OS_FAMILY, ['Windows', 'Darwin'], true)) {
        $homeStorage = new Storage('home-app');
        expectSame(realpath($storageRoot.'/home/.local/share/home-app'), $homeStorage->directory());
    }
    putenv('HOME');
    putenv('APPDATA');
    expectException(RuntimeException::class, fn () => new Storage());
} finally {
    foreach ($originalEnvironment as $key => $value) {
        putenv($value === false ? $key : $key.'='.$value);
    }
    $removeTree($storageRoot);
}

echo "SDK tests passed\n";
