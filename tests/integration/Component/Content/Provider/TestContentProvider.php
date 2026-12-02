<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content\Provider;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;

/**
 * A content source built on the shared provider base class, as the platform
 * providers are: the ordering is resolved with ordering() and the dates are
 * normalized with date().
 */
final class TestContentProvider extends AbstractContentProvider
{
    /** @var list<ContentQuery> */
    public array $queries = [];

    public ?\Throwable $fail = null;

    /**
     * @param list<string> $capabilities
     * @param array<int, array<string, mixed>> $rows raw CMS rows: id, title, date
     */
    public function __construct(private string $name, array $capabilities = [], public array $rows = [], public array $context = [])
    {
        $this->capabilities = $capabilities;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return ucfirst($this->name);
    }

    public function query(ContentQuery $query): ContentResult
    {
        if ($this->fail) {
            throw $this->fail;
        }
        $this->queries[] = $query;

        $items = [];
        foreach ($this->rows as $row) {
            $items[] = ContentItem::fromArray([
                'id' => $row['id'],
                'provider' => $this->name,
                'title' => $row['title'] ?? "Item {$row['id']}",
                'published' => $this->date($row['date'] ?? null),
                'meta' => ['ordering' => $this->ordering($query)],
            ] + ($row['data'] ?? []));
        }

        return new ContentResult(array_slice($items, $query->offset, $query->limit), count($items), $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        return [];
    }

    public function getCacheContext(): array
    {
        return $this->context;
    }
}
