<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Particle;

use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Layout\Layout;
use Genesis\Component\Layout\LayoutReader;
use Genesis\Component\Particle\Migration\CallbackParticleMigration;
use Genesis\Component\Particle\Migration\LegacyContentMigration;
use Genesis\Component\Particle\Migration\ParticleMigrationContext;
use Genesis\Component\Particle\Migration\ParticleMigrationRegistry;
use Genesis\Component\Particle\Migration\ParticleMigrator;
use Genesis\Framework\Importer;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Particle settings migrations (Genesis\Component\Particle\Migration): theme particles saved with
 * the former "Content Source: Joomla" select are stored as a content source when their layout is
 * saved or their outline imported, whether or not their settings form was opened; the layout
 * records the migrations applied (layout.yaml `migrations`), current layouts are not processed,
 * unknown particles are untouched and themes register their own migrations.
 *
 * Aeonix Swiper: legacy_content {defaults: {limit: 5, offset: 0, orderby: 'publish_up', ordering: 'ASC'}}.
 */
final class ParticleMigrationTest extends IntegrationTestCase
{
    private const LEGACY = [
        'source' => 'joomla',
        'article' => [
            'filter' => ['categories' => '3,5', 'articles' => '', 'featured' => 'exclude'],
            'limit' => ['total' => '2', 'start' => '1'],
            'sort' => ['orderby' => 'publish_up', 'ordering' => 'DESC'],
        ],
    ];

    private const SWIPER_DEFAULTS = ['limit' => 5, 'offset' => 0, 'orderby' => 'publish_up', 'ordering' => 'ASC'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme('default', 'aeonix');
        Layout::reset();
    }

    protected function tearDown(): void
    {
        Layout::reset();
        parent::tearDown();
    }

    public function testAnUnopenedLegacyParticleIsStoredAsAContentSourceWhenTheLayoutIsSaved(): void
    {
        $layout = $this->layout('default', [
            $this->particle('swiper-1', 'swiper', self::LEGACY + ['class' => 'my-swiper', 'items' => [['title' => 'Manual']]]),
        ]);
        $layout->save();

        $saved = $this->savedParticles('default');
        $settings = $saved['swiper-1'];
        self::assertArrayNotHasKey('source', $settings, 'The legacy source is not stored again.');
        self::assertArrayNotHasKey('article', $settings, 'The mapped legacy settings are removed.');
        self::assertSame('my-swiper', $settings['class'], 'Other settings are kept.');
        self::assertSame([['title' => 'Manual']], $settings['items'], 'The manual items are kept.');
        self::assertSame('joomla.articles', $settings['content']['source']);
        self::assertSame('3,5', $settings['content']['categories']);
        self::assertSame('exclude', $settings['content']['featured']);
        self::assertSame(2, $settings['content']['limit']);
        self::assertSame(1, $settings['content']['offset']);
        self::assertSame(['published', 'DESC'], [$settings['content']['orderby'], $settings['content']['ordering']]);
        self::assertEquals($this->query(self::LEGACY), $this->query($settings), 'The particle shows the same articles.');

        self::assertSame([LegacyContentMigration::ID => 1], $this->savedFile('default')['migrations'] ?? null, 'The layout records the migrations applied.');
    }

    public function testAParticleSavedThroughItsFormIsUnchanged(): void
    {
        // What the form stores (Admin\Particles::upgradeLegacyContent()).
        $opened = ['class' => 'x', 'content' => ['source' => 'joomla.articles', 'categories' => '3,5', 'limit' => '2', 'orderby' => 'published', 'ordering' => 'DESC']];
        // A form saved with a content source while legacy keys remained: the content source wins.
        $mixed = self::LEGACY + ['content' => ['source' => 'joomla.articles', 'categories' => '9']];
        $manual = ['source' => 'particle', 'article' => self::LEGACY['article']];

        $this->layout('default', [
            $this->particle('swiper-1', 'swiper', $opened),
            $this->particle('swiper-2', 'swiper', $mixed),
            $this->particle('swiper-3', 'swiper', $manual),
        ])->save();

        $saved = $this->savedParticles('default');
        self::assertSame($opened, $saved['swiper-1']);
        self::assertSame($mixed, $saved['swiper-2']);
        self::assertSame($manual, $saved['swiper-3'], 'Manual content ("source: particle") is not a legacy content source.');
    }

    public function testMigratingTwiceIsTheSameAsOnce(): void
    {
        $once = $this->layout('default', [$this->particle('swiper-1', 'swiper', self::LEGACY)]);
        $migrator = $this->genesis['particle_migrations'];
        self::assertTrue($migrator->migrateLayout($once));
        $first = $this->attributes($once);

        // The marker forgotten (an older copy): the migration itself changes nothing more.
        $once->migrations = [];
        self::assertFalse($migrator->migrateLayout($once), 'Nothing changes the second time.');
        self::assertSame($first, $this->attributes($once));

        // Saving, loading and saving again writes the same file (the first load adds enabled: 1).
        $this->layout('default', [$this->particle('swiper-1', 'swiper', self::LEGACY)])->save();
        Layout::reset();
        Layout::load('default')->save();
        $bytes = (string) file_get_contents($this->layoutFile('default'));
        Layout::reset();
        $loaded = Layout::load('default');
        $loaded->migrations = [];
        $loaded->save();
        self::assertSame($bytes, (string) file_get_contents($this->layoutFile('default')), 'Migrated again without a marker: the same file.');
    }

    public function testCurrentLayoutsAreNotProcessedAndKeepTheirBytes(): void
    {
        $calls = 0;
        $this->registerMigration(new CallbackParticleMigration('test.counter', 1, ['*'], static function (string $type, array $settings) use (&$calls): array {
            $calls++;

            return $settings;
        }));

        $particles = [
            $this->particle('logo-1', 'logo', ['image' => 'x.png', 'link' => '/', 'nested' => ['a' => ['b' => 1]]]),
            $this->particle('swiper-1', 'swiper', ['class' => 'y', 'content' => ['source' => 'manual']]),
        ];
        $layout = $this->layout('default', $particles);
        $before = $this->attributes($layout);
        $layout->save();
        self::assertSame(2, $calls, 'Each particle once, the first time.');
        self::assertSame($before, $this->attributes($layout), 'Current settings are unchanged.');
        self::assertSame($before, $this->savedParticles('default'));

        // A layout with a current marker: no migration runs, the file is written the same.
        Layout::reset();
        $loaded = Layout::load('default');
        self::assertSame([LegacyContentMigration::ID => 1, 'test.counter' => 1], $loaded->migrations);
        $loaded->save();
        $bytes = (string) file_get_contents($this->layoutFile('default'));
        Layout::reset();
        Layout::load('default')->save();
        self::assertSame(2, $calls, 'A current layout is not processed.');
        self::assertSame($bytes, (string) file_get_contents($this->layoutFile('default')), 'Byte for byte.');
        self::assertSame($before, $this->savedParticles('default'));
    }

    public function testUnknownAndThirdPartyParticles(): void
    {
        // A particle without a blueprint and one of an extension: legacy-looking settings stay.
        $unknown = self::LEGACY + ['anything' => ['deep' => true]];
        $this->registerMigration(new CallbackParticleMigration('vendor.slider', 1, ['vendorslider'], static function (string $type, array $settings): array {
            if (isset($settings['speed'])) {
                $settings['animation'] = ['speed' => (int) $settings['speed']];
                unset($settings['speed']);
            }

            return $settings;
        }));
        $this->registerMigration(new CallbackParticleMigration('vendor.slider', 2, ['vendorslider'], static function (string $type, array $settings): array {
            if (isset($settings['animation']['speed'])) {
                $settings['animation']['duration'] = $settings['animation']['speed'] / 1000;
                unset($settings['animation']['speed']);
            }

            return $settings;
        }));

        $this->layout('default', [
            $this->particle('unknown-1', 'notaparticle', $unknown),
            $this->particle('vendorslider-1', 'vendorslider', ['speed' => '1500', 'title' => 'Slides']),
        ])->save();

        $saved = $this->savedParticles('default');
        self::assertSame($unknown, $saved['unknown-1'], 'Unknown particles are untouched.');
        self::assertSame(['title' => 'Slides', 'animation' => ['duration' => 1.5]], $saved['vendorslider-1'], 'The steps of a chain run in order.');
        self::assertSame([LegacyContentMigration::ID => 1, 'vendor.slider' => 2], $this->savedFile('default')['migrations']);
    }

    public function testANewStepRunsOnceOnLayoutsThatHadTheEarlierOnes(): void
    {
        $this->layout('default', [$this->particle('vendorslider-1', 'vendorslider', ['speed' => '10'])])->save();
        self::assertSame([LegacyContentMigration::ID => 1], $this->savedFile('default')['migrations']);

        // A theme update adds a migration: it runs on the next save, once.
        $calls = 0;
        $this->registerMigration(new CallbackParticleMigration('vendor.slider', 1, ['vendorslider'], static function (string $type, array $settings) use (&$calls): array {
            $calls++;
            $settings['speed'] = (int) $settings['speed'];

            return $settings;
        }));
        Layout::reset();
        Layout::load('default')->save();
        Layout::reset();
        Layout::load('default')->save();

        self::assertSame(1, $calls);
        self::assertSame(['speed' => 10], $this->savedParticles('default')['vendorslider-1']);
        self::assertSame([LegacyContentMigration::ID => 1, 'vendor.slider' => 1], $this->savedFile('default')['migrations']);
    }

    public function testAFailingMigrationLeavesTheParticleAndIsRetried(): void
    {
        $this->registerMigration(new CallbackParticleMigration('test.broken', 1, ['swiper'], static function (): array {
            throw new \RuntimeException('Broken migration');
        }));
        $log = ini_set('error_log', $this->site . '/cache/error.log');
        try {
            $this->layout('default', [$this->particle('swiper-1', 'swiper', self::LEGACY)])->save();
        } finally {
            ini_set('error_log', (string) $log);
        }

        $saved = $this->savedParticles('default');
        self::assertSame('joomla.articles', $saved['swiper-1']['content']['source'], 'The other migrations ran.');
        self::assertSame([LegacyContentMigration::ID => 1], $this->savedFile('default')['migrations'], 'The failed migration is not marked as applied.');
        self::assertStringContainsString('Genesis particle migration: Broken migration', (string) file_get_contents($this->site . '/cache/error.log'));
    }

    public function testParticlesInheritingTheLegacySourceFromTheParticleDefaults(): void
    {
        $this->siteFile('theme/config/default/particles/swiper.yaml', Yaml::dump(self::LEGACY, 10));

        $this->layout('default', [
            // Own legacy setting over the inherited legacy source: stored with the inherited filters.
            $this->particle('swiper-1', 'swiper', ['article' => ['limit' => ['total' => '4']]]),
            // Nothing of its own: keeps following the particle defaults.
            $this->particle('swiper-2', 'swiper', ['class' => 'z']),
        ])->save();

        $saved = $this->savedParticles('default');
        self::assertSame(['class' => 'z'], $saved['swiper-2']);
        self::assertSame('joomla.articles', $saved['swiper-1']['content']['source']);
        self::assertSame('3,5', $saved['swiper-1']['content']['categories'], 'The inherited filters.');
        self::assertSame(4, $saved['swiper-1']['content']['limit'], 'Its own limit.');
        self::assertArrayNotHasKey('article', $saved['swiper-1']);
        $merged = array_replace_recursive(self::LEGACY, ['article' => ['limit' => ['total' => '4']]]);
        self::assertEquals($this->query($merged), $this->query(array_replace_recursive(self::LEGACY, $saved['swiper-1'])), 'The same articles with the particle defaults.');
    }

    public function testParticlesInheritedFromAnotherOutline(): void
    {
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        // The base outline's layout written before migrations existed (never saved since).
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump(LayoutReader::store(['name' => 'default'], [
            $this->section('mainbar', [$this->particle('swiper-1', 'swiper', self::LEGACY)]),
        ]), 20));

        // The blog layout inherits the particle of the base outline: its settings are not stored
        // in the blog layout, saving it changes nothing of them.
        $inherit = ['outline' => 'default', 'include' => ['attributes'], 'particle' => 'swiper-1'];
        $this->layout('blog', [$this->particle('swiper-9', 'swiper', self::LEGACY, $inherit)])->save();
        $content = array_values($this->savedFile('blog')['content'])[0] ?? [];
        self::assertSame($inherit, $content['inherit'] ?? null, 'The inheritance is kept.');
        self::assertArrayNotHasKey('attributes', $content);

        // Until the base outline is saved, the inherited legacy settings are mapped at render.
        Layout::reset();
        $particle = Layout::instance('blog')->find('swiper-9', false);
        $settings = json_decode((string) json_encode($particle->attributes), true);
        self::assertSame('joomla', $settings['source'] ?? null);
        self::assertEquals($this->query(self::LEGACY), $this->query($settings), 'legacy() is the fallback.');

        // Saving the base outline migrates the particle the blog outline inherits.
        Layout::reset();
        Layout::load('default')->save();
        Layout::reset();
        $particle = Layout::instance('blog')->find('swiper-9', false);
        $settings = json_decode((string) json_encode($particle->attributes), true);
        self::assertArrayNotHasKey('source', $settings);
        self::assertSame('joomla.articles', $settings['content']['source'] ?? null);
        self::assertEquals($this->query(self::LEGACY), $this->query($settings));
    }
    public function testImportedOutlinesAreMigrated(): void
    {
        $legacyLayout = Yaml::dump(LayoutReader::store(['name' => 'default'], [
            $this->section('mainbar', [$this->particle('swiper-1', 'swiper', self::LEGACY + ['class' => 'imported'])]),
        ]), 20);
        $currentLayout = Yaml::dump(LayoutReader::store(['name' => 'default'], [
            $this->section('mainbar', [$this->particle('logo-1', 'logo', ['image' => 'x.png'])]),
        ]), 20);
        $folder = $this->archiveFolder([
            'export.yaml' => "genesis:\n  version: 1\nplatform:\n  name: test\n",
            'outlines/default/layout.yaml' => $legacyLayout,
            'outlines/default/particles/swiper.yaml' => Yaml::dump(self::LEGACY, 10),
            'outlines/default/particles/logo.yaml' => "image: logo.png\n",
            // Overrides one legacy filter of the base outline's legacy source.
            'outlines/blog/index.yaml' => "name: blog\n",
            'outlines/blog/particles/swiper.yaml' => Yaml::dump(['article' => ['filter' => ['categories' => '8']]], 10),
            // Only inherits: unchanged.
            'outlines/news/index.yaml' => "name: news\n",
            'outlines/news/particles/swiper.yaml' => "class: news\n",
            'outlines/news/layout.yaml' => $currentLayout,
        ]);

        $result = (new Importer($folder))->all();
        self::assertSame(['blog', 'default', 'news'], self::sorted($result['outlines']));

        $config = $this->site . '/theme/config';
        // The layout, with a marker.
        $settings = $this->savedParticles('default')['swiper-1'];
        self::assertSame('imported', $settings['class']);
        self::assertSame('joomla.articles', $settings['content']['source']);
        self::assertArrayNotHasKey('source', $settings);
        self::assertSame([LegacyContentMigration::ID => 1], $this->savedFile('default')['migrations']);

        // The particle defaults.
        $defaults = Yaml::parseFile("{$config}/default/particles/swiper.yaml");
        self::assertSame('joomla.articles', $defaults['content']['source']);
        self::assertArrayNotHasKey('source', $defaults);
        $blog = Yaml::parseFile("{$config}/blog/particles/swiper.yaml");
        self::assertSame(['source' => 'joomla.articles', 'categories' => '8'], array_intersect_key($blog['content'], ['source' => 1, 'categories' => 1]), 'The override with the inherited legacy source.');
        self::assertEquals(
            $this->query(array_replace_recursive(self::LEGACY, ['article' => ['filter' => ['categories' => '8']]])),
            $this->query(array_replace_recursive($defaults, $blog)),
            'The blog outline shows the same articles.'
        );

        // Files without legacy settings keep their bytes.
        self::assertStringEqualsFile("{$config}/news/particles/swiper.yaml", "class: news\n");
        self::assertStringEqualsFile("{$config}/default/particles/logo.yaml", "image: logo.png\n");
        self::assertStringEqualsFile("{$config}/news/layout.yaml", $currentLayout);
    }

    public function testTheRegistry(): void
    {
        $registry = new ParticleMigrationRegistry();
        $step = static fn (string $id, int $version, array $particles = ['*']) => new CallbackParticleMigration($id, $version, $particles, static fn (string $t, array $s): array => $s);
        $registry->register($step('b.chain', 2, ['swiper']))->register($step('b.chain', 1, ['swiper']))->register($step('a.all', 1));

        self::assertSame(['a.all' => 1, 'b.chain' => 2], $registry->versions());
        self::assertTrue($registry->isCurrent(['a.all' => 1, 'b.chain' => 2, 'removed.theme' => 4]));
        self::assertFalse($registry->isCurrent(['a.all' => 1, 'b.chain' => 1]));
        self::assertSame([['b.chain', 1], ['b.chain', 2], ['a.all', 1]], array_map(static fn ($m) => [$m->id(), $m->version()], $registry->pending('swiper')), 'Chains in registration order, steps by version.');
        self::assertSame([['b.chain', 2]], array_map(static fn ($m) => [$m->id(), $m->version()], $registry->pending('swiper', ['a.all' => 1, 'b.chain' => 1])));
        self::assertSame([['a.all', 1]], array_map(static fn ($m) => [$m->id(), $m->version()], $registry->pending('logo')));

        foreach ([[$step('b.chain', 1, ['swiper']), 'already registered'], [$step('bad id!', 1), 'Invalid particle migration id'], [$step('x', 0), 'version must be 1'], [$step('x', 1, []), 'applies to no particle'], [$step('x', 1, ['../x']), 'invalid particle type']] as [$migration, $message]) {
            try {
                $registry->register($migration);
                self::fail($message);
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testTheLegacyMigrationOnItsOwn(): void
    {
        $migration = new LegacyContentMigration($this->genesis);
        $context = new ParticleMigrationContext('default');
        $unchanged = ['class' => 'x'];

        self::assertSame($unchanged, $migration->migrate('swiper', $unchanged, $context));
        self::assertSame(self::LEGACY, $migration->migrate('logo', self::LEGACY, $context), 'A particle without legacy_content.');
        self::assertSame(self::LEGACY, $migration->migrate('../swiper', self::LEGACY, $context), 'Invalid particle names.');
        $migrated = $migration->migrate('swiper', self::LEGACY, $context);
        self::assertSame($migrated, $migration->migrate('swiper', $migrated, $context), 'Idempotent.');
    }

    // ---------------------------------------------------------------- helpers

    private function registerMigration(CallbackParticleMigration $migration): void
    {
        $this->genesis['events']->addListener('particles.migrations', static function ($event) use ($migration): void {
            $event['registry']->register($migration);
        });
        // The registry is built once per request: a new one, as on the next request.
        unset($this->genesis['particle_migrations']);
        $this->genesis['particle_migrations'] = static fn ($c) => new ParticleMigrator($c);
    }

    /**
     * @param list<array<string, mixed>> $particles
     */
    private function layout(string $name, array $particles): Layout
    {
        return new Layout($name, json_decode((string) json_encode([$this->section('mainbar', $particles)]), false));
    }

    /**
     * @param list<array<string, mixed>> $children
     * @return array<string, mixed>
     */
    private function section(string $id, array $children): array
    {
        return ['id' => $id, 'type' => 'section', 'subtype' => $id, 'title' => ucfirst($id), 'attributes' => ['boxed' => ''], 'children' => [
            ['id' => "{$id}-grid", 'type' => 'grid', 'subtype' => 'grid', 'attributes' => [], 'children' => [
                ['id' => "{$id}-block", 'type' => 'block', 'subtype' => 'block', 'attributes' => ['size' => 100], 'children' => $children],
            ]],
        ]];
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed>|null $inherit
     * @return array<string, mixed>
     */
    private function particle(string $id, string $subtype, array $attributes, ?array $inherit = null): array
    {
        $particle = ['id' => $id, 'type' => 'particle', 'subtype' => $subtype, 'title' => ucfirst($subtype), 'attributes' => $attributes ?: new \stdClass()];
        if ($inherit) {
            $particle['inherit'] = $inherit;
        }

        return $particle;
    }

    /**
     * @return array<string, mixed> particle id => attributes
     */
    private function attributes(Layout $layout): array
    {
        $result = [];
        foreach ($layout->particleItems() as $item) {
            $result[$item->id] = json_decode((string) json_encode($item->attributes), true);
        }

        return $result;
    }

    private function layoutFile(string $outline): string
    {
        return $this->site . "/theme/config/{$outline}/layout.yaml";
    }

    /**
     * @return array<string, mixed>
     */
    private function savedFile(string $outline): array
    {
        return Yaml::parseFile($this->layoutFile($outline));
    }

    /**
     * The stored attributes of the particles of a saved layout (as read by the layout).
     *
     * @return array<string, mixed>
     */
    private function savedParticles(string $outline): array
    {
        $result = [];
        foreach (LayoutReader::read($this->layoutFile($outline)) as $key => $section) {
            if ($key === 'preset' || $key === 'migrations') {
                continue;
            }
            $layout = new Layout('read', [$section]);
            foreach ($this->attributes($layout) as $id => $attributes) {
                // The reader adds enabled: 1.
                unset($attributes['enabled']);
                $result[$id] = $attributes;
            }
        }

        return $result;
    }

    /**
     * The query the Swiper template runs for these settings.
     *
     * @param array<string, mixed> $settings
     */
    private function query(array $settings): ContentQuery
    {
        return ContentQuery::fromArray($this->genesis['content']->legacy($settings, [], self::SWIPER_DEFAULTS));
    }

    /**
     * @param array<string, string> $entries
     */
    private function archiveFolder(array $entries): string
    {
        $folder = $this->site . '/cache/import';
        foreach ($entries as $name => $contents) {
            $this->siteFile('cache/import/' . $name, $contents);
        }

        return $folder;
    }

    /**
     * @param string[] $values
     * @return string[]
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
