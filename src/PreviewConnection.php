<?php

declare(strict_types=1);

namespace Surface;

use Psr\Http\Client\ClientInterface;
use RuntimeException;

/** @internal Surface Go's authenticated connection to a development server. */
final class PreviewConnection
{
    private ?string $initial;
    private readonly PreviewTransport $transport;
    private readonly PreviewPlugins $plugins;
    private float $nextTick = 0;
    private ?string $pluginSnapshot = null;
    private ?string $failure = null;
    private int $failedPolls = 0;

    public function failure(): ?string
    {
        // A suspended mobile client may lose a single poll. Keep its mounted UI
        // until a fresh snapshot request also fails.
        return $this->failedPolls >= 2 ? $this->failure : null;
    }

    public function __construct(
        string $url,
        #[\SensitiveParameter]
        string $token,
        ?ClientInterface $http = null,
        ?PreviewPlugins $plugins = null,
    ) {
        $this->transport = new PreviewTransport($url, $token, $http);
        $this->plugins = $plugins ?? new PreviewPlugins();
        $this->initial = $this->request(['action' => 'snapshot']) ?? throw new RuntimeException(
            'The preview server returned no application.',
        );
    }

    public function snapshot(): string
    {
        if ($this->initial !== null) {
            $snapshot = $this->initial;
            $this->initial = null;
            return $snapshot;
        }
        return $this->request(['action' => 'snapshot']) ?? throw new RuntimeException('No preview snapshot');
    }

    public function dispatch(string $id, string $event, array|\stdClass|string|int|float|bool|null $value): string
    {
        return (
            $this->request([
                'action' => 'event',
                'id' => $id,
                'event' => $event,
                'value' => $value,
            ]) ?? throw new RuntimeException('No preview event result')
        );
    }

    public function tick(): ?string
    {
        NativeRequest::tick();
        if ($this->pluginSnapshot !== null) {
            $snapshot = $this->pluginSnapshot;
            $this->pluginSnapshot = null;
            return $snapshot;
        }
        $now = microtime(true);
        if ($now < $this->nextTick) {
            return null;
        }
        $this->nextTick = $now + 0.2;
        try {
            // A response lost during reload may have contained the only fresh tree.
            $snapshot = $this->failure === null ? $this->request(['action' => 'tick']) : $this->snapshot();
            $this->failure = null;
            $this->failedPolls = 0;
            return $snapshot;
        } catch (RuntimeException|\JsonException $error) {
            if (++$this->failedPolls === 2) {
                App::logger()->warning('Surface Go preview connection interrupted.');
            }
            $this->failure = $error->getMessage();
            $this->nextTick = microtime(true) + 1;
            return null;
        }
    }

    /** @param array<string, array|\stdClass|string|int|float|bool|null> $payload */
    private function request(array $payload): ?string
    {
        $snapshot = $this->transport->request($payload);
        if ($snapshot === null) {
            return null;
        }
        $this->plugins->process($snapshot, $this->deliverPluginResult(...));
        return json_encode($snapshot, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, array|\stdClass|string|int|float|bool|null> $result */
    private function deliverPluginResult(array $result): void
    {
        try {
            $this->pluginSnapshot = $this->dispatch('', '__service_result', $result);
        } catch (RuntimeException|\JsonException) {
            App::logger()->debug('Preview plugin result was not delivered.');
        }
    }
}
