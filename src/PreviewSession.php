<?php

declare(strict_types=1);

namespace Surface;

use Psr\Http\Client\ClientInterface;
use UnexpectedValueException;

/** @internal Present a paired application and an optional local Home toolbar. */
final class PreviewSession
{
    private readonly PreviewConnection $connection;
    private readonly ?string $homeId;
    private readonly string $clientName;
    private ?string $shownFailure = null;
    /** @var array<string, true> */
    private array $windowOverrides = [];

    private const WINDOW_DEFAULTS = [
        'Screen.keepAwake' => false,
        'Screen.brightness' => null,
        'Screen.immersive' => false,
        'Screen.navigationBar' => true,
        'Screen.preventScreenshots' => false,
        'Screen.privacyShield' => false,
        'Screen.homeIndicatorAutoHidden' => false,
        'Screen.gestureExclusion' => [],
    ];

    public function __construct(
        string $url,
        #[\SensitiveParameter]
        string $token,
        bool $showHome,
        ?ClientInterface $http,
        ?PreviewPlugins $plugins = null,
    ) {
        $this->connection = new PreviewConnection($url, $token, $http, $plugins);
        $this->clientName = $plugins === null ? 'Surface Go' : 'Dev Client';
        $this->homeId = $showHome ? 'surface-go-' . bin2hex(random_bytes(12)) : null;
    }

    public function isHomeEvent(string $id, string $event): bool
    {
        return $id === $this->homeId && $event === 'click';
    }

    public function restoreWindow(): void
    {
        foreach ($this->windowOverrides as $method => $_) {
            Nsh::call($method, [self::WINDOW_DEFAULTS[$method]]);
        }
    }

    public function snapshot(): string
    {
        return $this->wrap($this->connection->snapshot());
    }

    public function dispatch(string $id, string $event, array|\stdClass|string|int|float|bool|null $value): string
    {
        $snapshot = $this->connection->dispatch($id, $event, $value);
        return in_array($event, ['__nsh_render', '__nsh_release', '__nsh_callback'], strict: true)
            ? $snapshot
            : $this->wrap($snapshot);
    }

    public function tick(): ?string
    {
        $snapshot = $this->connection->tick();
        $error = $this->connection->failure();
        if ($this->homeId !== null && $error !== null && $error !== $this->shownFailure) {
            $this->shownFailure = $error;
            $nodes = [];
            $message = new Text(
                $this->homeId . '-error',
                'Reconnecting... ' . $error,
                class: 'p-4 text-muted-foreground',
            );
            return $this->wrap(json_encode([
                'version' => Protocol::SNAPSHOT,
                'window' => ['title' => $this->clientName, 'width' => 420, 'height' => 800],
                'root' => NodeSnapshot::serialize($message, $nodes),
            ], JSON_THROW_ON_ERROR));
        }
        if ($snapshot !== null) {
            $this->shownFailure = null;
        }
        return $snapshot === null ? null : $this->wrap($snapshot);
    }

    private function wrap(string $snapshot): string
    {
        if ($this->homeId === null) {
            return $snapshot;
        }
        $data = Json::decode($snapshot, associative: false);
        if (!$data instanceof \stdClass || !($data->root ?? null) instanceof \stdClass) {
            throw new UnexpectedValueException('Invalid preview application snapshot.');
        }
        $id = $this->homeId;
        if (is_array($data->calls ?? null)) {
            foreach (Json::items($data->calls) as $call) {
                if ($call instanceof \stdClass && is_string($call->method ?? null)) {
                    if (array_key_exists($call->method, self::WINDOW_DEFAULTS)) {
                        $this->windowOverrides[$call->method] = true;
                    }
                }
            }
        }
        $home = new Row(
            $id . '-toolbar',
            [
                new Text($id . '-label', $this->clientName, class: 'flex-1 font-semibold text-sm'),
                new Button(
                    $id,
                    'Home',
                    static fn() => null,
                    class: 'h-9 px-4 rounded-lg bg-secondary text-secondary-foreground items-center justify-center',
                ),
            ],
            class: 'w-full px-4 py-2 items-center bg-background border-b border-border',
        );
        $nodes = [];
        $data->root = [
            'id' => $id . '-root',
            'type' => 'column',
            'props' => ['class' => 'flex-1 w-full bg-background'],
            'children' => [
                NodeSnapshot::serialize($home, $nodes),
                [
                    'id' => $id . '-body',
                    'type' => 'column',
                    'props' => ['class' => 'flex-1 min-h-0 w-full'],
                    'children' => [$data->root],
                ],
            ],
        ];
        return json_encode($data, JSON_THROW_ON_ERROR);
    }
}
