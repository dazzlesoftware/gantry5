<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content\Provider;

use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;
use PHPUnit\Framework\TestCase;

/**
 * The shared parts of a CMS content source: the provider base class, the query
 * built from the particle settings and the result.
 */
final class ContentProviderTest extends TestCase
{
    public function testProviderDefaults(): void
    {
        $provider = new TestContentProvider('posts', [ContentCapability::ITEMS]);

        self::assertSame('', $provider->getGroup());
        self::assertTrue($provider->isAvailable());
        self::assertSame(['items'], $provider->getCapabilities());
        self::assertTrue($provider->supports(ContentCapability::ITEMS));
        self::assertFalse($provider->supports(ContentCapability::TAGS));
        self::assertSame(['published', 'modified', 'title', 'random'], array_keys($provider->getOrderings()));
        self::assertSame([], $provider->getTaxonomies());
        self::assertSame([], $provider->searchTerms('category', 'news'));
        self::assertSame('genesis_content', $provider->getCacheGroup());
    }

    public function testTaxonomiesFollowTheCapabilities(): void
    {
        $provider = new TestContentProvider('posts', [ContentCapability::CATEGORIES, ContentCapability::TAGS, ContentCapability::AUTHORS]);
        self::assertSame(['category' => 'Categories', 'tag' => 'Tags', 'author' => 'Authors'], $provider->getTaxonomies());

        $provider = new TestContentProvider('posts', [ContentCapability::TAGS]);
        self::assertSame(['tag' => 'Tags'], $provider->getTaxonomies());
    }

    public function testBaseCacheContextIsEmpty(): void
    {
        $provider = new class extends \Genesis\Component\Content\Provider\AbstractContentProvider {
            public function getName(): string
            {
                return 'plain';
            }

            public function getLabel(): string
            {
                return 'Plain';
            }

            public function query(ContentQuery $query): ContentResult
            {
                return ContentResult::empty();
            }

            public function search(string $term, int $limit = 20, array $ids = []): array
            {
                return [];
            }
        };

        self::assertSame([], $provider->getCacheContext());
        self::assertSame([], $provider->getCapabilities());
    }

    public function testOrderingFallsBackToTheFirstOrdering(): void
    {
        $provider = new TestContentProvider('posts', [], [['id' => 1]]);

        $item = $provider->query(ContentQuery::fromArray(['orderby' => 'title']))->items[0];
        self::assertSame('title', $item->meta['ordering']);

        $item = $provider->query(ContentQuery::fromArray(['orderby' => 'popularity']))->items[0];
        self::assertSame('published', $item->meta['ordering']);
    }

    public function testDatesAreNormalizedToAtom(): void
    {
        $provider = new TestContentProvider('posts', [], [
            ['id' => 1, 'date' => '2024-03-05 10:30:00'],
            ['id' => 2, 'date' => '0000-00-00 00:00:00'],
            ['id' => 3, 'date' => null],
            ['id' => 4, 'date' => 'not a date'],
        ]);

        $dates = array_map(static fn (ContentItem $item): string => $item->published, $provider->query(new ContentQuery())->items);

        self::assertSame(['2024-03-05T10:30:00+00:00', '', '', ''], $dates);
    }

    public function testCapabilities(): void
    {
        self::assertSame(
            ['items', 'categories', 'subcategories', 'tags', 'authors', 'featured', 'taxonomies', 'fields', 'excerpt', 'fulltext', 'images', 'secondary_image', 'hits', 'pagination'],
            ContentCapability::all()
        );
    }

    public function testQueryDefaults(): void
    {
        $query = ContentQuery::fromArray([]);

        self::assertSame([
            'source' => '',
            'ids' => [],
            'exclude' => [],
            'categories' => [],
            'excludeCategories' => [],
            'subcategories' => false,
            'tags' => [],
            'authors' => [],
            'terms' => [],
            'featured' => 'include',
            'orderBy' => 'published',
            'direction' => 'DESC',
            'limit' => 10,
            'offset' => 0,
            'withContent' => false,
            'withFields' => false,
        ], $query->toArray());
    }

    public function testQueryFromParticleSettings(): void
    {
        $query = ContentQuery::fromArray([
            'source' => ' joomla.articles ',
            'items' => '3, 4,,4, abc',
            'exclude' => 9,
            'categories' => [['id' => 2], ['value' => 'news'], ['other' => 1], [1, 2], str_repeat('x', 191), 5],
            'exclude_categories' => ['7'],
            'subcategories' => 'yes',
            'tags' => 'red,blue',
            'authors' => [1],
            'terms' => ['genre!' => 'rock', 'empty' => '', '***' => 'x'],
            'featured' => 'only',
            'orderby' => 'Title!',
            'ordering' => 'asc',
            'limit' => 500,
            'offset' => -3,
            'text' => 'content',
            'fields' => [['key' => 'subtitle']],
        ]);

        self::assertSame('joomla.articles', $query->source);
        self::assertSame([3, 4, 'abc'], $query->ids);
        self::assertSame([9], $query->exclude);
        self::assertSame([2, 'news', 5], $query->categories);
        self::assertSame([7], $query->excludeCategories);
        self::assertTrue($query->subcategories);
        self::assertSame(['red', 'blue'], $query->tags);
        self::assertSame([1], $query->authors);
        self::assertSame(['genre' => ['rock']], $query->terms);
        self::assertSame('only', $query->featured);
        self::assertSame('title', $query->orderBy);
        self::assertSame('ASC', $query->direction);
        self::assertSame(ContentQuery::MAX_LIMIT, $query->limit);
        self::assertSame(0, $query->offset);
        self::assertTrue($query->withContent);
        self::assertTrue($query->withFields);
    }

    public function testRandomOrderingAndExplicitFlags(): void
    {
        $query = ContentQuery::fromArray([
            'ids' => [1],
            'source' => ['not scalar'],
            'featured' => 'sometimes',
            'direction' => 'random',
            'limit' => 0,
            'text' => 'content',
            'with_content' => 'no',
            'with_fields' => 'on',
        ]);

        self::assertSame([1], $query->ids);
        self::assertSame('', $query->source);
        self::assertSame('include', $query->featured);
        self::assertSame('random', $query->orderBy);
        self::assertSame('DESC', $query->direction);
        self::assertSame(1, $query->limit);
        self::assertFalse($query->withContent);
        self::assertTrue($query->withFields);
    }

    public function testIdAndNameLists(): void
    {
        self::assertSame([3, 5], ContentQuery::integers([3, '5', '3', 'x', 0, -1, 2.5, '07a']));
        self::assertSame(['news', 'blog'], ContentQuery::names(['news', '12', 4, 'blog', 'news']));
    }

    public function testResult(): void
    {
        $items = [ContentItem::fromArray(['id' => 1, 'title' => 'One', 'categories' => [['id' => 5]]]), ContentItem::fromArray(['id' => 2, 'unknown' => 'ignored'])];
        $result = new ContentResult($items, 5, 2, 2);

        self::assertCount(2, $result);
        self::assertSame($items, iterator_to_array($result));
        self::assertTrue($result->hasMore());
        self::assertFalse((new ContentResult($items, 4, 2, 2))->hasMore());

        $array = $result->toArray();
        self::assertSame(['total' => 5, 'offset' => 2, 'limit' => 2], array_diff_key($array, ['items' => true]));
        self::assertSame('One', $array['items'][0]['title']);
        self::assertSame(['id' => 5], $array['items'][0]['category']);
        self::assertNull($array['items'][1]['category']);

        // Cached results are stored as arrays.
        $restored = ContentResult::fromArray($array);
        self::assertEquals($result, $restored);
        self::assertSame(json_encode($items[0]), json_encode($restored->items[0]));

        $empty = ContentResult::fromArray([]);
        self::assertEquals(ContentResult::empty(), $empty);
        self::assertCount(0, $empty);
        self::assertFalse($empty->hasMore());
    }

    public function testRegistry(): void
    {
        $posts = new TestContentProvider('posts', [ContentCapability::ITEMS, ContentCapability::TAGS]);
        $pages = new TestContentProvider('pages', [ContentCapability::ITEMS]);
        $registry = (new ContentProviderRegistry())->register($posts)->register($pages);

        self::assertTrue($registry->has('posts'));
        self::assertSame($posts, $registry->get('posts'));
        self::assertNull($registry->get('missing'));
        self::assertSame(['posts' => $posts, 'pages' => $pages], $registry->all());
        self::assertSame(['posts' => $posts], $registry->all([ContentCapability::ITEMS, ContentCapability::TAGS]));

        self::assertSame($registry, $registry->unregister('posts'));
        self::assertFalse($registry->has('posts'));
        self::assertNull($registry->get('posts'));
    }

    public function testUnavailableProvidersAreHidden(): void
    {
        $offline = new class extends \Genesis\Component\Content\Provider\AbstractContentProvider {
            public int $checks = 0;

            public function getName(): string
            {
                return 'offline';
            }

            public function getLabel(): string
            {
                return 'Offline';
            }

            public function isAvailable(): bool
            {
                $this->checks++;
                throw new \RuntimeException('Component is not installed');
            }

            public function query(ContentQuery $query): ContentResult
            {
                return ContentResult::empty();
            }

            public function search(string $term, int $limit = 20, array $ids = []): array
            {
                return [];
            }
        };
        $registry = (new ContentProviderRegistry())->register($offline);

        // Registered, but never used; the availability is checked once.
        self::assertTrue($registry->has('offline'));
        self::assertNull($registry->get('offline'));
        self::assertSame([], $registry->all());
        self::assertSame(1, $offline->checks);

        // Registering again checks again.
        $registry->register($offline);
        self::assertNull($registry->get('offline'));
        self::assertSame(2, $offline->checks);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'reserved for manual content' => ['manual'];
        yield 'upper case' => ['Posts'];
        yield 'empty' => [''];
        yield 'starts with a dot' => ['.posts'];
        yield 'too long' => [str_repeat('a', 65)];
    }

    /**
     * @dataProvider invalidNames
     */
    public function testInvalidProviderNames(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Invalid content provider name "%s".', $name));

        (new ContentProviderRegistry())->register(new TestContentProvider($name));
    }

    public function testItemFields(): void
    {
        $item = ContentItem::fromArray(['fields' => ['subtitle' => ['label' => 'Subtitle', 'value' => 'Hello']]]);

        self::assertSame('Hello', $item->field('subtitle'));
        self::assertSame('none', $item->field('missing', 'none'));
        self::assertNull($item->category());
    }
}
