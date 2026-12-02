<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCacheInterface;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;
use Genesis\Component\Content\Provider\NullContentCache;
use Genesis\Component\Event\Event;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The shared content provider classes (docs/architecture/content-providers.md): the registry,
 * queries built from particle settings, results and items, the provider base class, and the
 * content manager (sources, querying with a cache, mapping items to particle data, migrating
 * old particle settings, and errors of providers and caches that must not break the page).
 */
final class ContentProviderTest extends IntegrationTestCase
{
    private string $errorLog;
    private string|false $previousErrorLog;

    protected function setUp(): void
    {
        parent::setUp();

        // Provider errors are logged (error_log()): keep them out of the test output.
        $this->errorLog = $this->site . '/error.log';
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousErrorLog);

        parent::tearDown();
    }

    /**
     * The registry: valid names only, availability checked once (a throwing check is
     * "not available"), capability filters, unregistering.
     */
    public function testRegistry(): void
    {
        $registry = new ContentProviderRegistry();
        $posts = new ContentProviderTestProvider('cms.posts', [ContentCapability::ITEMS, ContentCapability::CATEGORIES]);
        $pages = new ContentProviderTestProvider('cms.pages', [ContentCapability::ITEMS]);
        $off = new ContentProviderTestProvider('cms.off', [ContentCapability::ITEMS], false);
        $broken = new ContentProviderTestProvider('cms.broken', [ContentCapability::ITEMS], new \LogicException('No database'));

        self::assertSame($registry, $registry->register($posts)->register($pages)->register($off)->register($broken));
        self::assertTrue($registry->has('cms.off'));
        self::assertFalse($registry->has('cms.none'));

        self::assertSame($posts, $registry->get('cms.posts'));
        self::assertNull($registry->get('cms.off'), 'Not available.');
        self::assertNull($registry->get('cms.broken'), 'An availability check that throws: not available.');
        self::assertNull($registry->get('cms.none'));

        self::assertSame(['cms.posts', 'cms.pages'], array_keys($registry->all()));
        self::assertSame(['cms.posts'], array_keys($registry->all([ContentCapability::ITEMS, ContentCapability::CATEGORIES])));
        self::assertSame([], $registry->all([ContentCapability::TAGS]));

        $registry->get('cms.posts');
        self::assertSame(1, $posts->availabilityChecks, 'Availability is checked once.');
        $registry->register($posts);
        $registry->get('cms.posts');
        self::assertSame(2, $posts->availabilityChecks, 'Registering again checks it again.');

        self::assertSame($registry, $registry->unregister('cms.posts'));
        self::assertFalse($registry->has('cms.posts'));
        self::assertSame(['cms.pages'], array_keys($registry->all()));

        foreach (['', 'Upper', '-dash', 'with space', ContentManager::MANUAL, str_repeat('a', 65)] as $name) {
            try {
                $registry->register(new ContentProviderTestProvider($name));
                self::fail("The name \"{$name}\" must be refused.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame(sprintf('Invalid content provider name "%s".', $name), $e->getMessage());
            }
        }
    }

    /**
     * Queries from particle settings: lists from strings, arrays and picked items, taxonomy
     * terms, featured, ordering, limits and the lazy loading flags.
     */
    public function testQueryFromParticleSettings(): void
    {
        $query = ContentQuery::fromArray([
            'source' => ' cms.posts ',
            'items' => [['id' => 5], ['value' => '7'], ['id' => 5], ['other' => 1], new \stdClass(), ' ', str_repeat('x', 191), 'slug'],
            'exclude' => '1, 2 ,,3',
            'categories' => 9,
            'exclude_categories' => ['4'],
            'subcategories' => 'yes',
            'tags' => 'news,events',
            'authors' => ['ada'],
            'terms' => ['genre!' => 'rock, jazz', 'empty' => '', '***' => '1'],
            'featured' => 'only',
            'orderby' => 'Title-1',
            'ordering' => 'asc',
            'limit' => '500',
            'offset' => '-3',
            'text' => 'content',
            'fields' => [['k' => 'v']],
        ]);

        self::assertSame('cms.posts', $query->source);
        self::assertSame([5, 7, 'slug'], $query->ids, 'Picked items: ids or values; duplicates, empty and too long values are dropped.');
        self::assertSame([1, 2, 3], $query->exclude);
        self::assertSame([9], $query->categories);
        self::assertSame([4], $query->excludeCategories);
        self::assertTrue($query->subcategories);
        self::assertSame(['news', 'events'], $query->tags);
        self::assertSame(['ada'], $query->authors);
        self::assertSame(['genre' => ['rock', 'jazz']], $query->terms, 'Taxonomy names are cleaned; empty ones are dropped.');
        self::assertSame(ContentQuery::FEATURED_ONLY, $query->featured);
        self::assertSame('title', $query->orderBy);
        self::assertSame('ASC', $query->direction);
        self::assertSame(ContentQuery::MAX_LIMIT, $query->limit);
        self::assertSame(0, $query->offset);
        self::assertTrue($query->withContent);
        self::assertTrue($query->withFields);

        $defaults = ContentQuery::fromArray(['ids' => '3', 'featured' => ['x'], 'ordering' => 'random', 'limit' => 0, 'with_content' => 'no', 'with_fields' => 'on']);
        self::assertSame('', $defaults->source);
        self::assertSame([3], $defaults->ids, '"ids" when there are no "items".');
        self::assertSame(ContentQuery::FEATURED_INCLUDE, $defaults->featured);
        self::assertSame('random', $defaults->orderBy, 'Random ordering.');
        self::assertSame('DESC', $defaults->direction);
        self::assertSame(1, $defaults->limit);
        self::assertFalse($defaults->withContent);
        self::assertTrue($defaults->withFields);

        $plain = ContentQuery::fromArray(['direction' => 'sideways', 'featured' => 'exclude']);
        self::assertSame('published', $plain->orderBy);
        self::assertSame('DESC', $plain->direction);
        self::assertSame(ContentQuery::FEATURED_EXCLUDE, $plain->featured);
        self::assertFalse($plain->withContent);
        self::assertFalse($plain->withFields);
        self::assertSame(10, $plain->limit);

        self::assertSame(['source', 'ids', 'exclude', 'categories', 'excludeCategories', 'subcategories', 'tags', 'authors', 'terms', 'featured', 'orderBy', 'direction', 'limit', 'offset', 'withContent', 'withFields'], array_keys($plain->toArray()));

        self::assertSame([3, 12], ContentQuery::integers([3, '12', '0', -1, 'abc', '3', 1.5, '4.5']));
        self::assertSame(['news', 'a1'], ContentQuery::names(['news', '12', 5, 'news', 'a1']));
    }

    /**
     * Results and items: counting, paging, iteration, the array form kept in the cache.
     */
    public function testResultsAndItems(): void
    {
        $empty = ContentResult::empty();
        self::assertCount(0, $empty);
        self::assertFalse($empty->hasMore());
        self::assertSame([], iterator_to_array($empty));

        $item = ContentItem::fromArray(['id' => 7, 'title' => 'Seven', 'categories' => [['id' => 1, 'title' => 'News', 'alias' => 'news', 'url' => '/news']], 'fields' => ['color' => ['label' => 'Color', 'value' => 'red']], 'unknown' => 'ignored']);
        self::assertSame(['id' => 1, 'title' => 'News', 'alias' => 'news', 'url' => '/news'], $item->category());
        self::assertSame('red', $item->field('color'));
        self::assertSame('none', $item->field('size', 'none'));
        self::assertNull((new ContentItem())->category());
        self::assertArrayNotHasKey('unknown', $item->toArray());
        self::assertSame($item->toArray(), $item->jsonSerialize());
        self::assertSame('Seven', json_decode((string) json_encode($item), true)['title']);

        $result = new ContentResult([$item], 3, 1, 1);
        self::assertCount(1, $result);
        self::assertTrue($result->hasMore());
        self::assertSame([$item], iterator_to_array($result));
        self::assertFalse((new ContentResult([$item], 2, 1, 1))->hasMore());

        $copy = ContentResult::fromArray($result->toArray());
        self::assertSame(3, $copy->total);
        self::assertSame(1, $copy->offset);
        self::assertSame(1, $copy->limit);
        self::assertSame('Seven', $copy->items[0]->title);

        $none = ContentResult::fromArray([]);
        self::assertSame([0, 0, 0, []], [$none->total, $none->offset, $none->limit, $none->items]);
    }

    /**
     * The provider base class: group, capabilities, taxonomies of the capabilities,
     * orderings, cache context, ordering and date helpers.
     */
    public function testAbstractProvider(): void
    {
        $plain = new ContentProviderTestProvider('cms.plain');
        self::assertSame('', $plain->getGroup());
        self::assertTrue($plain->isAvailable());
        self::assertSame([], $plain->getCapabilities());
        self::assertFalse($plain->supports(ContentCapability::ITEMS));
        self::assertSame([], $plain->getTaxonomies());
        self::assertSame(['published', 'modified', 'title', 'random'], array_keys($plain->getOrderings()));
        self::assertSame([], $plain->searchTerms('category', 'news'));
        self::assertSame([], $plain->getCacheContext());
        self::assertSame('genesis_content', $plain->getCacheGroup());

        $all = new ContentProviderTestProvider('cms.all', ContentCapability::all());
        self::assertSame(['category' => 'Categories', 'tag' => 'Tags', 'author' => 'Authors'], $all->getTaxonomies());
        self::assertCount(14, ContentCapability::all());
        self::assertContains(ContentCapability::PAGINATION, ContentCapability::all());

        self::assertSame('title', $plain->orderingOf(ContentQuery::fromArray(['orderby' => 'title'])));
        self::assertSame('published', $plain->orderingOf(ContentQuery::fromArray(['orderby' => 'votes'])), 'Unknown: the first ordering.');

        self::assertSame('', $plain->dateOf(null));
        self::assertSame('', $plain->dateOf(''));
        self::assertSame('', $plain->dateOf('0000-00-00 00:00:00'));
        self::assertSame('', $plain->dateOf('not a date'));
        self::assertSame('2024-03-01T10:30:00+00:00', $plain->dateOf('2024-03-01 10:30:00'));
    }

    /**
     * Sources and their description, the default source, dynamic settings; the registrar runs
     * once and the "content.providers" event lets themes and extensions add providers.
     */
    public function testSourcesAndDescription(): void
    {
        $registrations = 0;
        $manager = new ContentManager(static function (ContentProviderRegistry $registry) use (&$registrations): void {
            $registrations++;
            $registry->register(new ContentProviderTestProvider('cms.posts', [ContentCapability::ITEMS, ContentCapability::TAGS], true, 'CMS'));
        }, null, $this->genesis);
        $this->genesis['events']->addListener('content.providers', static function (Event $event): void {
            $event['registry']->register(new ContentProviderTestProvider('theme.slides', [ContentCapability::IMAGES]));
        });

        self::assertSame(['manual' => 'Manual Content', 'cms.posts' => 'CMS: cms.posts', 'theme.slides' => 'theme.slides'], $manager->sources());
        self::assertSame(['cms.posts' => 'CMS: cms.posts'], $manager->sources([ContentCapability::TAGS], false));
        self::assertSame(1, $registrations, 'The registry is built once.');

        $description = $manager->describe();
        self::assertSame(['manual', 'cms.posts', 'theme.slides'], array_keys($description));
        self::assertSame(['capabilities' => [], 'orderings' => [], 'taxonomies' => []], $description['manual']);
        self::assertSame([ContentCapability::ITEMS, ContentCapability::TAGS], $description['cms.posts']['capabilities']);
        self::assertSame(['tag' => 'Tags'], $description['cms.posts']['taxonomies']);

        self::assertSame('cms.posts', $manager->defaultSource());
        self::assertTrue($manager->isDynamic(['source' => 'cms.posts']));
        self::assertTrue($manager->isDynamic(new \ArrayObject(['source' => 'cms.posts'])), 'Traversable settings.');
        self::assertFalse($manager->isDynamic(['source' => 'manual']));
        self::assertFalse($manager->isDynamic(['source' => 'cms.missing']));
        self::assertFalse($manager->isDynamic('cms.posts'), 'Settings that are not a list.');
        self::assertNull($manager->provider(''));

        $none = new ContentManager(static function (): void {
        });
        self::assertSame('manual', $none->defaultSource(), 'No providers: manual content.');
        self::assertSame(['manual' => 'Manual Content'], $none->sources());
    }

    /**
     * A registrar that throws leaves an empty registry (logged, the page still renders).
     */
    public function testFailingRegistrarIsReported(): void
    {
        $manager = new ContentManager(static function (): void {
            throw new \RuntimeException('Registrar failed');
        });

        self::assertSame(['manual' => 'Manual Content'], $manager->sources());
        self::assertSame([], $manager->registry()->all());
        self::assertStringContainsString('Genesis content provider: Registrar failed', (string) file_get_contents($this->errorLog));
    }

    /**
     * query(): results are cached per query (random order is not), a start offset moves the
     * query, provider and cache errors give an empty result.
     */
    public function testQueryUsesTheCache(): void
    {
        $provider = new ContentProviderTestProvider('cms.posts', [ContentCapability::ITEMS]);
        $provider->items = [self::item(1), self::item(2), self::item(3)];
        $cache = new ContentProviderTestCache();
        $manager = new ContentManager(static fn (ContentProviderRegistry $r) => $r->register($provider), static fn () => $cache);

        $first = $manager->query(['source' => 'cms.posts', 'limit' => 2]);
        self::assertSame(3, $first->total);
        self::assertSame(['One', 'Two'], array_map(static fn (ContentItem $i): string => $i->title, $first->items));
        self::assertCount(1, $cache->data['genesis_content'], 'Stored in the cache group of the provider.');
        self::assertSame(ContentManager::CACHE_LIFETIME, $cache->lifetime);

        $again = $manager->query(ContentQuery::fromArray(['source' => 'cms.posts', 'limit' => 2]));
        self::assertCount(1, $provider->queries, 'The second query comes from the cache.');
        self::assertSame('Two', $again->items[1]->title);

        $query = ContentQuery::fromArray(['source' => 'cms.posts', 'limit' => 2]);
        $next = $manager->query($query, 2);
        self::assertSame(['Three'], array_map(static fn (ContentItem $i): string => $i->title, $next->items));
        self::assertSame(0, $query->offset, 'The given query is not changed.');

        $manager->query(['source' => 'cms.posts', 'ordering' => 'random']);
        $manager->query(['source' => 'cms.posts', 'ordering' => 'random']);
        self::assertCount(4, $provider->queries, 'Random results are not cached.');

        self::assertSame(0, $manager->query(['source' => 'manual'])->total);
        self::assertSame(0, $manager->query(['source' => 'cms.none'])->total);

        $provider->fail = new \RuntimeException('Query failed');
        self::assertCount(0, $manager->query(['source' => 'cms.posts', 'limit' => 5]));
        self::assertStringContainsString('Genesis content provider: Query failed', (string) file_get_contents($this->errorLog));

        // A cache that cannot be created: the null cache (results kept for the request).
        $provider->fail = null;
        $uncached = new ContentManager(static fn (ContentProviderRegistry $r) => $r->register($provider), static function (): ContentCacheInterface {
            throw new \RuntimeException('No cache');
        });
        self::assertSame(3, $uncached->query(['source' => 'cms.posts'])->total);
        self::assertSame(3, $uncached->query(['source' => 'cms.posts'])->total);
        self::assertCount(6, $provider->queries, 'The platform null cache keeps results for the request only.');
        self::assertStringContainsString('Genesis content provider: No cache', (string) file_get_contents($this->errorLog));

        // The platform content (test platform: no providers, a null cache).
        self::assertInstanceOf(ContentManager::class, $this->genesis['content']);
        self::assertSame(['manual' => 'Manual Content'], $this->genesis['content']->sources());
        self::assertSame(0, $this->genesis['content']->query(['source' => 'manual'])->total);
        self::assertInstanceOf(NullContentCache::class, $this->genesis['platform']->getContentCache());
        self::assertNull((new NullContentCache())->get('g', 'k'));
    }

    /**
     * items() and total(): provider items mapped for the particle, or the manual items.
     */
    public function testItemsAndTotal(): void
    {
        $provider = new ContentProviderTestProvider('cms.posts', [ContentCapability::ITEMS]);
        $provider->items = [self::item(1), self::item(2)];
        $manager = new ContentManager(static fn (ContentProviderRegistry $r) => $r->register($provider));

        $items = $manager->items(['source' => 'cms.posts'], [], ['title' => 'title', 'link' => 'url', 'enabled' => true]);
        self::assertSame(['title', 'link', 'enabled', 'content_item'], array_keys($items[0]));
        self::assertSame(['One', '/one', true], [$items[0]['title'], $items[0]['link'], $items[0]['enabled']]);
        self::assertSame(['Two'], array_column(array_slice($manager->items(['source' => 'cms.posts'], [], ['title' => 'title'], 1), 0), 'title'));
        self::assertSame(2, $manager->total(['source' => 'cms.posts']));

        $manual = [['title' => 'A'], new \ArrayObject(['title' => 'B']), new ContentProviderTestConfig(['title' => 'C']), [], 'skip'];
        self::assertSame([['title' => 'A'], ['title' => 'B'], ['title' => 'C']], $manager->items(['source' => 'manual'], $manual));
        self::assertSame(3, $manager->total(new ContentProviderTestConfig(['source' => 'manual']), $manual));
        self::assertSame([], $manager->items([], 'not a list'));
        self::assertSame(0, $manager->total([], null));
    }

    /**
     * map(): text (excerpt, full text, none, shortened), plain text, title text, image,
     * read more label, literal values, value paths and custom fields.
     */
    public function testMapItems(): void
    {
        $manager = new ContentManager(static function (): void {
        });
        $item = self::item(1, [
            'title' => 'Fish &amp; <b>Chips</b>',
            'excerpt' => '<p>Short   intro</p>',
            'content' => '<p>The full text of the article, with enough words to shorten it.</p>',
            'image' => ['src' => '/a.jpg', 'alt' => 'A'],
            'secondaryImage' => ['src' => '/b.jpg', 'alt' => 'B'],
            'fields' => ['color' => ['label' => 'Color', 'value' => 'red'], 'empty' => ['label' => 'Empty', 'value' => ''], 'size' => ['label' => 'Size', 'value' => 'XL']],
        ]);

        $data = $manager->map($item)['content_item'];
        self::assertSame('<p>Short   intro</p>', $data['text'], 'Default: the excerpt.');
        self::assertSame('Short intro', $data['plaintext']);
        self::assertSame('Fish & Chips', $data['title_text']);
        self::assertSame('/a.jpg', $data['image']['src']);
        self::assertSame('Read More', $data['readmore']);
        self::assertSame($item->published, $data['date']);

        $data = $manager->map($item, ['text' => 'content', 'image' => 'secondary', 'readmore' => ' More '])['content_item'];
        self::assertStringContainsString('The full text', $data['text']);
        self::assertSame('/b.jpg', $data['image']['src']);
        self::assertSame('More', $data['readmore']);

        $data = $manager->map($item, ['text' => 'none', 'image' => 'none'])['content_item'];
        self::assertSame('', $data['text']);
        self::assertNull($data['image']);

        self::assertSame('The full text of the article, with…', $manager->map($item, ['text' => 'content', 'length' => 40])['content_item']['text'], 'Cut at a word.');
        self::assertSame('The full text of the article, with enough words to shorten it.', $manager->map($item, ['text' => 'content', 'length' => 200])['content_item']['text']);
        self::assertSame('Thefulltextofthearti…', $manager->map(self::item(2, ['excerpt' => '', 'content' => 'Thefulltextofthearticle']), ['text' => 'excerpt', 'length' => 20])['content_item']['text'], 'No space: cut at the length; no excerpt: the full text.');
        self::assertSame('&lt;b&gt;…', $manager->map(self::item(3, ['excerpt' => '&lt;b&gt; tag']), ['length' => 3])['content_item']['text'], 'Shortened text is escaped.');

        $noImage = self::item(4, ['image' => null, 'secondaryImage' => ['src' => '/c.jpg', 'alt' => 'C']]);
        self::assertSame('/c.jpg', $manager->map($noImage)['content_item']['image']['src'], 'No primary image: the secondary one.');
        self::assertNull($manager->map($noImage, ['image' => ''])['content_item']['image'], 'An empty setting: no image.');

        $mapped = $manager->map($item, [
            'fields' => [['badge' => 'color'], 'label' => 'size', 'skip' => 'empty', 5 => 'ignored', 'nothing' => ''],
        ], ['title' => 'title_text', 'cat' => 'category.title', 'missing' => 'image.nope.deeper', 'badge' => 'title']);
        self::assertSame('Fish & Chips', $mapped['title']);
        self::assertSame('Category 1', $mapped['cat']);
        self::assertNull($mapped['missing']);
        self::assertSame('red', $mapped['badge'], 'Custom fields replace mapped values.');
        self::assertSame('XL', $mapped['label']);
        self::assertArrayNotHasKey('skip', $mapped, 'Empty field values are not mapped.');

        self::assertSame('x', $manager->value(['a' => ['b' => 'x']], 'a.b'));
        self::assertNull($manager->value(['a' => 'x'], 'a.b'));
    }

    /**
     * migrate(): particles saved before content sources load the default provider (with their
     * old settings) until they are saved with a source or given manual items.
     */
    public function testMigrateOldParticleSettings(): void
    {
        $provider = new ContentProviderTestProvider('cms.posts', [ContentCapability::ITEMS]);
        $manager = new ContentManager(static fn (ContentProviderRegistry $r) => $r->register($provider));
        $legacy = ['categories' => 'category', 'orderby' => 'sort', 'limit' => 'count'];

        self::assertSame(
            ['source' => 'cms.posts', 'categories' => '3,4', 'orderby' => 'published', 'limit' => 5],
            $manager->migrate(['category' => '3,4', 'sort' => 'date', 'count' => 5, 'empty' => ''], $legacy + ['empty' => 'empty'])
        );
        self::assertSame(['source' => 'cms.posts', 'orderby' => 'title'], $manager->migrate(new ContentProviderTestConfig(['sort' => 'title', 'content' => ['source' => 'manual']]), ['orderby' => 'sort']), 'Manual without items.');
        self::assertSame(['source' => 'manual'], $manager->migrate(['content' => ['source' => 'manual'], 'items' => [['title' => 'A']]], $legacy), 'Manual items are kept.');
        self::assertSame(['source' => 'cms.other'], $manager->migrate(['content' => ['source' => 'cms.other']], $legacy), 'Saved with a source.');
        self::assertSame([], $manager->migrate(['source' => 'manual', 'content' => 'invalid'], $legacy), 'Old particles set to manual.');
        self::assertSame([], $manager->migrate(['mode' => 'manual'], $legacy, 'items', 'mode'), 'Another legacy source key.');
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function item(int $id, array $data = []): ContentItem
    {
        $titles = [1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four'];

        return ContentItem::fromArray($data + [
            'id' => $id,
            'provider' => 'cms.posts',
            'title' => $titles[$id],
            'excerpt' => "<p>Excerpt {$id}</p>",
            'categories' => [['id' => $id, 'title' => "Category {$id}", 'alias' => "category-{$id}", 'url' => "/category/{$id}"]],
            'published' => '2024-03-01T10:30:00+00:00',
            'url' => '/' . strtolower($titles[$id]),
        ]);
    }
}

/**
 * A content provider for the tests.
 */
final class ContentProviderTestProvider extends AbstractContentProvider
{
    /** @var list<ContentItem> */
    public array $items = [];
    /** @var list<ContentQuery> */
    public array $queries = [];
    public int $availabilityChecks = 0;
    public ?\Throwable $fail = null;

    /**
     * @param list<string> $capabilities
     */
    public function __construct(private string $name, array $capabilities = [], private bool|\Throwable $available = true, private string $group = '')
    {
        $this->capabilities = $capabilities;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return $this->name;
    }

    public function getGroup(): string
    {
        return $this->group !== '' ? $this->group : parent::getGroup();
    }

    public function isAvailable(): bool
    {
        $this->availabilityChecks++;
        if ($this->available instanceof \Throwable) {
            throw $this->available;
        }

        return $this->available && parent::isAvailable();
    }

    public function query(ContentQuery $query): ContentResult
    {
        $this->queries[] = $query;
        if ($this->fail) {
            throw $this->fail;
        }

        return new ContentResult(array_slice($this->items, $query->offset, $query->limit), count($this->items), $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        return [];
    }

    public function orderingOf(ContentQuery $query): string
    {
        return $this->ordering($query);
    }

    public function dateOf(?string $value): string
    {
        return $this->date($value);
    }
}

/**
 * A content cache in memory.
 */
final class ContentProviderTestCache implements ContentCacheInterface
{
    /** @var array<string, array<string, array<string, mixed>>> */
    public array $data = [];
    public int $lifetime = 0;

    public function get(string $group, string $key): ?array
    {
        return $this->data[$group][$key] ?? null;
    }

    public function set(string $group, string $key, array $value, int $lifetime): void
    {
        $this->data[$group][$key] = $value;
        $this->lifetime = $lifetime;
    }
}

/**
 * Settings object with toArray() (as Config).
 */
final class ContentProviderTestConfig
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private array $data)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
