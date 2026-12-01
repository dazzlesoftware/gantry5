<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Accordion: manual items or CMS content, panels linked to their toggles,
 * first item open by default, style variables, heading tag.
 */
final class AccordionOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['accordion'];

    private const ROOT = "//div[@id='accordion-1-particle']/div[contains(concat(' ', @class, ' '), ' g-accordion ')]";

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(): array
    {
        return [
            ['title' => 'First', 'content' => '<p>One</p>'],
            ['title' => 'Hidden', 'content' => 'Nope', 'disable' => true],
            ['title' => 'Second', 'content' => '<p>Two</p>', 'visual' => 'icon', 'icon' => 'fa fa-star'],
            ['title' => 'Third', 'content' => '<p>Three</p>', 'visual' => 'image', 'image' => '/images/a.jpg', 'imagealt' => 'Alt three'],
        ];
    }

    public function testDefaultsRenderAnEmptyAccordionWithBlueprintStyles(): void
    {
        $out = $this->renderParticle('accordion');

        $root = $out->one(self::ROOT);
        self::assertSame('disable', $root->getAttribute('data-multi'));
        self::assertTrue($root->hasAttribute('data-accordion'));
        $style = $root->getAttribute('style');
        foreach (['--gacc-title-size:18px', '--gacc-title-color:#222222', '--gacc-title-bg:#f5f5f5', '--gacc-active-bg:#3366ff', '--gacc-header-padding:16px 20px', '--gacc-gap:10px', '--gacc-radius:4px', '--gacc-icon-rotate:90deg'] as $declaration) {
            self::assertStringContainsString($declaration, $style);
        }
        self::assertSame(0, $out->count('//*[contains(@class, "g-accordion-item")]'));
        self::assertSame(0, $out->count('//*[contains(@class, "g-title")]'));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertScriptAdded($out, 'js/genesis-accordion.js');
    }

    public function testManualItemsInOrderWithPanelsLinkedToToggles(): void
    {
        $out = $this->renderParticle('accordion', ['title' => 'FAQ', 'items' => self::items()]);

        self::assertSame('FAQ', $out->text(self::ROOT . '/h3[@class="g-title"]'));
        $items = $out->all(self::ROOT . '/div[contains(@class, "g-accordion-item")]');
        self::assertCount(3, $items, 'Disabled items are skipped.');
        self::assertSame(['First', 'Second', 'Third'], array_map(static fn (\DOMElement $item): string => RenderedParticle::normalize($item->getElementsByTagName('button')->item(0)->textContent), $items));

        foreach ($items as $index => $item) {
            $button = $out->xpath->query('./button', $item)->item(0);
            $panel = $out->xpath->query('./div[contains(@class, "g-accordion-panel")]', $item)->item(0);
            self::assertSame("g-accordion-accordion-1-{$index}", $panel->getAttribute('id'));
            self::assertSame($panel->getAttribute('id'), $button->getAttribute('aria-controls'));
            self::assertSame('button', $button->getAttribute('type'));
            self::assertSame($index === 0 ? 'true' : 'false', $button->getAttribute('aria-expanded'));
            self::assertSame($index !== 0, $panel->hasAttribute('hidden'));
        }
        self::assertSame(1, $out->count('//div[contains(@class, "is-open")]'), 'Exactly one item is open.');
        self::assertHasClass('is-open', $items[0]);
        self::assertSame('One', $out->text('//div[@id="g-accordion-accordion-1-0"]/div[@class="g-accordion-content"]/p'));

        // Visuals: icon and image (alt text, lazy loading).
        self::assertSame('fa fa-star', $out->attr('(//div[contains(@class, "g-accordion-item")])[2]//span[@class="g-accordion-title"]/i', 'class'));
        $image = $out->one('(//div[contains(@class, "g-accordion-item")])[3]//span[@class="g-accordion-title"]/img');
        self::assertSame('/images/a.jpg', $image->getAttribute('src'));
        self::assertSame('Alt three', $image->getAttribute('alt'));
        self::assertSame('lazy', $image->getAttribute('loading'));
    }

    public function testOptionsChangeIconsHeadingAndOpenState(): void
    {
        $out = $this->renderParticle('accordion', [
            'title' => 'FAQ', 'heading' => 'h5', 'openfirst' => 'closed', 'multiopen' => 'enable',
            'iconposition' => 'left', 'togglicon' => 'fa fa-plus', 'class' => 'my-acc', 'items' => self::items(),
        ]);

        $root = $out->one(self::ROOT);
        self::assertHasClass('my-acc', $root);
        self::assertSame('enable', $root->getAttribute('data-multi'));
        self::assertSame('FAQ', $out->text(self::ROOT . '/h5[@class="g-title"]'));
        self::assertSame(0, $out->count('//div[contains(@class, "is-open")]'), 'Closed: no item open.');
        self::assertSame(3, $out->count('//div[contains(@class, "g-accordion-panel")][@hidden]'));
        foreach ($out->all('//button[@data-accordion-toggle]') as $button) {
            self::assertHasClass('g-accordion-icon-left', $button);
            $first = $out->xpath->query('./*', $button)->item(0);
            self::assertSame('i', $first->nodeName, 'Left icon comes first.');
            self::assertSame('g-accordion-toggle-icon fa fa-plus', $first->getAttribute('class'));
        }
    }

    public function testItemsWithoutVisualDataOrKeysStillRender(): void
    {
        $out = $this->renderParticle('accordion', ['items' => [
            ['visual' => 'image'],
            ['title' => 'Icon', 'visual' => 'icon'],
            'not-an-item',
            [],
        ], 'titlefontsize' => 'abc', 'openfirst' => 'unknown']);

        self::assertSame(2, $out->count('//div[contains(@class, "g-accordion-item")]'), 'Empty and non-array items are dropped.');
        self::assertSame(0, $out->count('//span[@class="g-accordion-title"]/img | //span[@class="g-accordion-title"]/i'), 'No visual without its image or icon.');
        self::assertSame(0, $out->count('//div[contains(@class, "is-open")]'), 'Unknown openfirst value is not "open".');
    }

    public function testPayloadsInAttributesAreEscapedAndTextFieldsAreHtmlByDesign(): void
    {
        $out = $this->renderParticle('accordion', [
            'class' => self::XSS_ATTR_ONLY, 'multiopen' => self::XSS_ATTR, 'togglicon' => self::XSS_ATTR_ONLY,
            'iconposition' => self::XSS_ATTR_ONLY, 'titlefont' => self::XSS_ATTR, 'titlecolor' => self::XSS_ATTR,
            'headerpadding' => self::XSS_ATTR_ONLY, 'iconrotate' => self::XSS_ATTR,
            'items' => [
                ['title' => 'T', 'content' => 'C', 'visual' => 'icon', 'icon' => self::XSS_ATTR],
                ['title' => 'T', 'content' => 'C', 'visual' => 'image', 'image' => self::XSS_ATTR, 'imagealt' => self::XSS_ATTR_ONLY],
            ],
        ]);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//span[@class="g-accordion-title"]/img', 'alt'));
        self::assertSame(self::XSS_ATTR, $out->attr('//span[@class="g-accordion-title"]/i', 'class'));

        $raw = $this->renderParticle('accordion', ['title' => '<em class="t">T</em>', 'items' => [['title' => '<b class="it">I</b>', 'content' => '<div class="c">C</div>']]]);
        self::assertRawHtmlField($raw, self::ROOT . '/h3/em[@class="t"]', 'Accordion title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//span[@class="g-accordion-title"]/span/b[@class="it"]', 'Item title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@class="g-accordion-content"]/div[@class="c"]', 'Item content (textarea) is HTML.');
    }

    public function testHeadingOutsideTheBlueprintOptionsCannotInjectAttributes(): void
    {
        $out = $this->renderParticle('accordion', ['title' => 'FAQ', 'heading' => self::XSS_ATTR_ONLY]);

        self::assertNoInjectedMarkup($out);
        self::assertSame('FAQ', $out->text(self::ROOT . '/h3[@class="g-title"]'), 'Unknown heading values fall back to the blueprint default.');
    }

    public function testJavascriptImageUrlStaysInsideTheAttribute(): void
    {
        $out = $this->renderParticle('accordion', ['items' => [['title' => 'T', 'visual' => 'image', 'image' => self::XSS_URL]]]);

        self::assertJavascriptUrlKept($out, '//span[@class="g-accordion-title"]/img/@src');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('accordion', ['title' => 'Default FAQ', 'heading' => 'h2', 'items' => [['title' => 'Default item', 'content' => 'x']]]);
        $this->configureParticle('accordion', ['title' => 'Outline FAQ'], 'about');

        $default = $this->renderParticle('accordion');
        self::assertSame('Default FAQ', $default->text(self::ROOT . '/h2'));

        $outline = $this->renderParticle('accordion', [], 'about');
        self::assertSame('Outline FAQ', $outline->text(self::ROOT . '/h2'), 'Title overridden, heading inherited.');
        self::assertSame('Default item', $outline->text('//span[@class="g-accordion-title"]'), 'Items inherited.');
    }

    public function testCmsSourceWithoutProviderFallsBackToManualItems(): void
    {
        $out = $this->renderIsolated('accordion', ['content' => ['source' => 'joomla.articles'], 'items' => [['title' => 'Manual', 'content' => 'M']]]);

        self::assertSame('Manual', $out->text('//span[@class="g-accordion-title"]'), 'An unavailable source shows the manual items.');
    }

    public function testCmsSourceMapsTitleTextAndQuery(): void
    {
        $provider = $this->useProvider();
        $out = $this->renderIsolated('accordion', ['content' => self::cmsSource(['limit' => 2, 'orderby' => 'title', 'ordering' => 'ASC']), 'items' => [['title' => 'Manual']]]);

        self::assertSame(['CMS Title 1', 'CMS Title 2'], self::texts($out, '//span[@class="g-accordion-title"]'), 'CMS items replace the manual items.');
        self::assertSame('CMS excerpt 1', $out->text('//div[@id="g-accordion-accordion-1-0"]//p'));
        self::assertSame(0, $out->count('//span[@class="g-accordion-title"]/img'), 'Visual is mapped to none.');
        self::assertQuery($provider, ['limit' => 2, 'orderBy' => 'title', 'direction' => 'ASC']);
        self::assertTemplateIsPlatformNeutral('accordion');
    }
}
