<?php
declare(strict_types=1);

namespace SysBeacon\Sdk;

/**
 * One page of a list endpoint: the items plus the pagination the API returned.
 *
 * @implements \IteratorAggregate<int, object>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /** @var array<int, object> */
    private array $items;
    /** @var array<string, mixed> */
    private array $meta;
    /** @var array<string, mixed> */
    private array $links;

    /**
     * @param array<int, object> $items
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $links
     */
    public function __construct(array $items, array $meta = [], array $links = [])
    {
        $this->items = array_values($items);
        $this->meta = $meta;
        $this->links = $links;
    }

    /**
     * @return array<int, object>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return $this->meta;
    }

    /**
     * @return array<string, mixed>
     */
    public function links(): array
    {
        return $this->links;
    }

    public function currentPage(): int
    {
        return (int) ($this->meta['page'] ?? 1);
    }

    public function lastPage(): int
    {
        return (int) ($this->meta['total_pages'] ?? 1);
    }

    public function total(): int
    {
        return (int) ($this->meta['total_results'] ?? count($this->items));
    }

    public function perPage(): int
    {
        return (int) ($this->meta['results_per_page'] ?? count($this->items));
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage() < $this->lastPage();
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function first(): ?object
    {
        return $this->items[0] ?? null;
    }

    /**
     * @return \Traversable<int, object>
     */
    public function getIterator(): \Traversable
    {
        yield from $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }
}
