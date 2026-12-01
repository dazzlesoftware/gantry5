<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Content\Provider;

/**
 * A page of normalized content items plus the total number of matches.
 */
final class ContentResult implements \IteratorAggregate, \Countable
{
    /**
     * @param list<ContentItem> $items
     */
    public function __construct(
        public readonly array $items = [],
        public readonly int $total = 0,
        public readonly int $offset = 0,
        public readonly int $limit = 0
    ) {
    }

    public static function empty(): self
    {
        return new self();
    }

    public function hasMore(): bool
    {
        return $this->offset + count($this->items) < $this->total;
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, offset: int, limit: int}
     */
    public function toArray(): array
    {
        return [
            'items' => array_map(static fn (ContentItem $item): array => $item->toArray(), $this->items),
            'total' => $this->total,
            'offset' => $this->offset,
            'limit' => $this->limit,
        ];
    }

    /**
     * @param array{items?: list<array<string, mixed>>, total?: int, offset?: int, limit?: int} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_map(static fn (array $item): ContentItem => ContentItem::fromArray($item), $data['items'] ?? []),
            (int) ($data['total'] ?? 0),
            (int) ($data['offset'] ?? 0),
            (int) ($data['limit'] ?? 0)
        );
    }
}
