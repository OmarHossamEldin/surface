<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Surface\Nsh;
use Surface\NshCallbacks;
use Surface\Path2D;

final class NshCoreTest extends TestCase
{
    public function testResponderClaimAndMovement(): void
    {
        $movement = null;
        $claim = ['phase' => 'pan', 'capture' => true, 'blockNative' => false];
        $node = new Nsh(
            'pad',
            'View',
            ['claimTouches' => $claim, 'keepTouches' => true],
            handlers: [
                'responderMove' => static function ($event) use (&$movement): void {
                    $movement = $event['gesture']['delta'];
                },
            ],
        );
        self::assertSame($claim, $node->props()['attributes']->claimTouches);
        self::assertSame(['responderMove'], $node->props()['events']);
        $node->handle('responderMove', ['gesture' => ['delta' => ['x' => 6, 'y' => 3]]]);
        self::assertSame(['x' => 6, 'y' => 3], $movement);
    }

    public function testCanvasCopiesAndCombinesPaths(): void
    {
        $source = new Path2D()->rect(1, 2, 3, 4);
        $copy = new Path2D($source);
        $source->lineTo(5, 6);
        $extra = new Path2D('M1 1L4 4Z');
        $copy->addPath($extra);
        $extra->closePath();
        $node = new Nsh('drawing', 'Canvas', ['commands' => [['fill', $copy, 'evenOdd']]]);
        $props = json_decode(
            json_encode($node->props(), JSON_THROW_ON_ERROR),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertSame(
            [['rect', 1, 2, 3, 4], ['svg', 'M1 1L4 4Z']],
            $props['attributes']['commands'][0][1]['$nshPath'],
        );
    }

    public function testInvalidPathCoordinatesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Path2D()->moveTo(INF, 0);
    }

    public function testWebViewResourceResponseCarriesOriginalRequestId(): void
    {
        $node = new Nsh(
            'page',
            'WebView',
            ['urlSchemes' => ['app-icon']],
            handlers: [
                'resourceRequest' => static fn($event) => Nsh::call('WebView.respondResource', [
                    'page',
                    $event['id'],
                    ['mime' => 'image/png', 'base64' => base64_encode("\0\xff")],
                ]),
            ],
        );
        $node->handle('resourceRequest', ['id' => '7', 'method' => 'GET', 'url' => 'app-icon://icons/logo']);
        $calls = NshCallbacks::calls();
        $call = end($calls);
        NshCallbacks::commitSnapshot();
        self::assertSame('WebView.respondResource', $call['method']);
        self::assertSame(['page', '7', ['mime' => 'image/png', 'base64' => 'AP8=']], $call['arguments']);
    }
}
