<?php

namespace Genesis\Tests\PHP83;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCacheInterface;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the platform-independent content provider system.
 */
final class ContentProviderTest extends TestCase
{
    public function testQueryNormalizesParticleSettings(): void
    {
        $query = ContentQuery::fromArray([
            'source' => 'test.items',
            'items' => '3, 1,abc,3',
            'categories' => ['5', 7],
            'tags' => 'news,12',
            'featured' => 'only',
            'orderby' => 'Title; DROP TABLE',
            'ordering' => 'sideways',
            'limit' => 1000,
            'offset' => -4,
            'text' => 'content',
            'fields' => [['subtitle' => 'sub']],
        ]);

        self::assertSame('test.items', $query->source);
        self::assertSame([3, 1, 'abc'], $query->ids);
        self::assertSame([3, 1], ContentQuery::integers($query->ids));
        self::assertSame(['abc'], ContentQuery::names($query->ids));
        self::assertSame([5, 7], $query->categories);
        self::assertSame(['news', 12], $query->tags);
        self::assertSame(ContentQuery::FEATURED_ONLY, $query->featured);
        self::assertSame('titledroptable', $query->orderBy, 'Order keys are reduced to letters; providers whitelist them.');
        self::assertSame('DESC', $query->direction);
        self::assertSame(ContentQuery::MAX_LIMIT, $query->limit);
        self::assertSame(0, $query->offset);
        self::assertTrue($query->withContent);
        self::assertTrue($query->withFields);

        $random = ContentQuery::fromArray(['ordering' => 'RANDOM', 'limit' => 0]);
        self::assertSame('random', $random->orderBy);
        self::assertSame(1, $random->limit);
        self::assertFalse($random->withContent, 'Full text is only loaded when displayed.');
    }

    public function testRegistryValidatesNamesAndFiltersByAvailabilityAndCapability(): void
    {
        $registry = new ContentProviderRegistry();
        $registry->register(new FakeProvider('test.items'));
        $registry->register(new FakeProvider('test.missing', available: false));
        $registry->register(new FakeProvider('test.plain', capabilities: [ContentCapability::ITEMS]));

        self::assertNotNull($registry->get('test.items'));
        self::assertNull($registry->get('test.missing'), 'Unavailable providers are never returned.');
        self::assertSame(['test.items', 'test.plain'], array_keys($registry->all()));
        self::assertSame(['test.items'], array_keys($registry->all([ContentCapability::CATEGORIES])));

        $this->expectException(\InvalidArgumentException::class);
        $registry->register(new FakeProvider('manual'));
    }

    public function testManualContentIsReturnedUnchanged(): void
    {
        $manager = $this->manager(new FakeProvider('test.items'));
        $manual = [['title' => 'One', 'disable' => false], ['title' => 'Two']];

        self::assertSame($manual, $manager->items(['source' => 'manual'], $manual, ['title' => 'title']));
        self::assertSame($manual, $manager->items(null, $manual), 'Particles without content settings keep their manual items.');
        self::assertSame($manual, $manager->items(['source' => 'test.unknown'], $manual), 'A removed or disabled provider falls back to manual items.');
        self::assertSame(2, $manager->total(['source' => 'manual'], $manual));
    }

    public function testProviderItemsAreMappedToTheParticleShape(): void
    {
        $manager = $this->manager(new FakeProvider('test.items'));

        $items = $manager->items(
            ['source' => 'test.items', 'length' => 12, 'image' => 'secondary', 'readmore' => 'Continue', 'fields' => [['subtitle' => 'tagline']]],
            [['title' => 'Manual']],
            ['title' => 'title', 'link' => 'url', 'image' => 'image.src', 'text' => 'text', 'category' => 'category.title', 'button' => 'readmore', 'enabled' => true]
        );

        self::assertCount(2, $items);
        self::assertSame('Item 1', $items[0]['title']);
        self::assertSame('/item/1', $items[0]['link']);
        self::assertSame('full-1.jpg', $items[0]['image']);
        self::assertSame('Intro text…', $items[0]['text'], 'Text is shortened at a word and HTML is removed.');
        self::assertSame('News', $items[0]['category']);
        self::assertSame('Continue', $items[0]['button']);
        self::assertTrue($items[0]['enabled'], 'Non-string map values are literals.');
        self::assertSame('Tagline 1', $items[0]['subtitle'], 'Custom fields can be mapped to particle properties.');
        self::assertSame(1, $items[0]['content_item']['id'], 'The normalized item stays available.');

        $names = $manager->items(['source' => 'test.items'], [], ['name' => 'title_text']);
        self::assertSame('Item 1', $names[0]['name']);

        $plain = $manager->items(['source' => 'test.items'], [], ['intro' => 'plaintext']);
        self::assertSame('Intro text for item 1', $plain[0]['intro'], 'plaintext is decoded text for templates that escape it themselves.');

        $none = $manager->items(['source' => 'test.items', 'image' => 'none', 'text' => 'none'], [], ['image' => 'image.src', 'text' => 'text']);
        self::assertNull($none[0]['image']);
        self::assertSame('', $none[0]['text']);
    }

    public function testResultsAreCachedPerQueryAndPermissionContext(): void
    {
        $provider = new FakeProvider('test.items');
        $cache = new ArrayCache();
        $manager = $this->manager($provider, $cache);

        $manager->query(['source' => 'test.items']);
        $manager->query(['source' => 'test.items']);
        self::assertSame(1, $provider->queries, 'The second identical query is served from the cache.');
        self::assertSame(['test'], array_unique(array_column($cache->writes, 'group')), 'The provider cache group is used, so CMS invalidation applies.');

        $provider->context = ['levels' => [1, 2, 3]];
        $manager->query(['source' => 'test.items']);
        self::assertSame(2, $provider->queries, 'A visitor with other access levels never receives another visitor\'s cached results.');

        $manager->query(['source' => 'test.items', 'orderby' => 'random']);
        $manager->query(['source' => 'test.items', 'orderby' => 'random']);
        self::assertSame(4, $provider->queries, 'Random orderings are not cached.');
    }

    public function testFailingProvidersDoNotBreakThePage(): void
    {
        $provider = new FakeProvider('test.items');
        $provider->fail = true;
        $manager = $this->manager($provider);

        $result = @$manager->query(['source' => 'test.items']);
        self::assertCount(0, $result);
        self::assertSame([], @$manager->items(['source' => 'test.items'], [['title' => 'Manual']]));
    }

    public function testLegacyPlatformSettingsAreMigrated(): void
    {
        $manager = $this->manager(new FakeProvider('test.items'));

        $legacy = ['source' => 'platform', 'categories' => '4,5', 'articles' => '', 'orderby' => 'date', 'content' => ['source' => 'manual'], 'items' => []];
        $content = $manager->migrate($legacy, ['categories' => 'categories', 'items' => 'articles', 'orderby' => 'orderby']);
        self::assertSame('test.items', $content['source'], 'The platform default provider replaces the former "Current Platform" source.');
        self::assertSame('4,5', $content['categories']);
        self::assertSame('published', $content['orderby']);
        self::assertArrayNotHasKey('items', $content);

        $manual = $manager->migrate(['source' => 'manual', 'content' => ['source' => 'manual']], ['categories' => 'categories']);
        self::assertSame('manual', $manual['source']);

        $saved = $manager->migrate(['source' => 'platform', 'content' => ['source' => 'test.items', 'limit' => 3]], ['categories' => 'categories']);
        self::assertSame(['source' => 'test.items', 'limit' => 3], $saved, 'Saved content settings are never overridden.');
    }

    public function testLegacyThemeParticleSettingsAreMappedToTheJoomlaProvider(): void
    {
        $manager = $this->manager(new FakeProvider('joomla.articles'));
        $article = [
            'filter' => ['categories' => '3,5', 'articles' => '', 'featured' => 'only'],
            'limit' => ['total' => '0', 'start' => '2'],
            'sort' => ['orderby' => 'publish_up', 'ordering' => 'DESC'],
        ];

        // Blueprint defaults of the new content block are merged in (content.source: manual): ignored.
        $content = $manager->legacy(['source' => 'joomla', 'article' => $article, 'content' => ['source' => 'manual', 'limit' => 6]]);
        self::assertSame([
            'source' => 'joomla.articles', 'categories' => '3,5', 'featured' => 'only', 'limit' => ContentQuery::MAX_LIMIT,
            'offset' => '2', 'orderby' => 'published', 'ordering' => 'DESC',
        ], $content, 'The old Joomla filters become the Joomla provider filters; limit 0 meant "all".');
        $query = ContentQuery::fromArray($content);
        self::assertSame([3, 5], $query->categories);
        self::assertSame([], $query->ids);

        // Settings that were not saved take the old blueprint defaults.
        self::assertSame(
            ['source' => 'joomla.articles', 'limit' => 5, 'orderby' => 'published', 'ordering' => 'ASC'],
            $manager->legacy(['source' => 'joomla'], [], ['limit' => 5, 'orderby' => 'publish_up', 'ordering' => 'ASC'])
        );
        // Other setting names; "alias" ordering is not offered by providers.
        self::assertSame(
            ['source' => 'joomla.articles', 'categories' => ['7'], 'limit' => '3', 'orderby' => 'title'],
            $manager->legacy(['source' => 'joomla', 'jcategories' => ['7'], 'joomla' => ['articles' => '3']], ['categories' => 'jcategories', 'limit' => 'joomla.articles'], ['orderby' => 'alias'])
        );

        // Manual content and new content settings are kept as they are.
        self::assertSame(['source' => 'manual'], $manager->legacy(['source' => 'particle', 'article' => $article, 'content' => ['source' => 'manual']]));
        self::assertSame([], $manager->legacy([]));
        $saved = ['source' => 'test.items', 'limit' => 3];
        self::assertSame($saved, $manager->legacy(['source' => 'joomla', 'article' => $article, 'content' => $saved]), 'A content source wins over the legacy settings.');
        self::assertSame(['source' => 'manual'], $manager->legacy(new \ArrayObject(['source' => 'particle', 'content' => ['source' => 'manual']])));
    }

    public function testLegacyThemeParticleSettingsAreUpgradedForTheAdminForm(): void
    {
        $manager = $this->manager(new FakeProvider('joomla.articles'));
        $particle = [
            'source' => 'joomla',
            'title' => 'Latest',
            'article' => [
                'filter' => ['categories' => ['3', '5'], 'articles' => '', 'featured' => 'show'],
                'limit' => ['total' => '0', 'start' => '-1'],
                'sort' => ['orderby' => 'publish_up', 'ordering' => 'random'],
                'display' => ['title' => ['enabled' => 'show']],
            ],
            'content' => ['source' => 'manual', 'limit' => 6, 'tags' => '9'],
        ];
        $defaults = ['limit' => 5, 'offset' => 0, 'orderby' => 'publish_up', 'ordering' => 'ASC'];

        $upgraded = $manager->upgrade($particle, [], $defaults);
        self::assertSame([
            'title' => 'Latest',
            'article' => ['display' => ['title' => ['enabled' => 'show']]],
            'content' => [
                'source' => 'joomla.articles', 'categories' => '3,5', 'featured' => 'include', 'limit' => ContentQuery::MAX_LIMIT,
                'offset' => 0, 'orderby' => 'random', 'ordering' => 'DESC',
            ],
        ], $upgraded, 'The form shows the content source the particle renders; the legacy filters are removed, display settings kept.');
        // The upgraded settings render the same query as the legacy ones.
        self::assertEquals(ContentQuery::fromArray($manager->legacy($particle, [], $defaults)), ContentQuery::fromArray($manager->legacy($upgraded, [], $defaults)));
        self::assertEquals(ContentQuery::fromArray($manager->legacy($particle, [], $defaults)), ContentQuery::fromArray($upgraded['content']));

        // Other setting names; settings not saved take the defaults of the old blueprint.
        self::assertSame(
            ['jintroimage' => 'enabled', 'content' => ['source' => 'joomla.articles', 'categories' => '7', 'limit' => 3, 'featured' => 'exclude', 'orderby' => 'published', 'ordering' => 'ASC']],
            $manager->upgrade(
                ['source' => 'joomla', 'jcategories' => '7', 'jarticles' => '3', 'jintroimage' => 'enabled'],
                ['categories' => 'jcategories', 'limit' => 'jarticles'],
                ['limit' => 1, 'featured' => 'exclude', 'orderby' => 'published', 'ordering' => 'ASC']
            )
        );

        // Inherited legacy source (a layout item overriding some particle defaults).
        self::assertSame(
            ['content' => ['source' => 'joomla.articles', 'limit' => 2]],
            $manager->upgrade(['jarticles' => '2'], ['limit' => 'jarticles'], [], 'source', ['source' => 'joomla'])
        );

        // Manual content, new content settings and other particles are unchanged.
        $manual = ['source' => 'particle', 'items' => [['title' => 'Slide']], 'content' => ['source' => 'manual']];
        self::assertSame($manual, $manager->upgrade($manual));
        $saved = ['source' => 'joomla', 'article' => ['filter' => ['categories' => '3']], 'content' => ['source' => 'test.items']];
        self::assertSame($saved, $manager->upgrade($saved));
        self::assertSame(['title' => 'x'], $manager->upgrade(new \ArrayObject(['title' => 'x'])));
        self::assertSame([], $manager->upgrade([]));
    }

    public function testArticlesHaveTheLegacyJoomlaArticleShape(): void
    {
        $provider = new FakeProvider('joomla.articles');
        $manager = $this->manager($provider);

        self::assertSame([], $manager->articles(['source' => 'manual']), 'Manual Content has no articles.');
        self::assertSame([], $manager->articles(['source' => 'missing.provider']));
        self::assertSame(0, $provider->queries);

        $articles = $manager->articles(['source' => 'joomla.articles', 'limit' => 2]);
        self::assertCount(2, $articles);
        $article = $articles[0];
        self::assertSame(1, $article['id']);
        self::assertSame('Item 1', $article['title']);
        self::assertSame('/item/1', $article['route']);
        self::assertSame('<p>Intro <strong>text</strong> for item 1</p>', $article['introtext']);
        self::assertSame($article['introtext'], $article['text'], 'Without the full text, the introduction.');
        self::assertSame(['image_intro' => 'intro-1.jpg', 'image_intro_alt' => '', 'image_fulltext' => 'full-1.jpg', 'image_fulltext_alt' => ''], $article['images'], 'An alt text that only repeats the title was empty in Joomla.');
        self::assertSame('News', $article['category']['title']);
        self::assertSame('/news', $article['category']['route']);
        self::assertSame($article['category'], $article['categories'][0]);
        self::assertSame('', $article['created_by_alias']);
        self::assertSame('Tagline 1', $article['fields']['tagline']['value']);
        self::assertSame('/item/1', $article['content_item']['url']);

        self::assertSame([['id' => 9, 'title' => 'News', 'alias' => 'news', 'url' => '/news', 'route' => '/news']], $manager->categories($articles), 'Distinct categories of the articles.');
        self::assertSame([], $manager->categories(null));
    }

    public function testLegacyArticleTitlesAndAuthors(): void
    {
        $manager = $this->manager(new FakeProvider('joomla.articles'));
        $item = ContentItem::fromArray([
            'id' => 4, 'title' => 'Tom &amp; Jerry', 'content' => '<p>Full</p>', 'excerpt' => '<p>Intro</p>',
            'image' => ['src' => 'a.jpg', 'alt' => 'A cat'], 'author' => ['id' => 2, 'name' => 'Ann', 'url' => ''],
            'published' => '2024-01-02T03:04:05+00:00', 'meta' => ['created_by_alias' => '', 'hits' => 7, 'created' => '2024-01-01T00:00:00+00:00'],
        ]);

        $article = $manager->article($item);
        self::assertSame('Tom & Jerry', $article['title'], 'Plain text: the templates escape it.');
        self::assertSame('<p>Full</p>', $article['text']);
        self::assertSame('A cat', $article['images']['image_intro_alt']);
        self::assertSame('', $article['created_by_alias'], "Joomla: only the article's author alias.");
        self::assertSame('Ann', $article['author']['name']);
        self::assertSame(7, $article['hits']);
        self::assertSame('2024-01-02T03:04:05+00:00', $article['publish_up']);
        self::assertSame('2024-01-01T00:00:00+00:00', $article['created']);
        self::assertSame('2024-01-02T03:04:05+00:00', $article['modified'], 'Not modified: the publication date.');

        unset($item->meta['created_by_alias']);
        self::assertSame('Ann', $manager->article($item)['created_by_alias'], 'Other providers: the author.');
    }

    public function testAdminDescriptionListsSourcesAndCapabilities(): void
    {
        $manager = $this->manager(new FakeProvider('test.items'));

        self::assertSame(['manual' => 'Manual Content', 'test.items' => 'Test: Items'], $manager->sources());
        self::assertSame(['manual' => 'Manual Content'], $manager->sources([ContentCapability::TAXONOMIES]));
        self::assertContains(ContentCapability::CATEGORIES, $manager->describe()['test.items']['capabilities']);
        self::assertSame('test.items', $manager->defaultSource());
    }

    private function manager(FakeProvider $provider, ?ContentCacheInterface $cache = null): ContentManager
    {
        return new ContentManager(
            static function (ContentProviderRegistry $registry) use ($provider): void {
                $registry->register($provider);
            },
            $cache ? static fn () => $cache : null
        );
    }
}

final class FakeProvider extends AbstractContentProvider
{
    public int $queries = 0;
    public bool $fail = false;
    /** @var array<string, mixed> */
    public array $context = ['levels' => [1]];

    public function __construct(private string $name, private bool $available = true, ?array $capabilities = null)
    {
        $this->capabilities = $capabilities ?? [ContentCapability::ITEMS, ContentCapability::CATEGORIES, ContentCapability::FIELDS, ContentCapability::IMAGES, ContentCapability::EXCERPT];
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return 'Items';
    }

    public function getGroup(): string
    {
        return 'Test';
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function getCacheContext(): array
    {
        return $this->context;
    }

    public function getCacheGroup(): string
    {
        return 'test';
    }

    public function query(ContentQuery $query): ContentResult
    {
        $this->queries++;
        if ($this->fail) {
            throw new \RuntimeException('Database unavailable');
        }

        $items = [];
        foreach ([1, 2] as $id) {
            $item = new ContentItem();
            $item->id = $id;
            $item->provider = $this->name;
            $item->title = 'Item ' . $id;
            $item->url = '/item/' . $id;
            $item->excerpt = '<p>Intro <strong>text</strong> for item ' . $id . '</p>';
            $item->image = ['src' => 'intro-' . $id . '.jpg', 'alt' => 'Item ' . $id];
            $item->secondaryImage = ['src' => 'full-' . $id . '.jpg', 'alt' => 'Item ' . $id];
            $item->categories = [['id' => 9, 'title' => 'News', 'alias' => 'news', 'url' => '/news']];
            $item->fields = ['tagline' => ['label' => 'Tagline', 'value' => 'Tagline ' . $id]];
            $items[] = $item;
        }

        return new ContentResult($items, 2, $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        return [];
    }
}

final class ArrayCache implements ContentCacheInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $values = [];
    /** @var list<array{group: string, key: string}> */
    public array $writes = [];

    public function get(string $group, string $key): ?array
    {
        return $this->values[$group . $key] ?? null;
    }

    public function set(string $group, string $key, array $value, int $lifetime): void
    {
        $this->writes[] = ['group' => $group, 'key' => $key];
        $this->values[$group . $key] = $value;
    }
}
