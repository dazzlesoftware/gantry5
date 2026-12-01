<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Content Carousel: slides with background image, title, text and a
 * Bootstrap button; carousel settings for genesis-contentcarousel.js.
 */
final class ContentcarouselOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['contentcarousel'];

    private const ROOT = "//div[@id='contentcarousel-1-particle']/div[contains(@class, 'g-content-carousel')]";

    public function testDefaults(): void
    {
        $out = $this->renderParticle('contentcarousel');

        $root = $out->one(self::ROOT);
        self::assertNotHasClass('g-content-carousel-pro', $root);
        foreach (['data-autoplay' => 'enable', 'data-pause-hover' => 'enable', 'data-loop' => 'enable', 'data-randomize' => 'disable', 'data-interval' => '5000', 'data-speed' => '500'] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        foreach (['--gcc-height:480px', '--gcc-title-color:#ffffff', '--gcc-title-size:42px', '--gcc-content-size:18px', '--gcc-overlay:rgba(0,0,0,0.45)'] as $declaration) {
            self::assertStringContainsString($declaration, $root->getAttribute('style'));
        }
        self::assertSame(1, $out->count(self::ROOT . '/button[@data-carousel-prev]'));
        self::assertSame(1, $out->count(self::ROOT . '/button[@data-carousel-next]'));
        self::assertSame(1, $out->count(self::ROOT . '/div[@data-carousel-dots]'));
        self::assertSame(0, $out->count('//div[contains(@class, "g-genesis-carousel-slide")]'));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertScriptAdded($out, 'js/genesis-contentcarousel.js');
    }

    public function testSlides(): void
    {
        $out = $this->renderParticle('contentcarousel', ['alignment' => 'left', 'slides' => [
            ['title' => 'One', 'content' => '<p>First</p>', 'background' => '/images/one.jpg', 'buttontext' => 'Go', 'buttonlink' => '/one', 'buttonstyle' => 'danger'],
            ['title' => 'Hidden', 'disable' => true],
            ['title' => 'Two', 'buttontext' => 'More'],
            ['content' => 'Only text'],
        ]]);

        $slides = $out->all('//div[contains(@class, "g-genesis-carousel-slide")]');
        self::assertCount(3, $slides, 'Disabled slides are skipped.');
        foreach ($slides as $slide) {
            self::assertHasClass('text-left', $slide);
        }
        self::assertSame("background-image:url('/images/one.jpg')", $slides[0]->getAttribute('style'));
        self::assertFalse($slides[1]->hasAttribute('style'));
        self::assertSame(['One', 'Two'], self::texts($out, '//div[@class="g-genesis-carousel-content"]/h2'));
        self::assertSame('First', $out->text('(//div[@class="g-genesis-carousel-content"])[1]/div/p'));
        $button = $out->one('(//div[@class="g-genesis-carousel-content"])[1]/a');
        self::assertSame('btn btn-danger', $button->getAttribute('class'));
        self::assertSame('/one', $button->getAttribute('href'));
        self::assertSame('Go', RenderedParticle::normalize($button->textContent));
        $default = $out->one('(//div[@class="g-genesis-carousel-content"])[2]/a');
        self::assertSame('btn btn-primary', $default->getAttribute('class'), 'Button style defaults to primary.');
        self::assertSame('#', $default->getAttribute('href'), 'A button without link points to #.');
        self::assertSame(0, $out->count('(//div[@class="g-genesis-carousel-content"])[3]/h2 | (//div[@class="g-genesis-carousel-content"])[3]/a'));
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('contentcarousel', ['autoplay' => 'disable', 'loop' => 'disable', 'randomize' => 'enable', 'interval' => 3000, 'speed' => 800, 'height' => 300, 'arrows' => 'disable', 'bullets' => 'disable', 'class' => 'my-cc']);

        $root = $out->one(self::ROOT);
        self::assertHasClass('my-cc', $root);
        foreach (['data-autoplay' => 'disable', 'data-loop' => 'disable', 'data-randomize' => 'enable', 'data-interval' => '3000', 'data-speed' => '800'] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute));
        }
        self::assertStringContainsString('--gcc-height:300px', $root->getAttribute('style'));
        self::assertSame(0, $out->count('//button | //div[@data-carousel-dots]'));
    }

    public function testInvalidSlides(): void
    {
        $out = $this->renderParticle('contentcarousel', ['height' => 'tall', 'slides' => [[], 'x', ['title' => 'T', 'buttonstyle' => 'rainbow', 'buttontext' => 'B']]]);

        self::assertSame(1, $out->count('//div[contains(@class, "g-genesis-carousel-slide")]'));
        self::assertSame('btn btn-rainbow', $out->attr('//a', 'class'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('contentcarousel', [
            'class' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'autoplay' => self::XSS_ATTR_ONLY, 'interval' => self::XSS_ATTR,
            'titlecolor' => self::XSS_ATTR_ONLY, 'overlay' => self::XSS_ATTR,
            'slides' => [['title' => 'T', 'background' => "x') ; background:url('" . self::XSS_ATTR, 'buttontext' => self::XSS_SCRIPT, 'buttonlink' => self::XSS_ATTR, 'buttonstyle' => self::XSS_ATTR_ONLY]],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//a'), 'Button text is plain text.');
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));

        $js = $this->renderParticle('contentcarousel', ['slides' => [['title' => 'T', 'buttontext' => 'B', 'buttonlink' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//a/@href');

        $raw = $this->renderParticle('contentcarousel', ['slides' => [['title' => '<em class="t">T</em>', 'content' => '<q class="c">C</q>']]]);
        self::assertRawHtmlField($raw, '//h2/em[@class="t"]', 'Slide title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@class="g-genesis-carousel-content"]/div/q[@class="c"]', 'Slide content (textarea) is HTML.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('contentcarousel', ['interval' => 7000, 'slides' => [['title' => 'Default']]]);
        $this->configureParticle('contentcarousel', ['slides' => [['title' => 'Outline']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('contentcarousel'), '//h2'));
        $outline = $this->renderParticle('contentcarousel', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//h2'));
        self::assertSame('7000', $outline->attr(self::ROOT, 'data-interval'));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('contentcarousel', ['content' => ['source' => 'joomla.articles'], 'slides' => [['title' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//h2'));

        $provider = $this->useProvider();
        $out = $this->renderIsolated('contentcarousel', ['content' => self::cmsSource(['limit' => 2, 'readmore' => 'Continue', 'length' => 5])]);

        self::assertSame(['CMS Title 1', 'CMS Title 2'], self::texts($out, '//h2'));
        self::assertSame("background-image:url('/images/cms-1.jpg')", $out->attr('(//div[contains(@class, "g-genesis-carousel-slide")])[1]', 'style'), 'Image as background.');
        self::assertSame('CMS e…', $out->text('(//div[@class="g-genesis-carousel-content"])[1]/div'), 'Plain text excerpt cut to content.length.');
        self::assertSame('Continue', $out->text('(//div[@class="g-genesis-carousel-content"])[1]/a'));
        self::assertSame('/posts/cms-1', $out->attr('(//div[@class="g-genesis-carousel-content"])[1]/a', 'href'));
        self::assertQuery($provider, ['limit' => 2]);

        $default = $this->renderIsolated('contentcarousel', ['content' => self::cmsSource()]);
        self::assertSame('Read More', $default->text('(//div[@class="g-genesis-carousel-content"])[1]/a'), 'Default read more label.');
        self::assertTemplateIsPlatformNeutral('contentcarousel');
    }
}
