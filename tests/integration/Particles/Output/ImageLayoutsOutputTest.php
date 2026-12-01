<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Image Layouts particle: layout presets, caption positions, image lightbox or
 * popup video, content and button.
 */
final class ImageLayoutsOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['imagelayouts'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('imagelayouts');

        $article = $out->one("//div[@id='imagelayouts-1-particle']/article");
        self::assertSame(['g-image-layouts', 'g-layout-card', 'g-image-left', 'g-shadow-disable'], self::classes($article));
        $vars = self::cssVars($article->getAttribute('style'));
        self::assertSame(['6', '420px', 'cover', '2rem', '#222222', '#ffffff'], [$vars['--gil-image-cols'], $vars['--gil-image-height'], $vars['--gil-image-fit'], $vars['--gil-padding'], $vars['--gil-color'], $vars['--gil-bg']]);
        self::assertSame(0, $out->count('//img | //a | //div[' . self::hasClass('g-image-layouts-caption') . ']'));
        $content = $out->one('//div[' . self::hasClass('g-image-layouts-content') . ']');
        self::assertHasClass('text-left', $content);
        self::assertSame('Image Layout', $out->text('//div[' . self::hasClass('g-image-layouts-content') . ']/h2'));
        self::assertSame('Add your content here.', $out->text('//div[' . self::hasClass('g-image-layouts-content') . ']/div'));
        self::assertSame(['/assets/common/js/genesis-media-lightbox.js'], $out->scripts('footer'));
    }

    public function testPresetImageCaptionAndButton(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('imagelayouts', [
            'preset' => 'overlap', 'imageposition' => 'right', 'shadow' => 'enable', 'class' => 'feature', 'imagecolumns' => 5,
            'image' => $image, 'alt' => 'Desk', 'title' => 'Work <b>space</b>', 'heading' => 'h3', 'content' => '<p class="c">Text</p>',
            'alignment' => 'right', 'caption' => 'Photo caption', 'captionposition' => 'top',
            'buttontext' => 'Book', 'buttonlink' => '/book', 'buttonstyle' => 'dark',
        ]);

        $article = $out->one('//article');
        self::assertSame(['g-image-layouts', 'g-layout-overlap', 'g-image-right', 'g-shadow-enable', 'feature'], self::classes($article));
        self::assertSame('5', self::cssVars($article->getAttribute('style'))['--gil-image-cols']);
        $img = $out->one('//div[@class="g-image-layouts-media"]/img');
        self::assertSame([$imageUrl, 'Desk', 'lazy'], [$img->getAttribute('src'), $img->getAttribute('alt'), $img->getAttribute('loading')]);
        self::assertSame(0, $out->count('//div[@class="g-image-layouts-media"]/a'), 'No lightbox by default.');
        $captions = $out->all('//div[' . self::hasClass('g-image-layouts-caption') . ']');
        self::assertCount(1, $captions);
        self::assertHasClass('g-caption-top', $captions[0]);
        self::assertSame('Photo caption', RenderedParticle::normalize($captions[0]->textContent));
        self::assertSame(1, $out->count('//div[@class="g-image-layouts-inner"]/*[1][' . self::hasClass('g-caption-top') . ']'), 'The top caption comes first.');
        self::assertHasClass('text-right', $out->one('//div[' . self::hasClass('g-image-layouts-content') . ']'));
        self::assertSame('space', $out->text('//h3/b'), 'The title accepts HTML by design.');
        self::assertSame('Text', $out->text('//p[@class="c"]'), 'Content accepts HTML by design.');
        $button = $out->one('//a[' . self::hasClass('btn') . ']');
        self::assertSame(['btn', 'btn-dark'], self::classes($button));
        self::assertSame(['/book', 'Book'], [$button->getAttribute('href'), RenderedParticle::normalize($button->textContent)]);
    }

    public function testCaptionPositions(): void
    {
        foreach (['bottom' => '//div[@class="g-image-layouts-inner"]/div[' . 'contains(@class, "g-caption-bottom")][last()]', 'overlay' => '//div[@class="g-image-layouts-media"]/div[contains(@class, "g-caption-overlay")]'] as $position => $xpath) {
            $out = $this->renderParticle('imagelayouts', ['caption' => 'Cap', 'captionposition' => $position]);
            self::assertSame(1, $out->count('//div[' . self::hasClass('g-image-layouts-caption') . ']'), $position);
            self::assertSame(1, $out->count($xpath), $position);
        }

        $default = $this->renderParticle('imagelayouts', ['caption' => 'Cap']);
        self::assertSame(1, $default->count('//div[' . self::hasClass('g-caption-bottom') . ']'), 'Bottom by default.');
        $unknown = $this->renderParticle('imagelayouts', ['caption' => 'Cap', 'captionposition' => 'left']);
        self::assertSame(0, $unknown->count('//div[' . self::hasClass('g-image-layouts-caption') . ']'), 'An unknown position shows no caption, and nothing breaks.');
    }

    public function testImageLightboxAndPopupVideo(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $lightbox = $this->renderParticle('imagelayouts', ['image' => $image, 'lightbox' => 'enable', 'title' => 'Zoom']);
        $link = $lightbox->one('//div[@class="g-image-layouts-media"]/a');
        self::assertSame([$imageUrl, 'image', 'Zoom'], [$link->getAttribute('href'), $link->getAttribute('data-genesis-lightbox'), $link->getAttribute('data-lightbox-title')]);
        self::assertSame(1, $lightbox->count('//a/img'));
        self::assertSame('fa fa-search-plus', $lightbox->attr('//span[@class="g-image-layouts-play"]/i', 'class'));

        $video = $this->renderParticle('imagelayouts', ['image' => $image, 'lightbox' => 'enable', 'popupvideo' => 'https://youtu.be/abc']);
        $link = $video->one('//div[@class="g-image-layouts-media"]/a');
        self::assertSame(['https://youtu.be/abc', 'video'], [$link->getAttribute('href'), $link->getAttribute('data-genesis-lightbox')], 'A popup video overrides the image lightbox.');
        self::assertSame('fa fa-play', $video->attr('//span[@class="g-image-layouts-play"]/i', 'class'));

        $noImage = $this->renderParticle('imagelayouts', ['lightbox' => 'enable']);
        self::assertSame(0, $noImage->count('//a'), 'No lightbox without an image.');
    }

    public function testUnknownHeadingFallsBackToH2(): void
    {
        $out = $this->renderParticle('imagelayouts', ['heading' => 'h2 onmouseover=alert(1)']);

        self::assertNoInjectedMarkup($out);
        self::assertSame('Image Layout', $out->text('//div[' . self::hasClass('g-image-layouts-content') . ']/h2'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $attributes = ['image' => self::XSS_ATTR, 'alt' => self::XSS_ATTR, 'caption' => self::XSS_SCRIPT, 'popupvideo' => self::XSS_ATTR, 'title' => self::XSS_ATTR_ONLY, 'buttontext' => self::XSS_SCRIPT, 'buttonlink' => self::XSS_ATTR];
        foreach (['class', 'preset', 'imageposition', 'shadow', 'alignment', 'buttonstyle', 'imagecolumns', 'contentpadding', 'contentcolor'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }

        $out = $this->renderParticle('imagelayouts', $attributes + ['captionposition' => 'overlay']);

        // The title is HTML by design: XSS_ATTR_ONLY has no markup, it is text in the heading.
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//div[' . self::hasClass('g-caption-overlay') . ']'));
        self::assertSame(self::XSS_ATTR, $out->attr('//div[@class="g-image-layouts-media"]/a', 'href'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//div[@class="g-image-layouts-media"]/a', 'data-lightbox-title'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//a[' . self::hasClass('btn') . ']'));

        $js = $this->renderParticle('imagelayouts', ['popupvideo' => self::XSS_URL, 'buttontext' => 'B', 'buttonlink' => self::XSS_URL]);
        self::assertJavascriptUrlKept($js, '//a/@href');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('imagelayouts', ['preset' => 'poster', 'title' => 'Default']);
        $this->configureParticle('imagelayouts', ['title' => 'Outline'], 'home');

        self::assertSame('Default', $this->renderParticle('imagelayouts')->text('//h2'));
        $outline = $this->renderParticle('imagelayouts', [], 'home');
        self::assertSame('Outline', $outline->text('//h2'));
        self::assertHasClass('g-layout-poster', $outline->one('//article'));
    }
}
