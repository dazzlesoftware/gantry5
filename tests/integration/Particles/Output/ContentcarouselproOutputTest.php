<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Content Carousel Pro: slides with media (image or lazy video iframe),
 * layout per slide, content colours and a button.
 */
final class ContentcarouselproOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['contentcarouselpro'];

    private const ROOT = "//div[@id='contentcarouselpro-1-particle']/div[contains(@class, 'g-content-carousel-pro')]";

    public function testDefaults(): void
    {
        $out = $this->renderParticle('contentcarouselpro');

        $root = $out->one(self::ROOT);
        self::assertHasClass('g-content-carousel', $root);
        self::assertTrue($root->hasAttribute('data-genesis-carousel'));
        foreach (['data-autoplay' => 'enable', 'data-loop' => 'enable', 'data-randomize' => 'disable', 'data-interval' => '5000', 'data-speed' => '600'] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        foreach (['--gcc-height:520px', '--gcc-pro-width:50%', '--gcc-arrow-color:#ffffff', '--gcc-arrow-bg:rgba(0,0,0,0.45)'] as $declaration) {
            self::assertStringContainsString($declaration, $root->getAttribute('style'));
        }
        self::assertSame(2, $out->count(self::ROOT . '/button'));
        self::assertSame(1, $out->count(self::ROOT . '/div[@data-carousel-dots]'));
        self::assertScriptAdded($out, 'js/genesis-contentcarousel.js');
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testSlidesWithMediaAndLayouts(): void
    {
        $out = $this->renderParticle('contentcarouselpro', ['slides' => [
            ['title' => 'Image', 'content' => '<p>I</p>', 'image' => '/images/i.jpg', 'layout' => 'media-left', 'contentbackground' => '#000000', 'contentcolor' => '#eeeeee', 'buttontext' => 'Go', 'buttonlink' => '/go'],
            ['title' => 'Off', 'disable' => true],
            ['title' => 'Video', 'video' => 'https://www.youtube.com/embed/abc', 'image' => '/images/ignored.jpg', 'background' => '/images/bg.jpg'],
            ['content' => 'Text only'],
        ]]);

        $slides = $out->all('//div[contains(@class, "g-genesis-carousel-slide")]');
        self::assertCount(3, $slides);
        self::assertHasClass('g-pro-media-left', $slides[0]);
        self::assertHasClass('g-pro-overlay', $slides[1], 'Layout defaults to overlay.');
        self::assertSame("background-image:url('/images/bg.jpg')", $slides[1]->getAttribute('style'));
        self::assertFalse($slides[0]->hasAttribute('style'));

        $image = $out->one('(//div[@class="g-pro-media"])[1]/img');
        self::assertSame('/images/i.jpg', $image->getAttribute('src'));
        self::assertSame('Image', $image->getAttribute('alt'));
        $content = $out->one('(//div[@class="g-pro-content"])[1]');
        self::assertStringContainsString('--gcc-pro-content-bg:#000000', $content->getAttribute('style'));
        self::assertStringContainsString('--gcc-pro-content-color:#eeeeee', $content->getAttribute('style'));
        self::assertSame('Image', $out->text('(//div[@class="g-pro-content"])[1]/h2'));
        self::assertSame('btn btn-primary', $out->attr('(//div[@class="g-pro-content"])[1]/a', 'class'));
        self::assertSame('/go', $out->attr('(//div[@class="g-pro-content"])[1]/a', 'href'));

        $iframe = $out->one('(//div[@class="g-pro-media"])[2]/iframe');
        self::assertSame('about:blank', $iframe->getAttribute('src'), 'Videos load lazily from data-carousel-video.');
        self::assertSame('https://www.youtube.com/embed/abc', $iframe->getAttribute('data-carousel-video'));
        self::assertSame('Video', $iframe->getAttribute('title'));
        self::assertSame(0, $out->count('(//div[@class="g-pro-media"])[2]/img'), 'A video replaces the image.');
        self::assertSame(0, $out->count('(//div[@class="g-pro-media"])[3]/*'));
        self::assertStringContainsString('--gcc-pro-content-bg:rgba(0,0,0,0.55)', $out->attr('(//div[@class="g-pro-content"])[3]', 'style'), 'Default content background.');
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('contentcarouselpro', ['autoplay' => 'disable', 'pausehover' => 'disable', 'speed' => 900, 'contentwidth' => 70, 'arrows' => 'disable', 'bullets' => 'disable', 'class' => 'my-pro']);

        $root = $out->one(self::ROOT);
        self::assertHasClass('my-pro', $root);
        self::assertSame('disable', $root->getAttribute('data-autoplay'));
        self::assertSame('disable', $root->getAttribute('data-pause-hover'));
        self::assertSame('900', $root->getAttribute('data-speed'));
        self::assertStringContainsString('--gcc-pro-width:70%', $root->getAttribute('style'));
        self::assertSame(0, $out->count('//button | //div[@data-carousel-dots]'));
    }

    public function testFullWidthContent(): void
    {
        $default = $this->renderParticle('contentcarouselpro', ['contentwidth' => 70]);
        self::assertStringNotContainsString('g-content-carousel-pro-fullwidth', $default->attr(self::ROOT, 'class'), 'Disabled by default.');
        self::assertStringContainsString('--gcc-pro-width:70%', $default->attr(self::ROOT, 'style'));

        $full = $this->renderParticle('contentcarouselpro', ['contentwidth' => 70, 'fullwidth' => 'enable']);
        $root = $full->one(self::ROOT);
        self::assertHasClass('g-content-carousel-pro-fullwidth', $root);
        self::assertStringContainsString('--gcc-pro-width:100%', $root->getAttribute('style'), 'The content spans the slide; the content width is not used.');
        self::assertStringNotContainsString('70%', $root->getAttribute('style'));
    }

    public function testInvalidSlides(): void
    {
        $out = $this->renderParticle('contentcarouselpro', ['contentwidth' => 'wide', 'slides' => [[], 'x', ['layout' => 'diagonal', 'title' => 'T']]]);

        self::assertSame(1, $out->count('//div[contains(@class, "g-genesis-carousel-slide")]'));
        self::assertHasClass('g-pro-diagonal', $out->one('//div[contains(@class, "g-genesis-carousel-slide")]'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('contentcarouselpro', [
            'class' => self::XSS_ATTR_ONLY, 'autoplay' => self::XSS_ATTR, 'speed' => self::XSS_ATTR_ONLY, 'arrowcolor' => self::XSS_ATTR,
            'slides' => [
                ['title' => self::XSS_ATTR_ONLY, 'video' => self::XSS_ATTR, 'layout' => self::XSS_ATTR_ONLY, 'background' => self::XSS_ATTR, 'contentbackground' => self::XSS_ATTR, 'contentcolor' => self::XSS_ATTR_ONLY],
                ['title' => 'T', 'image' => self::XSS_ATTR, 'buttontext' => self::XSS_SCRIPT, 'buttonlink' => self::XSS_ATTR],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//iframe', 'data-carousel-video'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//a'));

        $js = $this->renderParticle('contentcarouselpro', ['slides' => [['title' => 'T', 'buttontext' => 'B', 'buttonlink' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//a/@href');

        $raw = $this->renderParticle('contentcarouselpro', ['slides' => [['title' => '<em class="t">T</em>', 'content' => '<q class="c">C</q>', 'image' => '/i.jpg']]]);
        self::assertRawHtmlField($raw, '//h2/em[@class="t"]', 'Slide title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@class="g-pro-content"]/q[@class="c"]', 'Slide content (textarea) is HTML.');
        self::assertSame('T', $raw->attr('//img', 'alt'), 'The alt text is the title without markup.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('contentcarouselpro', ['height' => 400, 'slides' => [['title' => 'Default']]]);
        $this->configureParticle('contentcarouselpro', ['slides' => [['title' => 'Outline']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('contentcarouselpro'), '//h2'));
        $outline = $this->renderParticle('contentcarouselpro', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//h2'));
        self::assertStringContainsString('--gcc-height:400px', $outline->attr(self::ROOT, 'style'));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('contentcarouselpro', ['content' => ['source' => 'joomla.articles'], 'slides' => [['title' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//h2'));

        $provider = $this->useProvider([FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry']), FakeContentProvider::item(2)]);
        $out = $this->renderIsolated('contentcarouselpro', ['content' => self::cmsSource(['limit' => 4, 'readmore' => 'Open'])]);

        self::assertSame(['Tom & Jerry', 'CMS Title 2'], self::texts($out, '//h2'));
        self::assertSame('/images/cms-1.jpg', $out->attr('(//div[@class="g-pro-media"])[1]/img', 'src'));
        self::assertSame('Tom & Jerry', $out->attr('(//div[@class="g-pro-media"])[1]/img', 'alt'), 'HTML-safe CMS titles are not escaped twice in alt.');
        self::assertSame('CMS excerpt 1', $out->text('(//div[@class="g-pro-content"])[1]/p'));
        self::assertSame('Open', $out->text('(//div[@class="g-pro-content"])[1]/a'));
        self::assertSame('/posts/cms-1', $out->attr('(//div[@class="g-pro-content"])[1]/a', 'href'));
        self::assertQuery($provider, ['limit' => 4]);
        self::assertTemplateIsPlatformNeutral('contentcarouselpro');
    }
}
