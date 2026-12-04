<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Particles\Output\FakeContentProvider;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Theme particles saved with the former "Content Source: Joomla" select (source: joomla and the
 * old Joomla filters) show genesis.content.legacy()'s mapping in the admin forms: Content Source
 * "Joomla: Articles" with the old categories, limit, ordering... (Admin\Particles::
 * upgradeLegacyContent(), ContentManager::upgrade(), the blueprint's legacy_content). Saving the
 * form keeps the particle's content without choosing the source and categories again.
 *
 * Aeonix Swiper: legacy_content {defaults: {limit: 5, offset: 0, orderby: 'publish_up', ordering: 'ASC'}}.
 * Bastion Accordion: {settings: {categories: 'jcategories', limit: 'jarticles'}, defaults: {limit: 1, featured: 'exclude', ...}}.
 */
final class LegacyContentSourceFormTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin {
        nextRequest as protected doNextRequest;
    }

    private const LEGACY = [
        'source' => 'joomla',
        'article' => [
            'filter' => ['categories' => '3,5', 'articles' => '', 'featured' => 'exclude'],
            'limit' => ['total' => '2', 'start' => '1'],
            'sort' => ['orderby' => 'publish_up', 'ordering' => 'DESC'],
        ],
    ];

    /** What the form shows and posts for LEGACY (Aeonix Swiper). */
    private const CONTENT = [
        'source' => 'joomla.articles', 'categories' => '3,5', 'featured' => 'exclude', 'limit' => '2',
        'offset' => '1', 'orderby' => 'published', 'ordering' => 'DESC',
    ];

    protected function nextRequest(string $outline = 'default', ?string $theme = 'aeonix'): void
    {
        $this->doNextRequest($outline, $theme);
        // The Joomla articles provider (the test platform has no Joomla).
        $provider = new FakeContentProvider([], 'joomla.articles');
        $this->genesis['events']->addListener('content.providers', static function ($event) use ($provider): void {
            $event['registry']->register($provider);
        });
    }

    public function testTheLayoutParticleModalShowsTheJoomlaContentSource(): void
    {
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/swiper-1234', [
            'subtype' => 'swiper',
            'options' => self::LEGACY + ['class' => 'my-swiper'],
        ])->getContent();
        $posted = (new FormSubmission($html))->posted()['particles']['swiper'] ?? [];

        self::assertContent(self::CONTENT, $posted, 'The legacy settings are shown as the Joomla: Articles source.');
        self::assertSame('my-swiper', $posted['class'] ?? null, 'Other settings are unchanged.');
        self::assertArrayNotHasKey('source', $posted);

        // Applying the dialog keeps the content: the returned options select the same articles.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/swiper/validate', ['particles' => ['swiper' => $posted]]);
        self::assertTrue($json['success']);
        $options = $json['data']['options'];
        self::assertArrayNotHasKey('source', $options, 'The legacy source is not saved again.');
        self::assertArrayNotHasKey('filter', $options['article'] ?? []);
        self::assertEquals($this->query(self::LEGACY), $this->query($options), 'The saved settings select the same articles.');
    }

    public function testOtherLegacySettingNamesAndTheOldDefaults(): void
    {
        $this->nextRequest('default', 'bastion');
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/accordion-1234', [
            'subtype' => 'accordion',
            'options' => ['source' => 'joomla', 'jcategories' => '7', 'jintroimage' => 'enabled'],
        ])->getContent();
        $posted = (new FormSubmission($html))->posted()['particles']['accordion'] ?? [];

        // The accordion showed one article, without featured articles, published date ascending.
        self::assertContent(['source' => 'joomla.articles', 'categories' => '7', 'limit' => '1', 'featured' => 'exclude', 'orderby' => 'published', 'ordering' => 'ASC'], $posted);
    }

    public function testManualContentAndContentSourcesAreUnchanged(): void
    {
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/swiper-1234', [
            'subtype' => 'swiper',
            'options' => ['source' => 'particle', 'article' => self::LEGACY['article']],
        ])->getContent();
        $posted = (new FormSubmission($html))->posted()['particles']['swiper'] ?? [];
        self::assertSame('manual', $posted['content']['source'] ?? null);

        $this->nextRequest();
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/swiper-1234', [
            'subtype' => 'swiper',
            'options' => self::LEGACY + ['content' => ['source' => 'joomla.articles', 'categories' => '9', 'limit' => '4']],
        ])->getContent();
        $posted = (new FormSubmission($html))->posted()['particles']['swiper'] ?? [];
        self::assertSame(['joomla.articles', '9', '4'], [$posted['content']['source'] ?? null, $posted['content']['categories'] ?? null, $posted['content']['limit'] ?? null], 'A saved content source wins.');
    }

    public function testTheParticleSettingsPageShowsTheJoomlaContentSource(): void
    {
        $this->siteFile('theme/config/default/particles/swiper.yaml', Yaml::dump(self::LEGACY, 10));

        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/settings/particles/swiper')->getContent();
        $posted = (new FormSubmission($html))->posted()['particle'] ?? [];
        self::assertContent(self::CONTENT, $posted);

        // Saved as posted: the stored settings select the same articles, without the legacy source.
        $this->nextRequest();
        $response = $this->adminRequest('POST', 'configurations/default/settings/particles/swiper', ['particle' => $posted, '_end' => '1']);
        self::assertSame(200, $response->getStatusCode());
        $saved = Yaml::parseFile($this->site . '/theme/config/default/particles/swiper.yaml');
        self::assertArrayNotHasKey('source', $saved);
        self::assertSame('joomla.articles', $saved['content']['source'] ?? null);
        self::assertEquals($this->query(self::LEGACY), $this->query($saved));
    }

    /**
     * The layout manager posts the stored settings of particles whose dialog was never opened:
     * saving the layout stores them as the content source too (ParticleMigrator).
     */
    public function testSavingTheLayoutWithoutOpeningTheParticleStoresTheContentSource(): void
    {
        $particle = ['id' => 'swiper-1234', 'type' => 'particle', 'subtype' => 'swiper', 'title' => 'Swiper', 'attributes' => self::LEGACY + ['enabled' => 1, 'class' => 'my-swiper']];
        $layout = [['id' => 'mainbar', 'type' => 'section', 'subtype' => 'mainbar', 'title' => 'Mainbar', 'attributes' => ['boxed' => ''], 'children' => [
            ['id' => 'grid-1', 'type' => 'grid', 'subtype' => 'grid', 'attributes' => [], 'children' => [
                ['id' => 'block-1', 'type' => 'block', 'subtype' => 'block', 'attributes' => ['size' => 100], 'children' => [$particle]],
            ]],
        ]]];

        $this->nextRequest();
        $response = $this->adminRequest('POST', 'configurations/default/layout', ['layout' => json_encode($layout), 'preset' => json_encode(['name' => 'default'])], 'json');
        self::assertSame(200, $response->getStatusCode());

        $saved = Yaml::parseFile($this->site . '/theme/config/default/layout.yaml');
        $attributes = $saved['content']['swiper-1234']['attributes'] ?? [];
        self::assertArrayNotHasKey('source', $attributes);
        self::assertSame('my-swiper', $attributes['class'] ?? null);
        self::assertContent(['source' => 'joomla.articles', 'categories' => '3,5'], $attributes);
        self::assertEquals($this->query(self::LEGACY), $this->query($attributes), 'The saved settings select the same articles.');
        self::assertSame(['genesis.legacy_content' => 1], $saved['migrations'] ?? null);
    }

    public function testAnOutlineInheritingTheLegacySourceShowsItInItsOwnSettings(): void
    {
        $this->siteFile('theme/config/default/particles/swiper.yaml', Yaml::dump(self::LEGACY, 10));
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        $this->siteFile('theme/config/blog/particles/swiper.yaml', Yaml::dump(['class' => 'blog-swiper']));

        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/blog/settings/particles/swiper')->getContent();
        $form = new FormSubmission($html);
        $posted = $form->posted()['particle'] ?? [];
        self::assertSame('blog-swiper', $posted['class'] ?? null);
        self::assertArrayNotHasKey('content', $posted, 'The outline does not override the inherited settings.');
        self::assertSame(1, $form->xpath()->query("//select[@data-content-source]/option[@value='joomla.articles'][@selected]")->length, 'The inherited content source shown.');

        // An outline that saved the legacy source itself: its own settings are upgraded.
        $this->siteFile('theme/config/news/index.yaml', "name: news
");
        $this->siteFile('theme/config/news/particles/swiper.yaml', Yaml::dump(['class' => 'blog-swiper', 'source' => 'joomla', 'article' => ['limit' => ['total' => '3']]], 10));
        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/news/settings/particles/swiper')->getContent();
        $posted = (new FormSubmission($html))->posted()['particle'] ?? [];
        self::assertContent(['limit' => '3'] + self::CONTENT, $posted, 'The inherited filters with the outline\'s own.');
    }

    public function testTheMenuParticleModalShowsTheJoomlaContentSource(): void
    {
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'menu/particle', ['item' => json_encode(['particle' => 'swiper', 'options' => ['particle' => self::LEGACY]])])->getContent();
        $posted = (new FormSubmission($html))->posted()['particles']['swiper'] ?? [];
        self::assertContent(self::CONTENT, $posted);
    }

    /**
     * The posted content settings include these values.
     *
     * @param array<string, string> $expected
     * @param array<string, mixed> $posted the posted settings of the particle
     */
    private static function assertContent(array $expected, array $posted, string $message = ''): void
    {
        $actual = array_intersect_key((array) ($posted['content'] ?? []), $expected);
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual, $message);
    }

    /**
     * The query the Swiper template runs for these settings.
     *
     * @param array<string, mixed> $settings
     */
    private function query(array $settings): ContentQuery
    {
        return ContentQuery::fromArray($this->genesis['content']->legacy($settings, [], ['limit' => 5, 'offset' => 0, 'orderby' => 'publish_up', 'ordering' => 'ASC']));
    }
}
