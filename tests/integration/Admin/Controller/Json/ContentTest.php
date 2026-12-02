<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The content selectors of the particle settings (Json\Content, GET content[/search|/terms]):
 * the providers with their capabilities, item and term searches with the query parameters
 * cleaned (term length, limit range, ids), and empty results for unknown sources or taxonomies.
 * The test platform has no CMS content: a recording provider ("test.items") is registered.
 */
final class ContentTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private RecordingContentProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();

        $this->provider = $provider = new RecordingContentProvider();
        unset($this->genesis['content']);
        $this->genesis['content'] = static fn ($c) => new ContentManager(
            static function (ContentProviderRegistry $registry) use ($provider): void {
                $registry->register($provider);
            },
            null,
            $c
        );
    }

    public function testTheProvidersWithTheirCapabilities(): void
    {
        $json = $this->adminJson('GET', 'content');

        self::assertTrue($json['success']);
        self::assertSame(['manual', 'test.items'], array_keys($json['providers']));
        self::assertSame([ContentCapability::ITEMS, ContentCapability::CATEGORIES], $json['providers']['test.items']['capabilities']);
        self::assertSame(['category' => 'Categories'], $json['providers']['test.items']['taxonomies']);
    }

    public function testSearchReturnsTheItemsAsOptions(): void
    {
        $json = $this->adminJson('GET', 'content/search', [], ['source' => ' test.items ', 'q' => '  news ', 'limit' => '5', 'ids' => '3, 7,,abc']);

        self::assertSame([['value' => '1', 'text' => 'First (Blog)'], ['value' => 'two', 'text' => 'Second']], $json['items']);
        self::assertSame([['news', 5, [3, 7, 'abc']]], $this->provider->searches, 'The trimmed term, the limit and the ids (numeric ids as integers).');
    }

    public function testSearchCleansTheParameters(): void
    {
        $this->adminJson('GET', 'content/search', [], ['source' => 'test.items', 'q' => str_repeat('a', 150), 'limit' => '500', 'ids' => implode(',', range(1, 250))]);
        $this->adminJson('GET', 'content/search', [], ['source' => 'test.items', 'q' => ['array'], 'limit' => '-3']);
        $this->adminJson('GET', 'content/search', [], ['source' => 'test.items']);

        [$long, $array, $none] = $this->provider->searches;
        self::assertSame(str_repeat('a', 100), $long[0], 'The term is cut at 100 characters.');
        self::assertSame(50, $long[1], 'At most 50 results.');
        self::assertCount(200, $long[2], 'At most 200 ids.');
        self::assertSame(['', 1, []], $array, 'A non-scalar term is ignored, the limit is at least 1.');
        self::assertSame(['', 20, []], $none, 'The default limit.');
    }

    public function testSearchOfAnUnknownSourceIsEmpty(): void
    {
        $json = $this->adminJson('GET', 'content/search', [], ['source' => 'missing', 'q' => 'x']);

        self::assertSame([], $json['items']);
        self::assertSame([], $this->provider->searches);
    }

    public function testTermsOfATaxonomy(): void
    {
        $json = $this->adminJson('GET', 'content/terms', [], ['source' => 'test.items', 'taxonomy' => 'cate<g>ory', 'q' => 'sp', 'ids' => '4']);

        self::assertSame([['value' => '4', 'text' => 'Sports']], $json['items']);
        self::assertSame([['category', 'sp', 20, [4]]], $this->provider->termSearches, 'Characters outside [a-z0-9_-] are removed from the taxonomy.');
    }

    public function testTermsOfAnUnknownTaxonomyOrSourceAreEmpty(): void
    {
        self::assertSame([], $this->adminJson('GET', 'content/terms', [], ['source' => 'test.items', 'taxonomy' => 'tag'])['items']);
        self::assertSame([], $this->adminJson('GET', 'content/terms', [], ['source' => 'missing', 'taxonomy' => 'category'])['items']);
        self::assertSame([], $this->provider->termSearches);
    }
}

/**
 * A content source that records the searches it receives.
 */
final class RecordingContentProvider extends AbstractContentProvider
{
    /** @var list<array{string, int, list<int|string>}> */
    public array $searches = [];
    /** @var list<array{string, string, int, list<int|string>}> */
    public array $termSearches = [];

    public function __construct()
    {
        $this->capabilities = [ContentCapability::ITEMS, ContentCapability::CATEGORIES];
    }

    public function getName(): string
    {
        return 'test.items';
    }

    public function getLabel(): string
    {
        return 'Test Items';
    }

    public function query(ContentQuery $query): ContentResult
    {
        return new ContentResult([], 0, 0, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        $this->searches[] = [$term, $limit, $ids];

        return [['id' => 1, 'title' => 'First', 'group' => 'Blog'], ['id' => 'two', 'title' => 'Second', 'group' => '']];
    }

    public function searchTerms(string $taxonomy, string $term, int $limit = 20, array $ids = []): array
    {
        $this->termSearches[] = [$taxonomy, $term, $limit, $ids];

        return [['id' => 4, 'title' => 'Sports']];
    }
}
