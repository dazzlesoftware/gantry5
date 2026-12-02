<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;
use Genesis\Component\Event\Event;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The content source pickers of the administration (Json\Content): GET content lists the
 * providers, content/search the items and content/terms the taxonomy terms of a provider,
 * as select options. The test platform has no provider: a recording one is registered
 * through the "content.providers" event.
 */
final class ContentBranchesTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private RecordingBranchesContentProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = new RecordingBranchesContentProvider();
        $this->bootTheme();
        $provider = $this->provider;
        $this->genesis['events']->addListener('content.providers', static function (Event $event) use ($provider): void {
            $event['registry']->register($provider);
        });
    }

    public function testTheProvidersAndTheirCapabilities(): void
    {
        $json = $this->adminJson('GET', 'content');

        self::assertTrue($json['success']);
        self::assertArrayHasKey('test.recording', $json['providers']);
        self::assertSame(['category' => 'Categories'], $json['providers']['test.recording']['taxonomies']);
        self::assertContains(ContentCapability::CATEGORIES, $json['providers']['test.recording']['capabilities']);
    }

    public function testSearchReturnsOptionsWithTheGroup(): void
    {
        $json = $this->adminJson('GET', 'content/search', [], ['source' => ' test.recording ', 'q' => '  hello  ', 'limit' => '500', 'ids' => '3, ,abc,12']);

        self::assertSame([
            ['value' => '1', 'text' => 'First (Blog)'],
            ['value' => 'b', 'text' => 'Second'],
        ], $json['items']);
        // The term is trimmed, the limit capped (50) and the ids split (numbers as integers).
        self::assertSame(['hello', 50, [3, 'abc', 12]], $this->provider->searches[0]);
    }

    public function testSearchDefaultsAndUnknownSources(): void
    {
        $this->adminJson('GET', 'content/search', [], ['source' => 'test.recording', 'q' => ['not', 'scalar']]);
        self::assertSame(['', 20, []], $this->provider->searches[0], 'Default limit 20, non-scalar parameters are ignored.');

        $this->adminJson('GET', 'content/search', [], ['source' => 'test.recording', 'limit' => '-4']);
        self::assertSame(1, $this->provider->searches[1][1], 'The limit is at least 1.');

        $json = $this->adminJson('GET', 'content/search', [], ['source' => 'missing']);
        self::assertSame([], $json['items']);
    }

    public function testTermsOfATaxonomy(): void
    {
        $json = $this->adminJson('GET', 'content/terms', [], ['source' => 'test.recording', 'taxonomy' => 'cate<>gory', 'q' => 'news', 'ids' => '7']);

        self::assertSame([['value' => '7', 'text' => 'News (Parent)']], $json['items']);
        self::assertSame(['category', 'news', 20, [7]], $this->provider->terms[0], 'The taxonomy name is sanitised.');

        // Unknown taxonomy or provider: no items.
        self::assertSame([], $this->adminJson('GET', 'content/terms', [], ['source' => 'test.recording', 'taxonomy' => 'tag'])['items']);
        self::assertSame([], $this->adminJson('GET', 'content/terms', [], ['source' => 'missing', 'taxonomy' => 'category'])['items']);
        self::assertCount(1, $this->provider->terms);
    }
}

/**
 * Returns fixed search results and records the arguments it received.
 */
final class RecordingBranchesContentProvider extends AbstractContentProvider
{
    /** @var list<array<int, mixed>> */
    public array $searches = [];
    /** @var list<array<int, mixed>> */
    public array $terms = [];

    public function __construct()
    {
        $this->capabilities = [ContentCapability::ITEMS, ContentCapability::CATEGORIES];
    }

    public function getName(): string
    {
        return 'test.recording';
    }

    public function getLabel(): string
    {
        return 'Recording';
    }

    public function query(ContentQuery $query): ContentResult
    {
        return new ContentResult([], 0, 0, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        $this->searches[] = [$term, $limit, $ids];

        return [['id' => 1, 'title' => 'First', 'group' => 'Blog'], ['id' => 'b', 'title' => 'Second', 'group' => '']];
    }

    public function searchTerms(string $taxonomy, string $term, int $limit = 20, array $ids = []): array
    {
        $this->terms[] = [$taxonomy, $term, $limit, $ids];

        return [['id' => 7, 'title' => 'News', 'group' => 'Parent']];
    }
}
