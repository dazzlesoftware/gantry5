<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Image Carousel: a Bootstrap 5 carousel (indicators, items, controls) with
 * linked images and captions, layouts and the data-bs-* options.
 */
final class ImagecarouselOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['imagecarousel'];

    private const CAROUSEL = "//div[@id='g-imagecarousel-imagecarousel-1']";

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(): array
    {
        return [
            ['title' => 'One', 'subtitle' => 'Sub', 'description' => '<p>Desc</p>', 'image' => '/images/1.jpg', 'alt' => 'First image', 'link' => 'https://example.com/1', 'target' => '_blank', 'class' => 'slide-one'],
            ['title' => 'Off', 'image' => '/images/off.jpg', 'disable' => true],
            ['title' => '<b>Two</b>', 'image' => '/images/2.jpg', 'link' => '/two'],
            ['image' => '/images/3.jpg'],
        ];
    }

    public function testDefaultsAndBootstrapMarkup(): void
    {
        $out = $this->renderParticle('imagecarousel', ['items' => self::items()]);

        $section = $out->one("//div[@id='imagecarousel-1-particle']/section");
        self::assertHasClass('g-imagecarousel-overlay', $section);
        self::assertSame('--g-imagecarousel-height: 500px; --g-imagecarousel-fit: cover;', $section->getAttribute('style'));

        $carousel = $out->one(self::CAROUSEL);
        self::assertSame('carousel slide', $carousel->getAttribute('class'));
        self::assertSame('carousel', $carousel->getAttribute('data-bs-ride'));
        self::assertSame('4500', $carousel->getAttribute('data-bs-interval'));
        self::assertSame('hover', $carousel->getAttribute('data-bs-pause'));
        self::assertSame('true', $carousel->getAttribute('data-bs-wrap'));

        $indicators = $out->all(self::CAROUSEL . '/div[@class="carousel-indicators"]/button');
        $items = $out->all(self::CAROUSEL . '/div[@class="carousel-inner"]/article');
        self::assertCount(3, $items, 'Disabled items are skipped.');
        self::assertCount(3, $indicators, 'One indicator per item.');
        foreach ($indicators as $index => $indicator) {
            self::assertSame('#g-imagecarousel-imagecarousel-1', $indicator->getAttribute('data-bs-target'));
            self::assertSame((string) $index, $indicator->getAttribute('data-bs-slide-to'));
            self::assertSame('Slide ' . ($index + 1), $indicator->getAttribute('aria-label'));
            self::assertSame($index === 0, $indicator->getAttribute('class') === 'active' && $indicator->getAttribute('aria-current') === 'true');
            self::assertHasClass('carousel-item', $items[$index]);
            self::assertSame($index === 0, in_array('active', self::classes($items[$index]), true));
        }
        self::assertSame(1, $out->count('//article[contains(concat(" ", @class, " "), " active ")]'), 'Exactly one active item.');
        self::assertHasClass('slide-one', $items[0]);

        foreach (['prev' => 'Previous', 'next' => 'Next'] as $direction => $label) {
            $control = $out->one(self::CAROUSEL . "/button[@class='carousel-control-{$direction}']");
            self::assertSame('#g-imagecarousel-imagecarousel-1', $control->getAttribute('data-bs-target'));
            self::assertSame($direction, $control->getAttribute('data-bs-slide'));
            self::assertSame($label, $out->text(self::CAROUSEL . "/button[@class='carousel-control-{$direction}']/span[@class='visually-hidden']"));
        }

        $link = $out->one('//article[1]//a');
        self::assertSame('https://example.com/1', $link->getAttribute('href'));
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        $image = $out->one('//article[1]//a/img');
        self::assertSame('g-imagecarousel-image d-block w-100', $image->getAttribute('class'));
        self::assertSame('/images/1.jpg', $image->getAttribute('src'));
        self::assertSame('First image', $image->getAttribute('alt'));
        self::assertFalse($image->hasAttribute('loading'), 'The first image is not lazy.');
        self::assertSame('lazy', $out->attr('//article[2]//img', 'loading'));
        self::assertSame('Two', $out->attr('//article[2]//img', 'alt'), 'Alt falls back to the title without markup.');
        self::assertSame('_self', $out->attr('//article[2]//a', 'target'));
        self::assertFalse($out->one('//article[2]//a')->hasAttribute('rel'));
        self::assertSame(1, $out->count('//article[1]//a/span[@class="g-imagecarousel-overlay"]'));

        $caption = '//article[1]//div[@class="g-imagecarousel-caption carousel-caption"]';
        self::assertSame('One', $out->text("{$caption}/h3"));
        self::assertSame('Sub', $out->text("{$caption}/h4"));
        self::assertSame('Desc', $out->text("{$caption}/div/p"));
        self::assertSame(0, $out->count('//article[3]//div[contains(@class, "carousel-caption")] | //article[3]//a'), 'No caption or link without content.');

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(0, $out->count('//h2'), 'No title by default.');
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('imagecarousel', [
            'title' => 'Gallery', 'layout' => 'image', 'height' => 300, 'fit' => 'contain', 'autoplay' => 'disable', 'pause' => 'disable',
            'wrap' => 'disable', 'fade' => 'enable', 'controls' => 'disable', 'indicators' => 'disable', 'overlay' => 'disable', 'class' => 'my-ic', 'items' => self::items(),
        ]);

        $section = $out->one("//div[@id='imagecarousel-1-particle']/section");
        self::assertHasClass('g-imagecarousel-image', $section);
        self::assertHasClass('my-ic', $section);
        self::assertSame('--g-imagecarousel-height: 300px; --g-imagecarousel-fit: contain;', $section->getAttribute('style'));
        self::assertSame('Gallery', $out->text('//section/h2[@class="g-title"]'));
        $carousel = $out->one(self::CAROUSEL);
        self::assertSame('carousel slide carousel-fade', $carousel->getAttribute('class'));
        self::assertSame('false', $carousel->getAttribute('data-bs-ride'));
        self::assertSame('false', $carousel->getAttribute('data-bs-interval'));
        self::assertSame('false', $carousel->getAttribute('data-bs-pause'));
        self::assertSame('false', $carousel->getAttribute('data-bs-wrap'));
        self::assertSame(0, $out->count('//div[@class="carousel-indicators"] | //button | //span[@class="g-imagecarousel-overlay"] | //div[contains(@class, "carousel-caption")]'), 'Image layout: no captions; no controls, indicators or overlay.');

        $below = $this->renderParticle('imagecarousel', ['layout' => 'below', 'items' => self::items()]);
        self::assertSame(0, $below->count('//span[@class="g-imagecarousel-overlay"]'), 'Overlay only for the overlay and split layouts.');
        self::assertSame(2, $below->count('//div[contains(@class, "carousel-caption")]'));
    }

    public function testInvalidValuesAndEmptyItems(): void
    {
        $out = $this->renderParticle('imagecarousel', ['height' => '', 'interval' => 'soon', 'layout' => 'unknown', 'items' => [[], 'x', ['title' => 'Only title']]]);

        self::assertStringContainsString('--g-imagecarousel-height: 500px;', $out->attr("//div[@id='imagecarousel-1-particle']/section", 'style'), 'An empty height uses the default.');
        self::assertSame('soon', $out->attr(self::CAROUSEL, 'data-bs-interval'), 'Passed on as configured (Bootstrap falls back to its default).');
        self::assertSame(1, $out->count('//article'));
        self::assertSame(0, $out->count('//article//img'));
        self::assertSame('Only title', $out->text('//article//h3'));

        $empty = $this->renderParticle('imagecarousel');
        self::assertSame(0, $empty->count('//article | //div[@class="carousel-indicators"]/button'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('imagecarousel', [
            'class' => self::XSS_ATTR_ONLY, 'layout' => self::XSS_ATTR, 'height' => self::XSS_ATTR_ONLY, 'fit' => self::XSS_ATTR, 'interval' => self::XSS_ATTR_ONLY,
            'items' => [['title' => 'T', 'image' => self::XSS_ATTR, 'alt' => self::XSS_ATTR_ONLY, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR_ONLY]],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//article//a', 'href'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//article//img', 'alt'));

        $js = $this->renderParticle('imagecarousel', ['items' => [['title' => 'T', 'image' => self::XSS_URL, 'link' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//article//a/@href | //article//img/@src');

        $raw = $this->renderParticle('imagecarousel', ['title' => '<em class="t">T</em>', 'items' => [['title' => '<b class="it">I</b>', 'subtitle' => '<i class="s">S</i>', 'description' => '<q class="d">D</q>']]]);
        self::assertRawHtmlField($raw, '//h2/em[@class="t"]');
        self::assertRawHtmlField($raw, '//h3/b[@class="it"]', 'Item title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//h4/i[@class="s"]', 'Subtitle accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[contains(@class, "carousel-caption")]/div/q[@class="d"]', 'Description (textarea) is HTML.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('imagecarousel', ['interval' => 9000, 'items' => [['title' => 'Default', 'image' => '/d.jpg']]]);
        $this->configureParticle('imagecarousel', ['items' => [['title' => 'Outline', 'image' => '/o.jpg']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('imagecarousel'), '//h3'));
        $outline = $this->renderParticle('imagecarousel', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//h3'));
        self::assertSame('9000', $outline->attr(self::CAROUSEL, 'data-bs-interval'));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('imagecarousel', ['content' => ['source' => 'joomla.articles'], 'items' => [['title' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//h3'));

        $provider = $this->useProvider([FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry', 'image' => ['src' => '/t.jpg', 'alt' => '']]), FakeContentProvider::item(2)]);
        $out = $this->renderIsolated('imagecarousel', ['content' => self::cmsSource(['limit' => 2])]);

        self::assertSame(['Tom & Jerry', 'CMS Title 2'], self::texts($out, '//h3'));
        self::assertSame('Tom & Jerry', $out->attr('//article[1]//img', 'alt'), 'HTML-safe CMS titles are not escaped twice in alt.');
        self::assertSame('CMS alt 2', $out->attr('//article[2]//img', 'alt'));
        self::assertSame('/posts/cms-2', $out->attr('//article[2]//a', 'href'));
        self::assertSame('Category 2', $out->text('//article[2]//h4'));
        self::assertSame('CMS excerpt 2', $out->text('//article[2]//div[contains(@class, "carousel-caption")]/div'));
        self::assertSame(2, $out->count('//div[@class="carousel-indicators"]/button'));
        self::assertQuery($provider, ['limit' => 2]);
        self::assertTemplateIsPlatformNeutral('imagecarousel');
    }
}
