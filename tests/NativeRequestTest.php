<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Surface\App;
use Surface\Native;
use Surface\NativeRequest;
use Surface\Text;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NativeRequestTest extends TestCase
{
    protected function setUp(): void
    {
        require __DIR__ . '/fixtures/native-request-host.php';
    }

    public function testAsyncCompletionUpdatesApplication(): void
    {
        $message = 'pending';
        App::run(static function () use (&$message): Text {
            return new Text('status', $message);
        });
        $request = Native::request('example', 'start', ['id' => 'first']);
        $request->then(static function (string $value) use (&$message): void {
            $message = $value;
        });
        self::assertNull(App::tick());
        self::assertSame('pending', $message);
        $snapshot = json_decode(App::tick(), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('completed', $snapshot['root']['props']['text']);
        self::assertSame('completed', $request->result());
        self::assertNull(App::tick());
    }

    public function testAsyncErrorPreservesOperationName(): void
    {
        $errors = [];
        Native::request('example', 'start', [
            'id' => 'failed',
        ])->then(static fn() => self::fail('Unexpected success'), static function (Throwable $error) use (
            &$errors,
        ): void {
            $errors[] = $error->getMessage();
        });
        self::assertTrue(NativeRequest::tick());
        self::assertSame(1, count($errors));
        self::assertTrue(str_contains($errors[0], 'Operation failed'));
        self::assertTrue(str_contains($errors[0], "operation 'start'"));
        self::assertFalse(str_contains($errors[0], "operation 'poll'"));
        self::assertFalse(NativeRequest::tick());
    }

    public function testImmediateResultsAndCallbacks(): void
    {
        foreach ([null, false, 'immediate', ['message' => 'result']] as $value) {
            $request = Native::request('example', 'immediate', ['value' => $value]);
            self::assertTrue($request->poll());
            self::assertSame($value, $request->result());
            $called = false;
            $request->then(static function (mixed $result) use (&$called, $value): void {
                self::assertSame($value, $result);
                $called = true;
            });
            self::assertFalse($called);
            self::assertTrue(NativeRequest::tick());
            self::assertTrue($called);
            self::assertFalse(NativeRequest::tick());
        }
    }

    public function testDeferredLibraryPreparation(): void
    {
        $request = Native::request('preparing', 'start', ['id' => 'prepared']);
        self::assertFalse($request->poll());
        self::assertFalse($request->poll());
        self::assertFalse($request->poll());
        self::assertTrue($request->poll());
        self::assertSame('completed', $request->result());
    }

    public function testDeferredImmediateResult(): void
    {
        $request = Native::request('preparing_immediate', 'immediate', ['value' => false]);
        self::assertFalse($request->poll());
        self::assertTrue($request->poll());
        self::assertFalse($request->result());
    }

    public function testLibraryPreparationFailure(): void
    {
        try {
            Native::request('prepare_failure', 'start');
            self::fail('Expected preparation failure');
        } catch (\Surface\NativePluginException $error) {
            self::assertSame('Library could not be loaded', $error->reason);
            self::assertSame('start', $error->operation);
        }
    }
}
