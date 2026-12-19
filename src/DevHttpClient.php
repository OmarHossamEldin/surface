<?php

declare(strict_types=1);

namespace Surface;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Optional PSR-18 request timings for surface dev --inspect. */
final readonly class DevHttpClient implements ClientInterface
{
    public function __construct(
        private ClientInterface $client,
    ) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (getenv('SURFACE_DEVTOOLS') !== '1' || getenv('SURFACE_PREVIEW_HOST') !== '1') {
            return $this->client->sendRequest($request);
        }
        $started = hrtime(true);
        $status = 'failed';
        try {
            $response = $this->client->sendRequest($request);
            $status = (string) $response->getStatusCode();
            return $response;
        } finally {
            $target = $request->getMethod() . ' ' . $request->getUri()->getHost();
            $target = preg_replace('/[^a-zA-Z0-9. :_-]/', '?', substr($target, 0, 280));
            fwrite(STDERR, sprintf("[HTTP] %s → %s · %.1f ms\n", $target, $status, (hrtime(true) - $started) / 1e6));
        }
    }
}
