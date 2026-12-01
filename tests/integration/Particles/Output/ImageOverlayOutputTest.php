<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Image Overlay particle: background image with overlay title, subtitle, tag,
 * button, container link or lightbox, and a description below.
 */
final class ImageOverlayOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['imageoverlay'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('imageoverlay');

        $article = $out->one("//div[@id='imageoverlay-1-particle']/article");
        self::assertSame(['g-image-overlay', 'g-overlay-position-center', 'g-overlay-hover-disable', 'g-overlay-animation-zoom'], self::classes($article));
        $vars = self::cssVars($article->getAttribute('style'));
        self::assertSame("url('')", $vars['--gio-image']);
        self::assertSame(['420px', '2rem', 'rgba(0,0,0,0.35)', '#ffffff'], [$vars['--gio-height'], $vars['--gio-padding'], $vars['--gio-overlay'], $vars['--gio-title-color']]);
        self::assertSame('Image Overlay', $out->text('//div[@class="g-image-overlay-content"]/h2'));
        self::assertSame(0, $out->count('//a | //span[@class="g-image-overlay-tag"] | //div[@class="g-image-overlay-desc"] | //div[@class="g-image-overlay-subtitle"]'));
        self::assertSame(1, $out->count('//div[@class="g-image-overlay-shade"]'));
        self::assertSame(['/assets/common/js/genesis-media-lightbox.js'], $out->scripts('footer'));
    }

    public function testContentOptions(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('imageoverlay', [
            'image' => $image, 'alt' => 'A mountain', 'title' => 'Peak <b>view</b>', 'heading' => 'h4', 'titleicon' => 'fa fa-star',
            'subtitle' => 'Sub <i>title</i>', 'subtitleicon' => 'fa fa-map', 'tag' => 'New', 'buttontext' => 'Explore', 'buttonlink' => '/explore',
            'buttonstyle' => 'primary', 'desc' => '<p class="d">Below</p>', 'contentposition' => 'bottomleft', 'showonhover' => 'enable',
            'animation' => 'panleft', 'class' => 'hero', 'height' => 600, 'link' => '/container',
        ]);

        $article = $out->one('//article');
        self::assertSame(['g-image-overlay', 'g-overlay-position-bottomleft', 'g-overlay-hover-enable', 'g-overlay-animation-panleft', 'hero'], self::classes($article));
        $vars = self::cssVars($article->getAttribute('style'));
        self::assertSame("url('{$imageUrl}')", $vars['--gio-image']);
        self::assertSame('600px', $vars['--gio-height']);

        self::assertSame('New', $out->text('//article/span[@class="g-image-overlay-tag"]'));
        $link = $out->one('//article/a[@class="g-image-overlay-link"]');
        self::assertSame(['/container', 'Peak <b>view</b>'], [$link->getAttribute('href'), $link->getAttribute('aria-label')]);
        self::assertFalse($link->hasAttribute('data-genesis-lightbox'));

        self::assertSame('fa fa-star', $out->attr('//div[@class="g-image-overlay-content"]/h4/i', 'class'));
        self::assertSame('view', $out->text('//h4/b'), 'The title accepts HTML by design.');
        self::assertSame('fa fa-map', $out->attr('//div[@class="g-image-overlay-subtitle"]/i[1]', 'class'));
        self::assertSame('title', $out->text('//div[@class="g-image-overlay-subtitle"]/i[2]'));
        $button = $out->one('//div[@class="g-image-overlay-content"]/a');
        self::assertSame(['btn', 'btn-primary'], self::classes($button));
        self::assertSame(['/explore', 'Explore'], [$button->getAttribute('href'), RenderedParticle::normalize($button->textContent)]);
        self::assertSame('Below', $out->text('//div[@class="g-image-overlay-desc"]/p[@class="d"]'), 'The description accepts HTML by design.');

        $shade = $out->one('//div[@class="g-image-overlay-shade"]');
        self::assertSame(['img', 'A mountain'], [$shade->getAttribute('role'), $shade->getAttribute('aria-label')], 'The alternative text describes the background image.');
    }

    public function testLightboxReplacesTheContainerLink(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('imageoverlay', ['image' => $image, 'lightbox' => 'enable', 'link' => '/ignored', 'title' => 'Zoom']);

        $link = $out->one('//article/a[@class="g-image-overlay-link"]');
        self::assertSame($imageUrl, $link->getAttribute('href'));
        self::assertSame('image', $link->getAttribute('data-genesis-lightbox'));
        self::assertSame('Zoom', $link->getAttribute('data-lightbox-title'));
        self::assertSame('Open Zoom in lightbox', $link->getAttribute('aria-label'));

        $noImage = $this->renderParticle('imageoverlay', ['lightbox' => 'enable']);
        self::assertSame(0, $noImage->count('//a'), 'No lightbox without an image.');
    }

    public function testButtonWithoutLinkAndEmptyTitle(): void
    {
        $out = $this->renderParticle('imageoverlay', ['title' => '', 'buttontext' => 'Go']);

        self::assertSame(0, $out->count('//h2'));
        self::assertSame('#', $out->attr('//a[' . self::hasClass('btn') . ']', 'href'));
        self::assertHasClass('btn-light', $out->one('//a[' . self::hasClass('btn') . ']'), 'Blueprint default button style.');
    }

    public function testUnknownHeadingFallsBackToH2(): void
    {
        $out = $this->renderParticle('imageoverlay', ['heading' => 'h2 onmouseover=alert(1)']);

        self::assertNoInjectedMarkup($out);
        self::assertSame('Image Overlay', $out->text('//div[@class="g-image-overlay-content"]/h2'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $attributes = ['image' => self::XSS_ATTR, 'alt' => self::XSS_ATTR, 'title' => 'T', 'tag' => self::XSS_SCRIPT, 'buttontext' => self::XSS_SCRIPT, 'buttonlink' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'titleicon' => self::XSS_ATTR_ONLY, 'subtitle' => 'S', 'subtitleicon' => self::XSS_ATTR];
        foreach (['class', 'contentposition', 'showonhover', 'animation', 'height', 'padding', 'overlay', 'titlecolor', 'buttonstyle'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }

        $out = $this->renderParticle('imageoverlay', $attributes);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//span[@class="g-image-overlay-tag"]'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//div[@class="g-image-overlay-content"]/a'));
        self::assertSame(self::XSS_ATTR, $out->attr('//a[@class="g-image-overlay-link"]', 'href'));
        self::assertSame(self::XSS_ATTR, $out->attr('//div[@class="g-image-overlay-shade"]', 'aria-label'));

        $lightbox = $this->renderParticle('imageoverlay', ['image' => '/a.jpg', 'lightbox' => 'enable', 'title' => self::XSS_ATTR]);
        self::assertSame(self::XSS_ATTR, $lightbox->attr('//a[@class="g-image-overlay-link"]', 'data-lightbox-title'));

        $js = $this->renderParticle('imageoverlay', ['link' => self::XSS_URL, 'buttontext' => 'B', 'buttonlink' => self::XSS_URL]);
        self::assertJavascriptUrlKept($js, '//a/@href');
    }

    public function testTextFieldsAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('imageoverlay', ['title' => '<b class="t">T</b>', 'subtitle' => '<b class="s">S</b>', 'desc' => self::XSS_SCRIPT]);

        self::assertRawHtmlField($out, '//h2/b[@class="t"]');
        self::assertRawHtmlField($out, '//b[@class="s"]');
        self::assertRawHtmlField($out, '//div[@class="g-image-overlay-desc"]/script');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('imageoverlay', ['title' => 'Default', 'tag' => 'Hot']);
        $this->configureParticle('imageoverlay', ['title' => 'Outline'], 'home');

        self::assertSame('Default', $this->renderParticle('imageoverlay')->text('//h2'));
        $outline = $this->renderParticle('imageoverlay', [], 'home');
        self::assertSame('Outline', $outline->text('//h2'));
        self::assertSame('Hot', $outline->text('//span[@class="g-image-overlay-tag"]'));
    }
}
