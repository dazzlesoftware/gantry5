<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Tests\Integration\Particles\Output\ContentParticleOutputTestCase;
use Genesis\Tests\Integration\Particles\Output\FakeContentProvider;
use Genesis\Tests\Integration\Particles\Output\RenderedParticle;
use Genesis\Tests\Integration\Support\TestTheme;
use Symfony\Component\Yaml\Yaml;

/**
 * Theme particles (themes/<theme>/common/particles) that loaded Joomla articles before
 * content providers existed now read their items from genesis.content
 * (docs/architecture/content-providers.md):
 *
 *  - new settings: a Content Source (content/query block) selects any provider;
 *  - settings saved with the old "Content Source: Joomla" select (source: joomla and
 *    article.filter.* / jcategories / joomla.categories) keep showing Joomla articles
 *    (provider joomla.articles) with the same filters: genesis.content.legacy();
 *  - Manual Content (the default) is unchanged and runs no query.
 *
 * The test platform has no Joomla: FakeContentProvider stands in for joomla.articles.
 * One data set per converted particle ("<theme>/<particle>", group theme-particles, like the
 * other theme suites); testSwiper* run in the normal integration suite.
 */
final class ThemeContentSourceTest extends ContentParticleOutputTestCase
{
    /** Old settings of a particle that showed Joomla articles, in every naming the themes used. */
    private const LEGACY = [
        'source' => 'joomla',
        'article' => [
            'filter' => ['categories' => '3,5', 'featured' => 'exclude'],
            'limit' => ['total' => '2', 'start' => '0'],
            'sort' => ['orderby' => 'publish_up', 'ordering' => 'DESC'],
            'display' => [
                'image' => ['enabled' => 'intro'],
                'title' => ['enabled' => 'show'],
                'text' => ['type' => 'intro'],
                'link' => ['enabled' => 'show', 'label' => 'Read More'],
                'category' => ['enabled' => 'show'],
                'date' => ['enabled' => 'published', 'format' => 'Y-m-d'],
            ],
        ],
        // themes/<theme>/common/particles/accordion.yaml, swipercarousel.yaml, bookblock.yaml (bastion, citrine, ...)
        'jcategories' => '3,5',
        'jarticles' => '2',
        'jintroimage' => 'enabled',
        'jtitle' => 'enabled',
        'jlink' => 'enabled',
        'jlinktext' => 'Read More',
        // accordion.yaml, swipershowcase.yaml, ... (apex, axiom, castora, ...)
        'joomla' => [
            'categories' => '3,5',
            'articles' => '2',
            'introtext' => 'enabled',
            'introimage' => 'enabled',
            'title' => 'enabled',
            'link' => 'enabled',
            'linktext' => 'Read More',
        ],
        // cognita articletabs / newstabs: the filters of each tab.
        'tabs' => [['title' => 'Tab', 'article' => [
            'filter' => ['categories' => '3,5'],
            'limit' => ['total' => '2', 'start' => '0'],
            'display' => ['title' => ['enabled' => 'show'], 'text' => ['type' => 'intro']],
            'display_first' => ['title' => ['enabled' => 'show'], 'text' => ['type' => 'intro']],
        ]]],
        // apogee blockcontent shows its content items only next to manual sub-contents (unchanged behaviour).
        'subcontents' => [['title' => 'Manual block']],
    ];

    /**
     * Converted theme particles: their template reads genesis.content.legacy().
     *
     * @return iterable<string, array{string, string}>
     */
    public static function convertedParticles(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/*.html.twig') ?: [] as $template) {
            if (str_contains((string) file_get_contents($template), 'genesis.content.legacy(')) {
                $theme = basename(dirname($template, 3));
                $particle = basename($template, '.html.twig');
                yield "{$theme}/{$particle}" => [$theme, $particle];
            }
        }
    }

    public function testSharedThemeParticlesUseNoJoomlaContentApi(): void
    {
        $offenders = [];
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/{*,*/*}.html.twig', GLOB_BRACE) ?: [] as $template) {
            $twig = (string) file_get_contents($template);
            // popupmodule / search particles render Joomla modules or search forms, not article content.
            if (preg_match("/joomla\\.finder\\(\\s*'(content|category)'/", $twig)) {
                $offenders[] = substr($template, strlen(GENESIS_ROOT) + 1);
            }
        }

        self::assertSame([], $offenders, 'Shared theme particles read articles through genesis.content, not joomla.finder().');
        self::assertNotEmpty(iterator_to_array(self::convertedParticles()));
    }

    public function testSwiperKeepsLegacyJoomlaSettings(): void
    {
        $provider = $this->joomlaProvider();
        $out = $this->renderTheme('aeonix', 'swiper', self::LEGACY + ['items' => [['title' => 'Manual slide']]]);

        self::assertQuery($provider, [
            'source' => 'joomla.articles', 'categories' => [3, 5], 'featured' => 'exclude',
            'limit' => 2, 'offset' => 0, 'orderBy' => 'published', 'direction' => 'DESC',
        ]);
        self::assertSame(['CMS Title 1', 'CMS Title 2'], self::texts($out, '//div[contains(@class, "g-swiper-title")]'), 'Joomla articles replace the manual slides.');
        self::assertSame(['/posts/cms-1', '/posts/cms-2'], array_map(static fn (\DOMElement $a): string => $a->getAttribute('href'), $out->all('//a[contains(@class, "button")]')));
        self::assertSame('CMS excerpt 1', $out->text('(//div[contains(@class, "g-swiper-text")])[1]'));
        self::assertStringContainsString('/images/cms-1.jpg', $out->html, 'Intro image.');
        self::assertStringNotContainsString('Manual slide', $out->html);
    }

    public function testSwiperLegacyDefaultsApplyToUnsavedSettings(): void
    {
        $provider = $this->joomlaProvider();
        // Only the source was saved: the old blueprint defaults (5 articles, published date, ascending).
        $this->renderTheme('aeonix', 'swiper', ['source' => 'joomla']);

        self::assertQuery($provider, ['source' => 'joomla.articles', 'categories' => [], 'limit' => 5, 'offset' => 0, 'orderBy' => 'published', 'direction' => 'ASC', 'featured' => 'include']);
    }

    public function testSwiperShowsAnyContentSource(): void
    {
        $test = $this->useProvider();
        $joomla = $this->joomlaProvider();
        $out = $this->renderTheme('aeonix', 'swiper', [
            // A content source wins over the legacy settings.
            'source' => 'joomla',
            'content' => self::cmsSource(['limit' => 1, 'orderby' => 'title', 'ordering' => 'ASC']),
            'article' => self::LEGACY['article'],
        ]);

        self::assertSame([], $joomla->queries);
        self::assertQuery($test, ['source' => FakeContentProvider::NAME, 'limit' => 1, 'orderBy' => 'title', 'direction' => 'ASC']);
        self::assertSame(['CMS Title 1'], self::texts($out, '//div[contains(@class, "g-swiper-title")]'));
    }

    public function testSwiperManualContentIsUnchanged(): void
    {
        $manual = ['items' => [['title' => 'Manual slide', 'text' => 'Manual text', 'button_text' => 'Go', 'button_link' => '/go']]];
        $before = $this->renderTheme('aeonix', 'swiper', $manual)->html;

        $provider = $this->joomlaProvider();
        foreach ([[], ['source' => 'particle'], ['content' => ['source' => 'manual']]] as $settings) {
            $out = $this->renderTheme('aeonix', 'swiper', $settings + $manual);
            self::assertSame($before, $out->html, 'Manual content renders as before: ' . json_encode($settings));
        }
        self::assertSame([], $provider->queries, 'Manual content runs no query.');
        self::assertStringContainsString('Manual slide', $before);
    }

    public function testSwiperWithoutJoomlaFallsBackToManualContent(): void
    {
        // WordPress, Grav, phpBB: no joomla.articles provider.
        $out = $this->renderTheme('aeonix', 'swiper', ['source' => 'joomla', 'items' => [['title' => 'Manual slide']]]);

        self::assertSame(['Manual slide'], self::texts($out, '//div[contains(@class, "g-swiper-title")]'));
    }

    /**
     * @dataProvider convertedParticles
     * @group theme-particles
     */
    public function testLegacyJoomlaSettingsShowProviderContent(string $theme, string $particle): void
    {
        $provider = $this->joomlaProvider();
        $out = $this->renderTheme($theme, $particle, self::LEGACY);

        self::assertNotEmpty($provider->queries, 'Legacy Joomla settings query the Joomla provider.');
        $query = $provider->queries[0];
        self::assertSame('joomla.articles', $query->source);
        self::assertSame([3, 5], $query->categories, 'The old category filter is the provider category filter.');
        // The Category List lists the categories of up to 100 items; it had no article limit setting.
        self::assertSame($particle === 'categorylist' ? ContentQuery::MAX_LIMIT : 2, $query->limit);
        self::assertContentShown($out, "{$theme}/{$particle}");
    }

    /**
     * The admin forms show legacy settings as the content source they map to
     * (Admin\Particles::upgradeLegacyContent(): the blueprint's legacy_content, ContentManager::upgrade()),
     * so saving the form keeps the particle's content: the upgraded settings render the same.
     *
     * @dataProvider convertedParticles
     * @group theme-particles
     */
    public function testUpgradedLegacySettingsRenderTheSame(string $theme, string $particle): void
    {
        $folder = GENESIS_ROOT . "/themes/{$theme}/common/particles";
        $blueprint = Yaml::parseFile("{$folder}/{$particle}.yaml");
        self::assertIsArray($blueprint['legacy_content'] ?? null, "{$theme}/{$particle}.yaml declares legacy_content.");

        // legacy_content: the arguments of the template's genesis.content.legacy(particle, ...) call.
        self::assertSame(1, preg_match('/genesis\.content\.legacy\(particle(?:,\s*(\{[^}]*\}),\s*(\{[^}]*\}))?\)/', (string) file_get_contents("{$folder}/{$particle}.html.twig"), $call));
        $settings = (array) ($blueprint['legacy_content']['settings'] ?? []);
        $defaults = (array) ($blueprint['legacy_content']['defaults'] ?? []);
        self::assertSame([(array) Yaml::parse($call[1] ?? '{}'), (array) Yaml::parse($call[2] ?? '{}')], [$settings, $defaults], 'legacy_content matches the template.');

        // The upgrade removes the legacy settings: none of them is a field of the blueprint.
        $fields = self::fieldNames((array) ($blueprint['form'] ?? []));
        foreach (['source', ...array_values($settings ?: ContentManager::LEGACY_ARTICLE_SETTINGS)] as $legacy) {
            self::assertNotContains($legacy, $fields, "The legacy setting {$legacy} is not a field any more.");
        }

        $provider = $this->joomlaProvider();
        $before = $this->renderTheme($theme, $particle, self::LEGACY);
        $queries = $provider->queries;
        self::assertNotEmpty($queries);

        $upgraded = $this->genesis['content']->upgrade(self::LEGACY, $settings, $defaults);
        self::assertSame('joomla.articles', $upgraded['content']['source'] ?? null);
        self::assertArrayNotHasKey('source', $upgraded);
        $provider->queries = [];
        $after = $this->renderTheme($theme, $particle, $upgraded);

        self::assertEquals($queries, $provider->queries, 'The upgraded settings run the same queries.');
        self::assertSame($before->html, $after->html, 'The upgraded settings render the same.');
    }

    /**
     * Names of the fields of a blueprint form (dot paths; containers and collection item fields left out).
     *
     * @param array<string, mixed> $form
     * @return list<string>
     */
    private static function fieldNames(array $form): array
    {
        $names = [];
        foreach ((array) ($form['fields'] ?? []) as $name => $field) {
            $name = (string) $name;
            if ($name[0] !== '_' && $name[0] !== '.') {
                $names[] = $name;
            }
            if (is_array($field) && isset($field['fields']) && ($name[0] === '_' || str_starts_with((string) ($field['type'] ?? ''), 'container.'))) {
                array_push($names, ...self::fieldNames($field));
            }
        }

        return $names;
    }

    /**
     * @dataProvider convertedParticles
     * @group theme-particles
     */
    public function testContentSourceShowsProviderContent(string $theme, string $particle): void
    {
        $this->useProvider();
        $out = $this->renderTheme($theme, $particle, ['content' => self::cmsSource(['limit' => 2])] + array_diff_key(self::LEGACY, ['source' => true]));

        self::assertNotEmpty($this->provider->queries, 'The content source is queried.');
        self::assertSame(FakeContentProvider::NAME, $this->provider->queries[0]->source);
        self::assertContentShown($out, "{$theme}/{$particle}");
    }

    /**
     * @dataProvider convertedParticles
     * @group theme-particles
     */
    public function testManualContentRunsNoQuery(string $theme, string $particle): void
    {
        $provider = $this->joomlaProvider();
        $this->renderTheme($theme, $particle, []);
        $this->renderTheme($theme, $particle, ['source' => 'particle']);

        self::assertSame([], $provider->queries, 'Manual Content (the default) does not query a provider.');
    }

    private function joomlaProvider(): FakeContentProvider
    {
        $items = [];
        foreach ([1, 2, 3] as $id) {
            $items[] = FakeContentProvider::item($id, ['secondaryImage' => ['src' => "/images/cms-full-{$id}.jpg", 'alt' => ''], 'meta' => ['created_by_alias' => "Author {$id}"]]);
        }

        // Registered in addition to a provider useProvider() set: bootTheme() registers $this->provider.
        $joomla = new FakeContentProvider($items, 'joomla.articles');
        $other = $this->provider;
        $this->provider = $joomla;
        if ($other) {
            $this->extra = $other;
        }

        return $joomla;
    }

    private ?FakeContentProvider $extra = null;

    protected function bootTheme(string $outline = 'default', ?string $theme = null): TestTheme
    {
        $renderer = parent::bootTheme($outline, $theme);
        if ($this->extra) {
            $extra = $this->extra;
            $this->genesis['events']->addListener('content.providers', static function ($event) use ($extra): void {
                $event['registry']->register($extra);
            });
        }

        return $renderer;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function renderTheme(string $theme, string $particle, array $attributes): RenderedParticle
    {
        $renderer = $this->bootTheme('default', $theme);
        $type = preg_match('/^type:\s*([a-z]+)/m', (string) file_get_contents(GENESIS_ROOT . "/themes/{$theme}/common/particles/{$particle}.yaml"), $m) ? $m[1] : 'particle';
        $block = $renderer->getContent(['type' => $type, 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes], ['content' => '<p>Page content</p>']);
        $html = $block->toString();
        self::assertStringNotContainsString('Error</strong> while rendering', $html);

        return new RenderedParticle($html, $block, "{$particle}-1");
    }

    /**
     * The first item is shown: its title, link, image or text.
     */
    private static function assertContentShown(RenderedParticle $out, string $label): void
    {
        // Category lists show the categories of the items.
        $shown = array_filter(['CMS Title 1', '/posts/cms-1', '/images/cms-1.jpg', 'CMS excerpt 1', '/category/1'], static fn (string $marker): bool => str_contains($out->html, $marker));
        self::assertNotEmpty($shown, "{$label} shows the provider's items.");
        self::assertStringNotContainsString('CMS Title 3', $out->html, "{$label}: the query limit applies.");
    }
}
