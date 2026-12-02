<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Swiper Carousel: slides (image, title, description, button) and the
 * Swiper settings as data attributes; swiper.css and swiper.js assets.
 */
final class SwipercarouselOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['swipercarousel'];

    private const SWIPER = "//div[@id='g-swipercarousel-swipercarousel-1']";

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(): array
    {
        return [
            ['title' => 'One', 'desc' => 'First slide', 'image' => '/images/1.jpg', 'link' => 'https://example.com/1', 'linktext' => 'Read', 'buttontarget' => '_blank', 'buttonclass' => 'button-big', 'class' => 'slide-a'],
            ['title' => 'Off', 'disable' => true],
            ['title' => '<b>Two</b>', 'image' => '/images/2.jpg', 'link' => '/two', 'linktext' => 'More'],
            ['desc' => 'Text only'],
        ];
    }

    public function testDefaults(): void
    {
        $out = $this->renderParticle('swipercarousel', ['items' => self::items()]);

        $swiper = $out->one(self::SWIPER);
        foreach (['g-swipercarousel', 'swiper', 'g-swipercarousel-fullwidth', 'has-color-overlay'] as $class) {
            self::assertHasClass($class, $swiper);
        }
        $data = ['data-slides-per-view' => '1', 'data-navigation' => 'disable', 'data-pagination' => 'enable', 'data-loop' => 'enable', 'data-autoplay' => 'disable', 'data-autoplay-delay' => '5000', 'data-pause-on-hover' => 'enable', 'data-speed' => '500', 'data-effect' => 'slide', 'data-auto-height' => 'false'];
        foreach ($data as $attribute => $value) {
            self::assertSame($value, $swiper->getAttribute($attribute), $attribute);
        }
        self::assertSame(0, $out->count(self::SWIPER . '/div[@class="swiper-navigation"]'), 'Navigation is disabled by default.');
        self::assertSame(1, $out->count(self::SWIPER . '/div[@class="swiper-pagination"]'));
        self::assertSame([], $out->inlineStyles(), 'No footer shadow by default.');
        self::assertScriptAdded($out, 'js/swiper.js');
        self::assertNotEmpty(array_filter($out->styles(), static fn (string $url): bool => str_ends_with(strtok($url, '?'), '/css/swiper.css')), 'swiper.css: ' . implode(', ', $out->styles()));

        $items = $out->all(self::SWIPER . '/div[contains(@class, "g-swipercarousel-item ")]');
        self::assertCount(3, $items, 'Disabled slides are skipped.');
        self::assertHasClass('slide-a', $items[0]);
        $image = $out->one('(//div[@class="g-swipercarousel-item-img"])[1]/img');
        self::assertSame('/images/1.jpg', $image->getAttribute('src'));
        self::assertSame('One', $image->getAttribute('alt'));
        self::assertSame('eager', $image->getAttribute('loading'));
        self::assertSame('high', $image->getAttribute('fetchpriority'));
        $second = $out->one('(//div[@class="g-swipercarousel-item-img"])[2]/img');
        self::assertSame('lazy', $second->getAttribute('loading'));
        self::assertFalse($second->hasAttribute('fetchpriority'));
        self::assertSame('Two', $second->getAttribute('alt'), 'Alt is the title without markup.');

        self::assertSame(['One', 'Two'], self::texts($out, '//h1[@class="g-swipercarousel-item-title"]'));
        self::assertSame(['First slide', 'Text only'], self::texts($out, '//div[@class="g-swipercarousel-item-desc"]'));
        self::assertSame(0, $out->count('//h2[contains(@class, "g-swipercarousel-item-desc")]'), 'The description is not a heading.');
        $button = $out->one('(//div[@class="g-swipercarousel-item-link"])[1]/a');
        self::assertSame('https://example.com/1', $button->getAttribute('href'));
        self::assertSame('_blank', $button->getAttribute('target'));
        self::assertSame('noopener noreferrer', $button->getAttribute('rel'));
        self::assertSame('g-swipercarousel-item-button button button-big', $button->getAttribute('class'));
        self::assertSame('Read', RenderedParticle::normalize($button->textContent));
        $more = $out->one('(//div[@class="g-swipercarousel-item-link"])[2]/a');
        self::assertSame('_self', $more->getAttribute('target'));
        self::assertFalse($more->hasAttribute('rel'));
        // Collection item defaults (button-outline) are stored by the admin when an item is added; an item without the key gets no extra class.
        self::assertSame(['g-swipercarousel-item-button', 'button'], self::classes($more));
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('swipercarousel', [
            'title' => 'Slides', 'displayitems' => 3, 'nav' => 'enable', 'dots' => 'disable', 'loop' => 'disable', 'autoplay' => 'enable',
            'autoplaySpeed' => 2500, 'effect' => 'fade', 'imageOverlay' => 'disable', 'width' => 'g-swipercarousel-boxed',
            'prevText' => 'Back', 'nextText' => 'On', 'footerShadow' => 'enable', 'footerShadowColor' => '#123456', 'class' => 'my-swiper',
            'items' => self::items(),
        ]);

        self::assertHasClass('my-swiper', $out->one("//div[@id='swipercarousel-1-particle']/div"));
        self::assertSame('Slides', $out->text('//h2[@class="g-title"]'));
        $swiper = $out->one(self::SWIPER);
        self::assertHasClass('g-swipercarousel-boxed', $swiper);
        self::assertNotHasClass('has-color-overlay', $swiper);
        foreach (['data-slides-per-view' => '3', 'data-navigation' => 'enable', 'data-pagination' => 'disable', 'data-loop' => 'disable', 'data-autoplay' => 'enable', 'data-autoplay-delay' => '2500', 'data-effect' => 'fade', 'data-auto-height' => 'true'] as $attribute => $value) {
            self::assertSame($value, $swiper->getAttribute($attribute), $attribute);
        }
        self::assertSame('Back', $out->text('//button[@class="swiper-button-prev"]'));
        self::assertSame('On', $out->text('//button[@class="swiper-button-next"]'));
        self::assertSame(0, $out->count('//div[@class="swiper-pagination"]'));

        $styles = implode("\n", $out->inlineStyles());
        self::assertStringContainsString('#g-swipercarousel-swipercarousel-1 .g-swipercarousel-item-img::after', $styles);
        self::assertStringContainsString('linear-gradient(rgba(0, 0, 0, 0), #123456)', $styles);

        $icons = $this->renderParticle('swipercarousel', ['nav' => 'enable']);
        self::assertSame('fa fa-chevron-left', $icons->attr('//button[@class="swiper-button-prev"]/i', 'class'), 'Default arrow icons.');
    }

    public function testInvalidValues(): void
    {
        $out = $this->renderParticle('swipercarousel', ['displayitems' => 'all', 'nav' => 'sometimes', 'width' => '', 'items' => [[], 'x', ['title' => 'T', 'link' => '']]]);

        self::assertSame(1, $out->count('//div[contains(@class, "g-swipercarousel-item ")]'));
        self::assertSame(0, $out->count('//div[@class="swiper-navigation"] | //div[@class="g-swipercarousel-item-link"] | //img'));
        self::assertHasClass('g-swipercarousel-fullwidth', $out->one(self::SWIPER), 'Empty width: full width.');
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('swipercarousel', [
            'class' => self::XSS_ATTR_ONLY, 'displayitems' => self::XSS_ATTR, 'nav' => self::XSS_ATTR_ONLY, 'effect' => self::XSS_ATTR,
            'width' => self::XSS_ATTR_ONLY, 'autoplaySpeed' => self::XSS_ATTR, 'footerShadow' => 'enable', 'footerShadowColor' => '</style>' . self::XSS_SCRIPT,
            'items' => [['title' => self::XSS_ATTR_ONLY, 'image' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'buttontarget' => self::XSS_ATTR_ONLY, 'buttonclass' => self::XSS_ATTR, 'class' => self::XSS_ATTR_ONLY, 'linktext' => 'L']],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//div[@class="g-swipercarousel-item-link"]/a', 'href'));
        foreach ($out->inlineStyles() as $style) {
            self::assertStringNotContainsString('</style>', $style, 'The shadow colour cannot close the style element.');
            self::assertStringNotContainsString('<script', $style);
        }

        $js = $this->renderParticle('swipercarousel', ['items' => [['title' => 'T', 'link' => self::XSS_URL, 'linktext' => 'L']]]);
        self::assertJavascriptUrlKept($js, '//div[@class="g-swipercarousel-item-link"]/a/@href');

        $raw = $this->renderParticle('swipercarousel', ['nav' => 'enable', 'prevText' => '<b class="p">P</b>', 'title' => '<em class="t">T</em>', 'items' => [['title' => '<b class="it">I</b>', 'desc' => '<q class="d">D</q>', 'link' => '/x', 'linktext' => '<span class="l">L</span>']]]);
        self::assertRawHtmlField($raw, '//h2/em[@class="t"]');
        self::assertRawHtmlField($raw, '//h1/b[@class="it"]', 'Slide title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@class="g-swipercarousel-item-desc"]/q[@class="d"]', 'Description (textarea) is HTML.');
        self::assertRawHtmlField($raw, '//a/span[@class="l"]', 'Link text accepts HTML by design.');
        self::assertRawHtmlField($raw, '//button/b[@class="p"]', 'Arrow texts accept HTML (icons) by design.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('swipercarousel', ['effect' => 'fade', 'items' => [['title' => 'Default']]]);
        $this->configureParticle('swipercarousel', ['items' => [['title' => 'Outline']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('swipercarousel'), '//h1'));
        $outline = $this->renderParticle('swipercarousel', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//h1'));
        self::assertSame('fade', $outline->attr(self::SWIPER, 'data-effect'));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('swipercarousel', ['content' => ['source' => 'joomla.articles'], 'items' => [['title' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//h1'));

        $provider = $this->useProvider([FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry']), FakeContentProvider::item(2)]);
        $out = $this->renderIsolated('swipercarousel', ['content' => self::cmsSource(['limit' => 2, 'readmore' => 'Discover'])]);

        self::assertSame(['Tom & Jerry', 'CMS Title 2'], self::texts($out, '//h1'));
        self::assertSame('Tom & Jerry', $out->attr('(//img)[1]', 'alt'), 'HTML-safe CMS titles are not escaped twice in alt.');
        self::assertSame('/images/cms-1.jpg', $out->attr('(//img)[1]', 'src'));
        // The excerpt is HTML (<p>): it stays inside the description (a <div>, no longer an <h2> the parser closes).
        self::assertStringContainsString('CMS excerpt 1', $out->text('(//div[@class="g-swipercarousel-item-content"])[1]'));
        self::assertStringContainsString('CMS excerpt 1', $out->text('(//div[@class="g-swipercarousel-item-desc"])[1]'));
        self::assertSame('Discover', $out->text('(//div[@class="g-swipercarousel-item-link"])[1]/a'));
        self::assertSame('/posts/cms-1', $out->attr('(//div[@class="g-swipercarousel-item-link"])[1]/a', 'href'));
        self::assertQuery($provider, ['limit' => 2]);
        self::assertTemplateIsPlatformNeutral('swipercarousel');
    }
}
