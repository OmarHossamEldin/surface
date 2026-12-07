<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Surface\App;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TodoTest extends TestCase
{
    public function testTaskCreationCompletionAndDeletionArePersisted(): void
    {
        $directory = sys_get_temp_dir() . '/surface-todo-test-' . bin2hex(random_bytes(8));
        $previous = getenv('SURFACE_DATA_DIR');
        putenv("SURFACE_DATA_DIR={$directory}");
        $file = "{$directory}/tasks.json";
        try {
            require dirname(__DIR__) . '/examples/todo/app.php';

            App::snapshot();
            App::dispatch('draft', 'change', 'Ship SurfacePHP');
            self::assertStringContainsString('Ship SurfacePHP', App::dispatch('add', 'click'));
            $data = json_decode(file_get_contents($file), associative: true, flags: JSON_THROW_ON_ERROR);
            $id = array_key_first($data);
            self::assertFalse($data[$id]['done']);
            self::assertStringContainsString('0 tasks remaining', App::dispatch("done-{$id}", 'change', true));
            self::assertTrue(
                json_decode(file_get_contents($file), associative: true, flags: JSON_THROW_ON_ERROR)[$id]['done'],
            );
            App::dispatch("delete-{$id}", 'click');
            self::assertSame([], json_decode(file_get_contents($file), associative: true, flags: JSON_THROW_ON_ERROR));
        } finally {
            putenv($previous === false ? 'SURFACE_DATA_DIR' : 'SURFACE_DATA_DIR=' . $previous);
            if (is_file($file)) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
}
