<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;

/**
 * A CMS content source for the output tests ("test.posts"): returns fixed
 * content items and records the query the particle built.
 */
final class FakeContentProvider extends AbstractContentProvider
{
    public const NAME = 'test.posts';

    /** @var list<ContentQuery> Queries received, in order. */
    public array $queries = [];

    /**
     * @param list<ContentItem> $items
     * @param string $name Provider name, e.g. "joomla.articles" to stand in for the Joomla provider.
     */
    public function __construct(public array $items = [], private string $name = self::NAME)
    {
        $this->capabilities = [
            ContentCapability::ITEMS, ContentCapability::CATEGORIES, ContentCapability::EXCERPT,
            ContentCapability::FULLTEXT, ContentCapability::IMAGES, ContentCapability::FIELDS,
        ];
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return 'Test Posts';
    }

    public function query(ContentQuery $query): ContentResult
    {
        $this->queries[] = $query;
        $items = $this->items;
        if ($query->orderBy === 'title') {
            usort($items, static fn (ContentItem $a, ContentItem $b): int => strcmp($a->title, $b->title) * ($query->direction === 'ASC' ? 1 : -1));
        }

        return new ContentResult(array_slice($items, $query->offset, $query->limit), count($items), $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        return [];
    }

    /**
     * A content item as a provider returns it: the title is HTML-safe, excerpt and content are HTML.
     *
     * @param array<string, mixed> $data
     */
    public static function item(int $id, array $data = []): ContentItem
    {
        return ContentItem::fromArray($data + [
            'id' => $id,
            'type' => 'post',
            'provider' => self::NAME,
            'title' => "CMS Title {$id}",
            'alias' => "cms-{$id}",
            'excerpt' => "<p>CMS excerpt {$id}</p>",
            'content' => "<p>CMS full text {$id}</p>",
            'image' => ['src' => "/images/cms-{$id}.jpg", 'alt' => "CMS alt {$id}"],
            'categories' => [['id' => 10 + $id, 'title' => "Category {$id}", 'alias' => "category-{$id}", 'url' => "/category/{$id}"]],
            'published' => '2024-03-0' . min(9, $id) . 'T10:30:00+00:00',
            'url' => "/posts/cms-{$id}",
        ]);
    }
}
