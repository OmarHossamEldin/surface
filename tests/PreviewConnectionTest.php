<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Surface\PreviewConnection;

final class PreviewConnectionTest extends TestCase
{
    public function testPsrHttpClientCanBeInjected(): void
    {
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"ok":true,"snapshot":{"version":1,"root":{"id":"initial"}}}'),
            new Response(200, [], '{"ok":true,"snapshot":{"version":1,"root":{"id":"updated"}}}'),
        ]));
        $handler->push(Middleware::history($history));
        $token = str_repeat('a', times: 43);
        $connection = new PreviewConnection('http://127.0.0.1:8765', $token, new Client(['handler' => $handler]));

        self::assertSame('initial', json_decode($connection->snapshot(), associative: true)['root']['id']);
        self::assertSame(
            'updated',
            json_decode($connection->dispatch('button', 'click', null), associative: true)['root']['id'],
        );
        self::assertCount(2, $history);
        $request = $history[1]['request'];
        self::assertSame('1', $request->getHeaderLine('Surface-Preview-Protocol'));
        self::assertSame('Bearer ' . $token, $request->getHeaderLine('Authorization'));
        self::assertSame(
            ['action' => 'event', 'id' => 'button', 'event' => 'click', 'value' => null],
            json_decode((string) $request->getBody(), associative: true),
        );
    }

    public function testIncompatibleServerIsRejectedBeforeRendering(): void
    {
        $client = new Client(['handler' => new MockHandler([
            new Response(200, ['Surface-Preview-Protocol' => '2'], '{"ok":true,"snapshot":{}}'),
        ])]);
        $this->expectExceptionMessage('Incompatible preview protocol');
        new PreviewConnection('http://127.0.0.1:8765', str_repeat('a', times: 43), $client);
    }

    public function testReconnectRequestsFullSnapshotInsteadOfReplayingEvents(): void
    {
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"ok":true,"snapshot":{"version":1,"root":{"id":"before"}}}'),
            new Response(503),
            new Response(200, [], '{"ok":true,"snapshot":{"version":1,"root":{"id":"after"}}}'),
        ]));
        $handler->push(Middleware::history($history));
        $session = new Surface\PreviewSession('http://localhost:8765', str_repeat('a', times: 43), true, new Client([
            'handler' => $handler,
        ]));
        self::assertStringContainsString('before', $session->snapshot());
        $offline = json_decode($session->tick())->root->children[1]->children[0];
        self::assertStringContainsString('Reconnecting', $offline->props->text);
        self::assertSame([], $offline->children);
        self::assertNull($session->tick());
        usleep(1_050_000);
        self::assertStringContainsString('after', $session->tick());
        self::assertSame('snapshot', json_decode((string) $history[2]['request']->getBody())->action);
    }

    public function testOversizedResponsesAreRejected(): void
    {
        $client = new Client(['handler' => new MockHandler([new Response(
            200,
            [],
            str_repeat('x', (8 * 1024 * 1024) + 1),
        )])]);
        $this->expectException(RuntimeException::class);
        new PreviewConnection('http://127.0.0.1:8765', str_repeat('a', times: 43), $client);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPluginResultReturnsToPreviewServer(): void
    {
        require __DIR__ . '/fixtures/native-call-host.php';
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(
                200,
                [],
                '{"ok":true,"snapshot":{"version":1,"root":{"id":"initial"},"calls":[{"id":"device-call","method":"Preview.plugin","arguments":["device","info",{}]}]}}',
            ),
            new Response(200, [], '{"ok":true,"snapshot":{"version":1,"root":{"id":"updated"}}}'),
        ]));
        $handler->push(Middleware::history($history));
        $connection = new PreviewConnection('http://127.0.0.1:8765', str_repeat('a', times: 43), new Client([
            'handler' => $handler,
        ]));

        self::assertSame([], json_decode($connection->snapshot(), associative: true)['calls']);
        self::assertSame('updated', json_decode($connection->tick(), associative: true)['root']['id']);
        self::assertCount(2, $history);
        $body = json_decode((string) $history[1]['request']->getBody(), associative: true);
        self::assertSame('__service_result', $body['event']);
        self::assertSame('device-call', $body['value']['id']);
        self::assertTrue($body['value']['ok']);
        self::assertSame('linux', $body['value']['value']['platform']);
    }
}
