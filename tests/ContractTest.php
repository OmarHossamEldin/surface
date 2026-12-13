<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Surface\Hybrid;
use Surface\Native;

final class ContractTest extends TestCase
{
    public function testHybridActionsAndRouteBoundary(): void
    {
        $previous = getenv('SURFACE_HYBRID_URL');
        putenv('SURFACE_HYBRID_URL=http://127.0.0.1:8765/__surface_launch/' . str_repeat('a', times: 64));
        try {
            $calls = 0;
            $view = Hybrid::view('page', '/cart?a=1&b=2', ['close' => static function () use (&$calls): void {
                ++$calls;
            }]);
            foreach (['unknown', ['close'], null, 'close'] as $message) {
                $view->handle('message', $message);
            }
            self::assertSame(1, $calls);
            foreach (['//remote', "/\n", '/\\remote', '/__surface_launch/x', 'https://remote'] as $path) {
                try {
                    Hybrid::view('page', $path);
                    self::fail('Accepted non-local path');
                } catch (InvalidArgumentException $error) {
                    self::assertStringContainsString('local', $error->getMessage());
                }
            }
        } finally {
            putenv($previous === false ? 'SURFACE_HYBRID_URL' : 'SURFACE_HYBRID_URL=' . $previous);
        }
    }

    public function testRejectInvalidRequestsBeforeHostDispatch(): void
    {
        foreach ([['../device', 'info', []], ['device', "info\0", []], ['device', 'info', [INF]]] as $args) {
            try {
                Native::request(...$args);
                self::fail('Invalid request reached host');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('Invalid', $error->getMessage());
            }
        }
    }
}
