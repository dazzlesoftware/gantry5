<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Dynamic Tabs: Bootstrap nav (tabs, pills, underline), one button per enabled
 * item and one panel per button, first one active.
 */
final class DynamictabsOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['dynamictabs'];

    private const ROOT = "//div[@id='dynamictabs-1-particle']/section";

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(): array
    {
        return [
            ['title' => 'Alpha', 'subtitle' => 'First', 'content' => '<p>A</p>', 'icon' => 'fa fa-a'],
            ['title' => 'Off', 'content' => 'X', 'enabled' => false],
            ['title' => 'Beta', 'content' => '<p>B</p>', 'image' => '/images/b.png', 'icon' => 'fa fa-ignored'],
            ['title' => 'Gamma', 'content' => '<p>C</p>'],
        ];
    }

    public function testDefaults(): void
    {
        $out = $this->renderParticle('dynamictabs');

        $root = $out->one(self::ROOT);
        self::assertSame('g-dynamic-tabs-dynamictabs-1', $root->getAttribute('id'));
        foreach (['g-dynamic-tabs', 'g-tabs-top', 'g-tabs-transition-fade'] as $class) {
            self::assertHasClass($class, $root);
        }
        self::assertTrue($root->hasAttribute('data-dynamic-tabs'));
        foreach (['--g-tabs-nav-width:25%', '--g-tabs-gap:8px', '--g-tabs-color:#333333', '--g-tabs-active-bg:#3366ff', '--g-tabs-content-padding:1.5rem'] as $declaration) {
            self::assertStringContainsString($declaration, $root->getAttribute('style'));
        }
        $nav = $out->one(self::ROOT . '//div[@role="tablist"]');
        foreach (['nav', 'nav-tabs', 'g-tabs-align-left', 'g-dynamic-tabs-nav'] as $class) {
            self::assertHasClass($class, $nav);
        }
        self::assertSame(0, $out->count('//button[@role="tab"]'));
        self::assertSame(0, $out->count('//h3'));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertScriptAdded($out, 'js/genesis-dynamictabs.js');
    }

    public function testManualItemsMatchTabsToPanels(): void
    {
        $out = $this->renderParticle('dynamictabs', ['title' => 'Tabs', 'items' => self::items()]);

        self::assertSame('Tabs', $out->text(self::ROOT . '/h3[@class="g-title"]'));
        $tabs = $out->all('//div[@role="tablist"]/button');
        $panels = $out->all('//div[contains(@class, "g-dynamic-tabs-panels")]/div[@role="tabpanel"]');
        self::assertCount(3, $tabs, 'Disabled items are skipped.');
        self::assertCount(3, $panels);
        self::assertSame(['AlphaFirst', 'Beta', 'Gamma'], self::texts($out, '//div[@role="tablist"]/button/span'));
        self::assertSame(['A', 'B', 'C'], self::texts($out, '//div[@role="tabpanel"]'));

        foreach ($tabs as $index => $tab) {
            self::assertHasClass('nav-link', $tab);
            self::assertSame('tab', $tab->getAttribute('role'));
            self::assertSame((string) $index, $tab->getAttribute('data-tab-index'));
            self::assertSame($index === 0 ? 'true' : 'false', $tab->getAttribute('aria-selected'));
            self::assertSame($index === 0, in_array('active', self::classes($tab), true));
            self::assertSame($index === 0, in_array('active', self::classes($panels[$index]), true));
            self::assertSame($index !== 0, $panels[$index]->hasAttribute('hidden'));
        }
        self::assertSame(1, $out->count('//button[contains(concat(" ", @class, " "), " active ")]'), 'Exactly one active tab.');

        self::assertSame('First', $out->text('//button[1]/span/small'));
        self::assertSame('fa fa-a', $out->attr('//div[@role="tablist"]/button[1]/i', 'class'));
        self::assertSame('/images/b.png', $out->attr('//div[@role="tablist"]/button[2]/img', 'src'));
        self::assertSame(0, $out->count('//div[@role="tablist"]/button[2]/i'), 'An image replaces the icon.');
    }

    public function testLayoutOptions(): void
    {
        $out = $this->renderParticle('dynamictabs', [
            'navposition' => 'left', 'alignment' => 'justified', 'style' => 'pills', 'transition' => 'slide',
            'navwidth' => 30, 'class' => 'my-tabs', 'items' => self::items(),
        ]);

        $root = $out->one(self::ROOT);
        foreach (['g-tabs-left', 'g-tabs-transition-slide', 'my-tabs'] as $class) {
            self::assertHasClass($class, $root);
        }
        self::assertStringContainsString('--g-tabs-nav-width:30%', $root->getAttribute('style'));
        $nav = $out->one('//div[@role="tablist"]');
        self::assertHasClass('nav-pills', $nav);
        self::assertHasClass('g-tabs-align-justified', $nav);
    }

    public function testInvalidItemsAndValues(): void
    {
        $out = $this->renderParticle('dynamictabs', ['navwidth' => 'wide', 'style' => '', 'items' => [[], 'x', ['content' => 'Only content'], ['title' => 'T']]]);

        self::assertSame(2, $out->count('//button[@role="tab"]'));
        self::assertSame(2, $out->count('//div[@role="tabpanel"]'));
        self::assertSame(1, $out->count('//button[contains(concat(" ", @class, " "), " active ")]'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('dynamictabs', [
            'class' => self::XSS_ATTR_ONLY, 'navposition' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'style' => self::XSS_ATTR_ONLY,
            'transition' => self::XSS_ATTR, 'navcolor' => self::XSS_ATTR, 'contentpadding' => self::XSS_ATTR_ONLY,
            'items' => [
                ['title' => self::XSS_SCRIPT, 'subtitle' => self::XSS_ATTR, 'icon' => self::XSS_ATTR_ONLY, 'content' => 'C'],
                ['title' => self::XSS_ATTR, 'image' => self::XSS_ATTR, 'content' => 'C'],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT . self::XSS_ATTR, $out->text('//div[@role="tablist"]/button[1]/span'), 'Tab titles are plain text.');
        self::assertStringContainsString('"><img', $out->attr('//div[@role="tablist"]/button[2]/img', 'src'), 'The image URL stays inside src.');

        $raw = $this->renderParticle('dynamictabs', ['title' => '<em class="t">T</em>', 'items' => [['title' => 'T', 'content' => '<div class="c">C</div>']]]);
        self::assertRawHtmlField($raw, self::ROOT . '/h3/em[@class="t"]', 'Title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@role="tabpanel"]/div[@class="c"]', 'Tab content (textarea) is HTML.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('dynamictabs', ['style' => 'underline', 'items' => [['title' => 'Default tab', 'content' => 'D']]]);
        $this->configureParticle('dynamictabs', ['items' => [['title' => 'Outline tab', 'content' => 'O']]], 'about');

        $default = $this->renderParticle('dynamictabs');
        self::assertSame(['Default tab'], self::texts($default, '//button[@role="tab"]'));

        $outline = $this->renderParticle('dynamictabs', [], 'about');
        self::assertSame(['Outline tab'], self::texts($outline, '//button[@role="tab"]'));
        self::assertHasClass('nav-underline', $outline->one('//div[@role="tablist"]'), 'Style inherited from the default outline.');
    }

    public function testCmsSourceWithoutProviderFallsBackToManualItems(): void
    {
        $out = $this->renderIsolated('dynamictabs', ['content' => ['source' => 'wordpress.post'], 'items' => [['title' => 'Manual', 'content' => 'M']]]);

        self::assertSame(['Manual'], self::texts($out, '//button[@role="tab"]'));
    }

    public function testCmsSourceMapsTitleCategoryAndText(): void
    {
        $provider = $this->useProvider([
            FakeContentProvider::item(1, ['title' => 'Q&amp;A &lt;tips&gt;']),
            FakeContentProvider::item(2),
        ]);
        $out = $this->renderIsolated('dynamictabs', ['content' => self::cmsSource(['limit' => 5, 'text' => 'content'])]);

        // CMS titles are HTML-safe; the tab prints plain text, so it must not escape them twice.
        self::assertSame('Q&A <tips>Category 1', $out->text('//div[@role="tablist"]/button[1]/span'));
        self::assertSame('Category 1', $out->text('//div[@role="tablist"]/button[1]/span/small'));
        self::assertSame(['CMS full text 1', 'CMS full text 2'], self::texts($out, '//div[@role="tabpanel"]'));
        self::assertQuery($provider, ['limit' => 5, 'withContent' => true]);
        self::assertTemplateIsPlatformNeutral('dynamictabs');
    }
}
