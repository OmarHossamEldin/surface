<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Surface\Native;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NativeCallTest extends TestCase
{
    public function testUnavailableHost(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('host is unavailable');
        Native::call('device', 'info');
    }

    public function testResponseEnvelopes(): void
    {
        require __DIR__ . '/fixtures/native-call-host.php';

        self::assertSame(
            ['platform' => 'linux', 'architecture' => 'x86_64', 'family' => 'unix'],
            Native::call('device', 'info'),
        );
        self::assertSame(['hello' => '世界'], Native::call('device', 'echo', ['hello' => '世界']));
        self::assertNull(Native::call('device', 'null'));
    }

    public function testInvalidResponseEnvelopes(): void
    {
        require __DIR__ . '/fixtures/native-call-host.php';

        foreach ([
            ['missing', 'info',         'Plugin not found'],
            ['device',  'missing',      'Unknown operation'],
            ['device',  'bad-json',     'invalid JSON'],
            ['device',  'bad-envelope', 'invalid response envelope'],
            ['device',  'ambiguous',    'invalid response envelope'],
        ] as [$plugin, $operation, $message]) {
            try {
                Native::call($plugin, $operation);
                self::fail("Expected native error: {$message}");
            } catch (RuntimeException $error) {
                self::assertStringContainsString($message, $error->getMessage());
            }
        }
    }
}
