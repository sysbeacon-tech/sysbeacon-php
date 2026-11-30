<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Resource;

use SysBeacon\Sdk\Client;
use SysBeacon\Sdk\Heartbeat;
use SysBeacon\Sdk\Page;

/**
 * /api/heartbeats
 */
final class Heartbeats
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function all(array $filters = []): Page
    {
        $payload = $this->client->get('heartbeats', $filters);

        return new Page(
            array_map(
                static fn (array $row): Heartbeat => Heartbeat::fromArray($row),
                array_values($payload['data'] ?? [])
            ),
            $payload['meta'] ?? [],
            $payload['links'] ?? []
        );
    }

    public function get(int $heartbeatId): Heartbeat
    {
        $payload = $this->client->get('heartbeats/' . $heartbeatId);

        return Heartbeat::fromArray($payload['data'] ?? []);
    }

    /**
     * @param array<string, mixed> $filters
     * @return \Generator<int, Heartbeat>
     */
    public function each(array $filters = []): \Generator
    {
        $page = 1;

        while (true) {
            $chunk = $this->all($filters + ['page' => $page]);

            foreach ($chunk as $heartbeat) {
                yield $heartbeat;
            }

            if (!$chunk->hasMorePages() || $chunk->isEmpty()) {
                return;
            }

            $page++;
        }
    }
}
