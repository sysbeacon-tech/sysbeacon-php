<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Resource;

use SysBeacon\Sdk\Client;
use SysBeacon\Sdk\Monitor;
use SysBeacon\Sdk\Page;

/**
 * /api/monitors
 */
final class Monitors
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * @param array<string, mixed> $filters Page number, results per page and the API filters.
     */
    public function all(array $filters = []): Page
    {
        $payload = $this->client->get('monitors', $filters);

        return new Page(
            array_map(
                static fn (array $row): Monitor => Monitor::fromArray($row),
                array_values($payload['data'] ?? [])
            ),
            $payload['meta'] ?? [],
            $payload['links'] ?? []
        );
    }

    public function get(int $monitorId): Monitor
    {
        $payload = $this->client->get('monitors/' . $monitorId);

        return Monitor::fromArray($payload['data'] ?? []);
    }

    /**
     * The one question most jobs ask: is this monitor up right now?
     */
    public function isUp(int $monitorId): bool
    {
        return $this->get($monitorId)->isUp();
    }

    /**
     * Walks every page and yields one monitor at a time.
     *
     * @param array<string, mixed> $filters
     * @return \Generator<int, Monitor>
     */
    public function each(array $filters = []): \Generator
    {
        $page = 1;

        while (true) {
            $chunk = $this->all($filters + ['page' => $page]);

            foreach ($chunk as $monitor) {
                yield $monitor;
            }

            if (!$chunk->hasMorePages() || $chunk->isEmpty()) {
                return;
            }

            $page++;
        }
    }
}
