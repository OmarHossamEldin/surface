<?php

declare(strict_types=1);

use Surface\App;

$directory = sys_get_temp_dir().'/surface-todo-test-'.bin2hex(random_bytes(8));
putenv("XDG_DATA_HOME=$directory");
(static function (): void {
    require dirname(__DIR__).'/examples/todo/app.php';
})();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    App::snapshot();
    App::dispatch('draft', 'change', 'Ship SurfacePHP');
    $snapshot = App::dispatch('add', 'click');
    check(str_contains($snapshot, 'Ship SurfacePHP'), 'Task is shown in UI');
    $file = "$directory/surface-todo/tasks.json";
    $data = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $id = array_key_first($data);
    check($data[$id]['done'] === false, 'New task is persisted');
    $snapshot = App::dispatch("done-$id", 'change', true);
    check(str_contains($snapshot, '0 tasks remaining'), 'Task completion updates UI');
    check(json_decode(file_get_contents($file), true)[$id]['done'] === true, 'Completion is persisted');
    App::dispatch("delete-$id", 'click');
    check(json_decode(file_get_contents($file), true) === [], 'Deletion is persisted');
    echo "Todo application tests passed\n";
} finally {
    if (isset($file) && is_file($file)) {
        unlink($file);
    }
    if (is_dir("$directory/surface-todo")) {
        rmdir("$directory/surface-todo");
    }
    if (is_dir($directory)) {
        rmdir($directory);
    }
}
