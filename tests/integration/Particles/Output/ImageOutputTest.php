<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Image particle: image URL (streams), retina srcset, title position, link or
 * lightbox frame, shape/effect/zoom classes and CSS variables.
 */
final class ImageOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['image'];

    private const FRAME = "//*[contains(concat(' ', normalize-space(@class), ' '), ' g-image-frame ')]";

    public function testDefaultsWithoutImageShowNoFrame(): void
    {
        $out = $this->renderParticle('image');

        $wrap = $out->one("//div[@id='image-1-particle']/div[" . self::hasClass('g-image-particle') . ']');
        self::assertSame(['g-image-particle', 'text-center'], self::classes($wrap));
        foreach (['--gimage-width' => 'auto', '--gimage-height' => 'auto', '--gimage-fit' => 'cover', '--gimage-position' => 'center', '--gimage-radius' => '0px', '--gimage-overlay' => 'rgba(0,0,0,0.25)', '--gimage-zoom' => '1.1', '--gimage-title-color' => 'inherit'] as $var => $value) {
            self::assertSame($value, self::cssVar($wrap, $var), $var);
        }
        self::assertSame(0, $out->count('//img'));
        self::assertSame(0, $out->count(self::FRAME));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/genesis-media-lightbox.js')));
    }

    public function testStreamImageWithTitleBeforeAndPlainFrame(): void
    {
        $this->siteFile('media/photos/cat.jpg', 'jpg');
        $this->siteFile('media/photos/cat@2x.jpg', 'jpg');

        $out = $this->renderParticle('image', [
            'title' => 'A <em>cat</em>', 'heading' => 'h4', 'image' => 'genesis-media://photos/cat.jpg', 'image2x' => 'genesis-media://photos/cat@2x.jpg',
            'imagetitle' => 'Tooltip', 'shape' => 'circle', 'effect' => 'grayscale', 'zoom' => 'enable', 'width' => 300, 'height' => 200, 'fetchpriority' => 'high', 'alignment' => 'left', 'class' => 'pic',
        ]);

        $wrap = $out->one(self::byClass('g-image-particle'));
        self::assertSame(['g-image-particle', 'text-left', 'pic'], self::classes($wrap));
        self::assertSame('300px', self::cssVar($wrap, '--gimage-width'));
        self::assertSame('200px', self::cssVar($wrap, '--gimage-height'));

        $children = $out->all(self::byClass('g-image-particle') . '/*');
        self::assertSame(['h4', 'span'], array_map(static fn (\DOMElement $e): string => $e->tagName, $children), 'Title before the image.');
        self::assertSame('A cat', $out->text('//h4'));

        $frame = $out->one(self::FRAME);
        self::assertSame('span', $frame->tagName, 'No link, no lightbox: a span frame.');
        self::assertSame(['g-image-frame', 'g-shape-circle', 'g-effect-grayscale', 'g-zoom-enable'], self::classes($frame));

        $img = $out->one('//img');
        $src = $img->getAttribute('src');
        // Recently changed files get a cache-busting timestamp (?hash).
        self::assertMatchesRegularExpression('#^/[^?:]+/media/photos/cat\.jpg(\?[0-9a-f]+)?$#', $src, 'Stream URL resolved to a site-relative URL.');
        self::assertStringNotContainsString('genesis-media:', $src);
        self::assertMatchesRegularExpression('#^' . preg_quote($src, '#') . ' 1x, /[^?:]+/media/photos/cat@2x\.jpg(\?[0-9a-f]+)? 2x$#', $img->getAttribute('srcset'));
        self::assertSame('A cat', $img->getAttribute('alt'), 'Alt defaults to the title without its HTML.');
        self::assertSame('Tooltip', $img->getAttribute('title'));
        self::assertSame('lazy', $img->getAttribute('loading'));
        self::assertSame('high', $img->getAttribute('fetchpriority'));
        self::assertSame('fa fa-link', $out->attr(self::byClass('g-image-overlay') . '/i', 'class'));
        self::assertSame(0, $out->count('//div[@class="img-wrapper"]'));
    }

    public function testLinkedImageTitleAfterAndWrapper(): void
    {
        $out = $this->renderParticle('image', ['title' => 'After', 'titleposition' => 'after', 'image' => 'https://cdn.example.com/a.png', 'alt' => 'Alt text', 'link' => 'https://example.com', 'target' => '_blank', 'wrapper' => true]);

        $children = $out->all(self::byClass('g-image-particle') . '/*');
        self::assertSame(['div', 'h3'], array_map(static fn (\DOMElement $e): string => $e->tagName, $children), 'Wrapper, then title after the image.');
        self::assertSame('img-wrapper', $children[0]->getAttribute('class'));

        $a = $out->one('//div[@class="img-wrapper"]/a');
        self::assertSame(['g-image-frame', 'g-shape-none', 'g-effect-none', 'g-zoom-disable'], self::classes($a));
        self::assertSame('https://example.com', $a->getAttribute('href'));
        self::assertSame('_blank', $a->getAttribute('target'));
        self::assertSame('noopener noreferrer', $a->getAttribute('rel'));
        self::assertSame('https://cdn.example.com/a.png', $out->attr('//a/img', 'src'), 'External URLs are kept.');
        self::assertSame('Alt text', $out->attr('//img', 'alt'));
        self::assertFalse($out->one('//img')->hasAttribute('srcset'));

        $self = $this->renderParticle('image', ['image' => 'https://cdn.example.com/a.png', 'link' => '/page']);
        self::assertSame('_self', $self->attr('//a', 'target'));
        self::assertFalse($self->one('//a')->hasAttribute('rel'));
    }

    public function testLightboxLinksToTheImage(): void
    {
        $out = $this->renderParticle('image', ['image' => 'https://cdn.example.com/big.jpg', 'lightbox' => 'enable', 'link' => '/ignored', 'title' => 'Big', 'imagetitle' => 'Lightbox title']);

        $a = $out->one('//a');
        self::assertSame('https://cdn.example.com/big.jpg', $a->getAttribute('href'), 'The lightbox wins over the link.');
        self::assertSame('image', $a->getAttribute('data-genesis-lightbox'));
        self::assertSame('Lightbox title', $a->getAttribute('data-lightbox-title'));
        self::assertFalse($a->hasAttribute('target'));
        self::assertSame('fa fa-search-plus', $out->attr(self::byClass('g-image-overlay') . '/i', 'class'));

        $noTitle = $this->renderParticle('image', ['image' => 'https://cdn.example.com/big.jpg', 'lightbox' => 'enable', 'title' => 'Fallback']);
        self::assertSame('Fallback', $noTitle->attr('//a', 'data-lightbox-title'));
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('image', ['image' => 'https://cdn.example.com/a.png', 'titleposition' => 'middle', 'title' => 'T', 'width' => '', 'height' => 0, 'lightbox' => 'maybe', 'heading' => 'p', 'fetchpriority' => '']);

        self::assertSame(0, $out->count('//h3'), 'Unknown title position: no title.');
        self::assertSame('span', $out->one(self::FRAME)->tagName);
        self::assertSame('auto', self::cssVar($out->one(self::byClass('g-image-particle')), '--gimage-width'));
        self::assertSame('auto', $out->attr('//img', 'fetchpriority'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('image', [
            'title' => 'T', 'heading' => self::XSS_ATTR_ONLY, 'image' => self::XSS_ATTR, 'image2x' => self::XSS_ATTR_ONLY, 'alt' => self::XSS_ATTR, 'imagetitle' => self::XSS_ATTR_ONLY,
            'class' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'shape' => self::XSS_ATTR, 'effect' => self::XSS_ATTR_ONLY, 'zoom' => self::XSS_ATTR, 'fetchpriority' => self::XSS_ATTR,
            'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'width' => self::XSS_ATTR, 'height' => self::XSS_ATTR_ONLY, 'fit' => self::XSS_ATTR, 'overlay' => self::XSS_SCRIPT, 'titlecolor' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//img', 'alt'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//img', 'title'));
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));
        self::assertSame('T', $out->text('//h3'), 'Unknown title element: h3.');

        $lightbox = $this->renderParticle('image', ['image' => 'https://cdn.example.com/a.png', 'lightbox' => 'enable', 'imagetitle' => self::XSS_ATTR]);
        self::assertNoInjectedMarkup($lightbox);
        self::assertSame(self::XSS_ATTR, $lightbox->attr('//a', 'data-lightbox-title'));

        self::assertJavascriptUrlKept($this->renderParticle('image', ['image' => 'https://cdn.example.com/a.png', 'link' => self::XSS_URL]), '//a/@href');
        self::assertRawHtmlField($this->renderParticle('image', ['title' => '<b class="raw">T</b>']), '//h3/b[@class="raw"]', 'Title accepts HTML by design.');
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('image', ['image' => 'https://cdn.example.com/default.png', 'shape' => 'rounded']);
        $this->configureParticle('image', ['image' => 'https://cdn.example.com/outline.png'], 'about');

        self::assertSame('https://cdn.example.com/default.png', $this->renderParticle('image')->attr('//img', 'src'));
        $outline = $this->renderParticle('image', [], 'about');
        self::assertSame('https://cdn.example.com/outline.png', $outline->attr('//img', 'src'));
        self::assertHasClass('g-shape-rounded', $outline->one(self::FRAME));
    }
}
