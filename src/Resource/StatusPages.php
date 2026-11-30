<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Resource;

use SysBeacon\Sdk\Client;
use SysBeacon\Sdk\Page;
use SysBeacon\Sdk\StatusPage;

/**
 * /api/status-pages
 */
final class StatusPages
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
        $payload = $this->client->get('status-pages', $filters);

        return new Page(
            array_map(
                static fn (array $row): StatusPage => StatusPage::fromArray($row),
                array_values($payload['data'] ?? [])
            ),
            $payload['meta'] ?? [],
            $payload['links'] ?? []
        );
    }

    public function get(int $statusPageId): StatusPage
    {
        $payload = $this->client->get('status-pages/' . $statusPageId);

        return StatusPage::fromArray($payload['data'] ?? []);
    }

    /**
     * @param array<string, mixed> $filters
     * @return \Generator<int, StatusPage>
     */
    public function each(array $filters = []): \Generator
    {
        $page = 1;

        while (true) {
            $chunk = $this->all($filters + ['page' => $page]);

            foreach ($chunk as $statusPage) {
                yield $statusPage;
            }

            if (!$chunk->hasMorePages() || $chunk->isEmpty()) {
                return;
            }

            $page++;
        }
    }
}
