<?php

declare(strict_types=1);

namespace Surface;

use Psr\Http\Client\ClientInterface;
use UnexpectedValueException;

/** @internal Present a paired application and an optional local Home toolbar. */
final readonly class PreviewSession
{
    private PreviewConnection $connection;
    private ?string $homeId;

    public function __construct(
        string $url,
        #[\SensitiveParameter]
        string $token,
        bool $showHome,
        ?ClientInterface $http,
    ) {
        $this->connection = new PreviewConnection($url, $token, $http);
        $this->homeId = $showHome ? 'surface-go-' . bin2hex(random_bytes(12)) : null;
    }

    public function isHomeEvent(string $id, string $event): bool
    {
        return $id === $this->homeId && $event === 'click';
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
        $home = new Row(
            $id . '-toolbar',
            [
                new Text($id . '-label', 'Surface Go', class: 'flex-1 font-semibold text-sm'),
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
