<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Logo / Image particle: a link (or div) with an inline SVG (raw by design), an image or
 * a text, an optional tagline and a "read more" link.
 */
final class LogoOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['logo'];

    private const ROOT = '//div[@id="logo-1-particle"]';

    public function testDefaultsLinkToTheSiteWithText(): void
    {
        $out = $this->renderParticle('logo');

        $link = $out->one(self::ROOT . '/a');
        self::assertSame($this->genesis->siteUrl(), $link->getAttribute('href'), 'Without URL: the site URL.');
        self::assertSame('_self', $link->getAttribute('target'));
        self::assertSame('home', $link->getAttribute('rel'));
        self::assertFalse($link->hasAttribute('class'));
        self::assertSame('Logo', $out->text(self::ROOT . '/a'));
        self::assertSame(0, $out->count('//img'));
        self::assertSame(0, $out->count('//*[@class="g-logo-readmore-container"]'));
    }

    public function testImageTextClassHeightAndTagline(): void
    {
        $out = $this->renderParticle('logo', [
            'url' => 'https://example.com/',
            'image' => 'genesis-assets://css/lightcase.css',
            'height' => '60px',
            'text' => 'Acme & Co',
            'tagline' => 'Since <1900>',
            'class' => 'g-logo g-logo-dark',
        ]);

        $link = $out->one(self::ROOT . '/a');
        self::assertSame('https://example.com/', $link->getAttribute('href'));
        self::assertFalse($link->hasAttribute('rel'), 'Not the site URL: no rel="home".');
        self::assertSame(['g-logo', 'g-logo-dark'], self::classes($link));
        self::assertSame('Acme & Co', $link->getAttribute('title'));
        self::assertSame('Acme & Co', $link->getAttribute('aria-label'));

        $img = $out->one(self::ROOT . '/a/img');
        self::assertSame('/assets/common/css/lightcase.css', $img->getAttribute('src'), 'Stream URLs are resolved.');
        self::assertSame('Acme & Co', $img->getAttribute('alt'));
        self::assertSame('max-height: 60px', $img->getAttribute('style'));
        self::assertSame('Since <1900>', $out->text(self::ROOT . '/a/span[@class="g-logo-tagline"]'), 'The tagline is plain text.');
    }

    public function testSvgIsRawByDesignAndWinsOverTheImage(): void
    {
        $out = $this->renderParticle('logo', ['svg' => '<svg class="logo-svg" viewBox="0 0 1 1"><rect width="1" height="1"/></svg>', 'image' => 'https://cdn.example/logo.png']);

        self::assertRawHtmlField($out, self::ROOT . '/a/svg[@class="logo-svg"]');
        self::assertSame(0, $out->count('//img'));
    }

    public function testWithoutLinkUsesADiv(): void
    {
        $out = $this->renderParticle('logo', ['link' => false, 'class' => 'brand', 'text' => 'Acme']);

        self::assertSame(0, $out->count('//a'));
        $div = $out->one(self::ROOT . '/div');
        self::assertSame(['brand'], self::classes($div));
        self::assertSame('Acme', $out->text(self::ROOT . '/div'));
    }

    public function testNewWindowLinksHaveRel(): void
    {
        $link = $this->renderParticle('logo', ['url' => 'https://example.com/', 'target' => '_blank'])->one(self::ROOT . '/a');
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'));

        $link = $this->renderParticle('logo', ['target' => '_blank'])->one(self::ROOT . '/a');
        self::assertSame('home noopener noreferrer', $link->getAttribute('rel'), 'Site link in a new window.');
    }

    public function testReadMoreLink(): void
    {
        $out = $this->renderParticle('logo', ['readmore_label' => 'Read <b>more</b>', 'readmore_link' => '/about', 'readmore_class' => 'btn btn-primary', 'readmore_target' => '_blank']);

        $link = $out->one(self::ROOT . '/div[@class="g-logo-readmore-container"]/a');
        self::assertSame('/about', $link->getAttribute('href'));
        self::assertSame(['g-logo-readmore', 'btn', 'btn-primary'], self::classes($link), 'Bootstrap button classes.');
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        self::assertSame('Read more', $out->text(self::ROOT . '/div/a'));
        self::assertRawHtmlField($out, self::ROOT . '/div/a/b', 'The read more label accepts HTML by design.');

        $link = $this->renderParticle('logo', ['readmore_label' => 'More', 'readmore_link' => '/x'])->one('//a[contains(@class, "g-logo-readmore")]');
        self::assertSame('_self', $link->getAttribute('target'));
        self::assertFalse($link->hasAttribute('rel'));
    }

    public function testPayloadsStayInsideTheirAttributes(): void
    {
        $out = $this->renderParticle('logo', [
            'url' => self::XSS_ATTR,
            'image' => 'https://cdn.example/logo.png',
            'class' => self::XSS_ATTR_ONLY,
            'height' => self::XSS_ATTR_ONLY,
            'text' => self::XSS_ATTR,
            'tagline' => self::XSS_SCRIPT,
            'target' => self::XSS_ATTR_ONLY,
            'readmore_label' => 'More',
            'readmore_link' => self::XSS_ATTR,
            'readmore_class' => self::XSS_ATTR_ONLY,
            'readmore_target' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        $link = $out->one(self::ROOT . '/a[@title]');
        self::assertSame(self::XSS_ATTR_ONLY, $link->getAttribute('class'), 'The class stays in the class attribute.');
        self::assertSame(self::XSS_ATTR, $link->getAttribute('title'));
        self::assertSame('max-height: ' . self::XSS_ATTR_ONLY, $out->attr('//img', 'style'), 'The height stays in the style attribute.');
        self::assertSame(self::XSS_SCRIPT, $out->text('//span[@class="g-logo-tagline"]'));

        $out = $this->renderParticle('logo', ['link' => false, 'class' => self::XSS_ATTR_ONLY]);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::ROOT . '/div', 'class'));
    }

    public function testJavascriptUrlsStayInsideTheAttribute(): void
    {
        $out = $this->renderParticle('logo', ['url' => self::XSS_URL, 'readmore_label' => 'More', 'readmore_link' => self::XSS_URL]);

        self::assertJavascriptUrlKept($out, '//a/@href');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('logo', ['text' => 'Default Logo', 'url' => '/default']);
        $this->configureParticle('logo', ['text' => 'Outline Logo'], 'home');

        self::assertSame('Default Logo', $this->renderParticle('logo')->text(self::ROOT . '/a'));
        $outline = $this->renderParticle('logo', [], 'home');
        self::assertSame('Outline Logo', $outline->text(self::ROOT . '/a'));
        self::assertSame('/default', $outline->attr(self::ROOT . '/a', 'href'), 'Inherited from the default outline.');
    }
}
