<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content\Provider;

use Genesis\Component\Config\Config;
use Genesis\Component\Content\Provider\ContentCacheInterface;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\NullContentCache;
use Genesis\Component\Event\Event;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Dynamic particle content ($genesis['content']): sources, queries, caching and the
 * mapping of content items to particle items.
 */
final class ContentManagerTest extends IntegrationTestCase
{
    private string $errorLog;
    private string|false $previousErrorLog;

    protected function setUp(): void
    {
        parent::setUp();

        // Provider errors are logged, not shown: keep them out of the test output.
        $this->errorLog = $this->site . '/error.log';
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousErrorLog);

        parent::tearDown();
    }

    public function testTheContainerServiceUsesThePlatformProviders(): void
    {
        $content = $this->genesis['content'];

        self::assertInstanceOf(ContentManager::class, $content);
        // The test platform has no CMS content.
        self::assertSame(['manual' => 'Manual Content'], $content->sources());
        self::assertSame('manual', $content->defaultSource());
        self::assertNull($content->provider('anything'));
        self::assertSame(0, $content->query(['source' => 'anything'])->total);
    }

    public function testPluginsCanAddProvidersWithAnEvent(): void
    {
        $this->genesis['events']->addListener('content.providers', static function (Event $event): void {
            $event['registry']->register(new TestContentProvider('plugin.items', [ContentCapability::ITEMS]));
        });

        self::assertSame(['manual' => 'Manual Content', 'plugin.items' => 'Plugin.items'], $this->genesis['content']->sources());
    }

    public function testSourcesAndDescription(): void
    {
        $grouped = new class('joomla.articles', [ContentCapability::ITEMS, ContentCapability::CATEGORIES]) extends \Genesis\Component\Content\Provider\AbstractContentProvider {
            public function __construct(private string $name, array $capabilities)
            {
                $this->capabilities = $capabilities;
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getLabel(): string
            {
                return 'Articles';
            }

            public function getGroup(): string
            {
                return 'Joomla';
            }

            public function query(ContentQuery $query): \Genesis\Component\Content\Provider\ContentResult
            {
                return \Genesis\Component\Content\Provider\ContentResult::empty();
            }

            public function search(string $term, int $limit = 20, array $ids = []): array
            {
                return [];
            }
        };
        $manager = $this->manager([$grouped, new TestContentProvider('posts', [ContentCapability::ITEMS, ContentCapability::TAGS])]);

        self::assertSame(['manual' => 'Manual Content', 'joomla.articles' => 'Joomla: Articles', 'posts' => 'Posts'], $manager->sources());
        self::assertSame(['posts' => 'Posts'], $manager->sources([ContentCapability::TAGS], false));
        self::assertSame('joomla.articles', $manager->defaultSource());
        self::assertSame($grouped, $manager->provider('joomla.articles'));
        self::assertNull($manager->provider('manual'));
        self::assertNull($manager->provider(''));

        $description = $manager->describe();
        self::assertSame(['capabilities' => [], 'orderings' => [], 'taxonomies' => []], $description['manual']);
        self::assertSame(['items', 'categories'], $description['joomla.articles']['capabilities']);
        self::assertSame(['category' => 'Categories'], $description['joomla.articles']['taxonomies']);
        self::assertSame(['tag' => 'Tags'], $description['posts']['taxonomies']);
        self::assertArrayHasKey('random', $description['posts']['orderings']);
    }

    public function testAFailingRegistrarIsLogged(): void
    {
        $manager = new ContentManager(static function (ContentProviderRegistry $registry): void {
            $registry->register(new TestContentProvider('posts'));
            throw new \RuntimeException('CMS not ready');
        });

        // The providers registered before the error stay.
        self::assertSame(['manual' => 'Manual Content', 'posts' => 'Posts'], $manager->sources());
        self::assertStringContainsString('Genesis content provider: CMS not ready', (string) file_get_contents($this->errorLog));
    }

    public function testIsDynamic(): void
    {
        $manager = $this->manager([new TestContentProvider('posts')]);

        self::assertTrue($manager->isDynamic(['source' => 'posts']));
        self::assertTrue($manager->isDynamic(new Config(['source' => 'posts'])));
        self::assertTrue($manager->isDynamic(new \ArrayIterator(['source' => 'posts'])));
        self::assertFalse($manager->isDynamic(['source' => 'manual']));
        self::assertFalse($manager->isDynamic(['source' => 'missing']));
        self::assertFalse($manager->isDynamic('posts'));
    }

    public function testQueriesAreCachedPerContext(): void
    {
        $provider = new TestContentProvider('posts', [], [['id' => 1], ['id' => 2], ['id' => 3]], ['access' => [1]]);
        $cache = new NullContentCache();
        $manager = $this->manager([$provider], static fn () => $cache);

        $result = $manager->query(['source' => 'posts', 'limit' => 2]);
        self::assertSame([1, 2], array_map(static fn (ContentItem $item) => $item->id, $result->items));
        self::assertSame(3, $result->total);
        self::assertCount(1, $provider->queries);

        // The second query comes from the cache.
        self::assertEquals($result, $manager->query(ContentQuery::fromArray(['source' => 'posts', 'limit' => 2])));
        self::assertCount(1, $provider->queries);

        // Another visitor context (access levels, language) is another cache entry.
        $provider->context = ['access' => [1, 2]];
        $manager->query(['source' => 'posts', 'limit' => 2]);
        self::assertCount(2, $provider->queries);

        // The start offset is added to the query offset, without changing the given query.
        $query = ContentQuery::fromArray(['source' => 'posts', 'limit' => 2, 'offset' => 1]);
        $result = $manager->query($query, 1);
        self::assertSame([3], array_map(static fn (ContentItem $item) => $item->id, $result->items));
        self::assertSame(1, $query->offset);

        // Random results are never cached.
        $manager->query(['source' => 'posts', 'orderby' => 'random']);
        $manager->query(['source' => 'posts', 'orderby' => 'random']);
        self::assertCount(5, $provider->queries);
    }

    public function testAFailingQueryIsLoggedAndEmpty(): void
    {
        $provider = new TestContentProvider('posts', [], [['id' => 1]]);
        $provider->fail = new \RuntimeException('Database is gone');
        $manager = $this->manager([$provider]);

        $result = $manager->query(['source' => 'posts']);

        self::assertSame([], $result->items);
        self::assertSame(0, $result->total);
        self::assertStringContainsString('Genesis content provider: Database is gone', (string) file_get_contents($this->errorLog));
    }

    public function testAFailingCacheFallsBackToNoCache(): void
    {
        $provider = new TestContentProvider('posts', [], [['id' => 1]]);
        $manager = $this->manager([$provider], static function (): ContentCacheInterface {
            throw new \RuntimeException('No cache table');
        });

        $manager->query(['source' => 'posts']);
        $manager->query(['source' => 'posts']);

        // The fallback cache keeps the results of the request.
        self::assertCount(1, $provider->queries);
        self::assertStringContainsString('Genesis content provider: No cache table', (string) file_get_contents($this->errorLog));
    }

    public function testWithoutACacheFactoryResultsAreKeptForTheRequest(): void
    {
        $provider = new TestContentProvider('posts', [], [['id' => 1]]);
        $manager = $this->manager([$provider], null);

        $manager->query(['source' => 'posts']);
        $manager->query(['source' => 'posts']);

        self::assertCount(1, $provider->queries);
    }

    public function testManualItems(): void
    {
        $manager = $this->manager([new TestContentProvider('posts')]);
        $manual = [['title' => 'One'], new Config(['title' => 'Two']), [], 'not an item'];

        self::assertSame([['title' => 'One'], ['title' => 'Two']], $manager->items(['source' => 'manual'], $manual));
        self::assertSame([], $manager->items(['source' => 'manual'], 'not a list'));
        self::assertSame(2, $manager->total(['source' => 'manual'], $manual));
    }

    public function testDynamicItemsAreMapped(): void
    {
        $provider = new TestContentProvider('posts', [], [
            ['id' => 1, 'title' => 'Fish &amp; <b>Chips</b>', 'data' => [
                'excerpt' => '<p>Short &amp; sweet</p>',
                'content' => '<p>The whole story</p>',
                'image' => ['src' => 'one.jpg'],
                'secondaryImage' => ['src' => 'two.jpg'],
                'fields' => ['subtitle' => ['value' => 'Sub'], 'empty' => ['value' => '']],
                'categories' => [['title' => 'News']],
            ]],
            ['id' => 2],
        ]);
        $manager = $this->manager([$provider]);
        $config = ['source' => 'posts', 'readmore' => ' Continue ', 'fields' => [['subtitle' => 'subtitle'], ['tagline' => 'empty'], 'note' => 'subtitle', 3 => 'ignored', '' => 'x', 'blank' => '']];

        $items = $manager->items($config, [], ['title' => 'title_text', 'category' => 'category.title', 'missing' => 'image.alt.deep', 'enabled' => true]);

        self::assertSame(2, $manager->total($config));
        self::assertCount(2, $items);
        self::assertSame('Fish & Chips', $items[0]['title']);
        self::assertSame('News', $items[0]['category']);
        self::assertNull($items[0]['missing']);
        self::assertTrue($items[0]['enabled']);
        // Custom fields: only fields with a value.
        self::assertSame('Sub', $items[0]['subtitle']);
        self::assertSame('Sub', $items[0]['note']);
        self::assertArrayNotHasKey('tagline', $items[0]);

        $data = $items[0]['content_item'];
        self::assertSame('<p>Short &amp; sweet</p>', $data['text']);
        self::assertSame('Short & sweet', $data['plaintext']);
        self::assertSame(['src' => 'one.jpg'], $data['image']);
        self::assertSame('Continue', $data['readmore']);
        self::assertSame('Read More', $manager->map(ContentItem::fromArray([]))['content_item']['readmore']);

        // The start offset of a "load more" request.
        self::assertSame([2], array_map(static fn (array $item) => $item['content_item']['id'], $manager->items($config, [], [], 1)));
    }

    public function testTextModes(): void
    {
        $manager = $this->manager([]);
        $item = ContentItem::fromArray(['excerpt' => '<p>Excerpt</p>', 'content' => '<p>Full</p>']);
        $text = static fn (array $config, ?ContentItem $other = null): string => $manager->map($other ?? $item, $config)['content_item']['text'];

        self::assertSame('<p>Excerpt</p>', $text([]));
        self::assertSame('<p>Full</p>', $text(['text' => 'content']));
        self::assertSame('', $text(['text' => 'none']));
        self::assertSame('', $text(['text' => '']));
        // Without an excerpt the content is used, and the other way around.
        self::assertSame('<p>Full</p>', $text([], ContentItem::fromArray(['content' => '<p>Full</p>'])));
        self::assertSame('<p>Excerpt</p>', $text(['text' => 'content'], ContentItem::fromArray(['excerpt' => '<p>Excerpt</p>'])));

        // A length gives escaped plain text, cut at a word near the end.
        $long = ContentItem::fromArray(['excerpt' => '<p>The quick brown fox &amp; the lazy dog</p>']);
        self::assertSame('The quick brown fox &amp;…', $text(['length' => 25], $long));
        self::assertSame('The quick brown fox &amp; the lazy dog', $text(['length' => 100], $long));
        // No space late enough: cut in the word.
        self::assertSame('Supercalifragil…', $text(['length' => 15], ContentItem::fromArray(['excerpt' => 'Supercalifragilistic word'])));
    }

    public function testImageChoice(): void
    {
        $manager = $this->manager([]);
        $both = ContentItem::fromArray(['image' => ['src' => 'one.jpg'], 'secondaryImage' => ['src' => 'two.jpg']]);
        $secondary = ContentItem::fromArray(['secondaryImage' => ['src' => 'two.jpg']]);
        $primary = ContentItem::fromArray(['image' => ['src' => 'one.jpg']]);
        $image = static fn (ContentItem $item, string $mode): ?array => $manager->map($item, ['image' => $mode])['content_item']['image'];

        self::assertSame(['src' => 'one.jpg'], $image($both, 'primary'));
        self::assertSame(['src' => 'two.jpg'], $image($both, 'secondary'));
        self::assertSame(['src' => 'two.jpg'], $image($secondary, 'primary'));
        self::assertSame(['src' => 'one.jpg'], $image($primary, 'secondary'));
        self::assertNull($image($both, 'none'));
        self::assertNull($image($both, ''));
    }

    public function testValue(): void
    {
        $manager = $this->manager([]);

        self::assertSame(2, $manager->value(['a' => ['b' => 2]], 'a.b'));
        self::assertNull($manager->value(['a' => ['b' => 2]], 'a.c'));
        self::assertNull($manager->value(['a' => 'text'], 'a.b'));
    }

    public function testMigrationOfOlderParticleSettings(): void
    {
        $manager = $this->manager([new TestContentProvider('posts')]);
        $legacy = ['categories' => 'category', 'limit' => 'count', 'orderby' => 'order'];

        // Saved with a source or with manual items: nothing to migrate.
        self::assertSame(['source' => 'posts'], $manager->migrate(['content' => ['source' => 'posts']], $legacy));
        self::assertSame(['source' => 'manual'], $manager->migrate(['content' => ['source' => 'manual'], 'items' => [['title' => 'A']]], $legacy));
        // The old setting chose manual content.
        self::assertSame([], $manager->migrate(['source' => 'manual'], $legacy));

        // Before the content settings: CMS content with the old settings.
        self::assertSame(
            ['source' => 'posts', 'categories' => '3', 'limit' => 4, 'orderby' => 'published'],
            $manager->migrate(new Config(['category' => '3', 'count' => 4, 'order' => 'date', 'unused' => '', 'content' => 'not an array']), $legacy + ['ignored' => 'unused'])
        );
        self::assertSame(['source' => 'posts', 'orderby' => 'title'], $manager->migrate(['content' => ['source' => 'manual'], 'order' => 'title'], $legacy, 'slides', 'type'));
    }

    /**
     * Theme particles saved with the legacy Joomla source: legacy() maps the article settings
     * (a limit of 0 was "no limit"); upgrade() turns them into the values of the content/query
     * fields for the admin forms.
     */
    public function testLegacyJoomlaSettingsAreUpgraded(): void
    {
        $manager = $this->manager([new TestContentProvider('posts')]);
        $particle = ['source' => 'joomla', 'title' => 'News', 'article' => [
            'filter' => ['categories' => [3, '7'], 'articles' => [12], 'featured' => 'maybe'],
            'limit' => ['total' => 0, 'start' => -2],
            'sort' => ['orderby' => 'publish_up', 'ordering' => 'random'],
        ]];

        self::assertSame(ContentQuery::MAX_LIMIT, $manager->legacy($particle)['limit']);

        $upgraded = $manager->upgrade($particle);
        self::assertSame(['title' => 'News', 'content' => [
            'source' => 'joomla.articles',
            'categories' => '3,7',
            'items' => '12',
            'featured' => ContentQuery::FEATURED_INCLUDE,
            'limit' => ContentQuery::MAX_LIMIT,
            'offset' => 0,
            'orderby' => 'random',
            'ordering' => 'DESC',
        ]], ['title' => $upgraded['title'], 'content' => $upgraded['content']]);
        self::assertArrayNotHasKey('source', $upgraded);
        self::assertArrayNotHasKey('article', $upgraded, 'The mapped legacy settings are removed.');

        // Inherited from the particle defaults; a content source already chosen is kept.
        self::assertSame('joomla.articles', $manager->upgrade(['title' => 'X'], [], [], 'source', ['source' => 'joomla'])['content']['source']);
        self::assertSame(['content' => ['source' => 'posts'], 'source' => 'joomla'], $manager->upgrade(['content' => ['source' => 'posts'], 'source' => 'joomla']));
    }

    /**
     * The categories of a list of articles: distinct, in order of appearance; articles without
     * a category (or with an empty id) and lists that are not iterable give none.
     */
    public function testCategoriesOfArticles(): void
    {
        $manager = $this->manager([]);
        $news = ['id' => 2, 'title' => 'News'];
        $blog = ['id' => '5', 'title' => 'Blog'];

        self::assertSame([$news, $blog], $manager->categories([
            ['category' => $news], ['category' => $blog], ['category' => ['id' => 2, 'title' => 'Again']],
            ['category' => ['id' => '', 'title' => 'No id']], ['title' => 'No category'], ['category' => 'text'],
        ]));
        self::assertSame([$news], $manager->categories(new \ArrayIterator([new Config(['category' => $news])])));
        self::assertSame([], $manager->categories('not a list'));
    }

    /**
     * @param list<\Genesis\Component\Content\Provider\ContentProviderInterface> $providers
     */
    private function manager(array $providers, mixed $cacheFactory = false): ContentManager
    {
        return new ContentManager(
            static function (ContentProviderRegistry $registry) use ($providers): void {
                foreach ($providers as $provider) {
                    $registry->register($provider);
                }
            },
            $cacheFactory === false ? static fn () => new NullContentCache() : $cacheFactory,
            $this->genesis
        );
    }
}
