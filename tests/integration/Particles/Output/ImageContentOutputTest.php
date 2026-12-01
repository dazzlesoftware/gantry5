<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Image Content particle: Bootstrap row with an image column and a content
 * column (title, text, button).
 */
final class ImageContentOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['imagecontent'];

    public function testDefaultsWithoutImage(): void
    {
        $out = $this->renderParticle('imagecontent');

        $root = $out->one("//div[@id='imagecontent-1-particle']/div[" . self::hasClass('g-image-content') . ']');
        self::assertSame(['--gic-bg' => 'rgba(0,0,0,0)', '--gic-padding' => '2rem', '--gic-height' => '360px', '--gic-fit' => 'cover', '--gic-radius' => '0px', '--gic-title-color' => 'inherit', '--gic-text-color' => 'inherit'], self::cssVars($root->getAttribute('style')));
        self::assertSame(['row', 'g-0', 'align-items-stretch'], self::classes($out->one('//div[' . self::hasClass('g-image-content') . ']/div')));
        $body = $out->one('//div[' . self::hasClass('g-image-content-body') . ']');
        self::assertSame(['col-12', 'col-lg-12', 'order-lg-2', 'g-image-content-body', 'text-left'], self::classes($body), 'Without an image the content takes the full row.');
        self::assertSame(0, $out->count('//img | //a'));
        self::assertSame('Image Content', $out->text('//div[' . self::hasClass('g-image-content-body') . ']/h2'));
        self::assertSame('Add your content here.', $out->text('//div[' . self::hasClass('g-image-content-body') . ']/div'));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testImageColumnsPositionAndButton(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('imagecontent', [
            'image' => $image, 'imagealt' => 'Team photo', 'imageposition' => 'right', 'imagecolumns' => 4, 'title' => 'About <b>us</b>', 'heading' => 'h3',
            'text' => '<p class="t">We build</p>', 'alignment' => 'center', 'class' => 'about',
            'buttontext' => 'Contact', 'buttonlink' => '/contact', 'buttontarget' => '_blank', 'buttonstyle' => 'success', 'buttonoutline' => 'outline', 'buttonsize' => 'large',
            'buttonicon' => 'fa fa-envelope', 'buttoniconposition' => 'right',
        ]);

        self::assertHasClass('about', $out->first('//div[' . self::hasClass('g-image-content') . ']'));
        $media = $out->one('//div[' . self::hasClass('g-image-content-media') . ']');
        self::assertSame(['col-12', 'col-lg-4', 'order-lg-2', 'g-image-content-media'], self::classes($media));
        self::assertSame([$imageUrl, 'Team photo'], [$out->attr('//div[' . self::hasClass('g-image-content-media') . ']/img', 'src'), $out->attr('//div[' . self::hasClass('g-image-content-media') . ']/img', 'alt')]);
        $body = $out->one('//div[' . self::hasClass('g-image-content-body') . ']');
        self::assertSame(['col-12', 'col-lg-8', 'order-lg-1', 'g-image-content-body', 'text-center'], self::classes($body));
        self::assertSame('us', $out->text('//h3/b'), 'The title accepts HTML by design.');
        self::assertSame('We build', $out->text('//p[@class="t"]'), 'The text accepts HTML by design.');

        $button = $out->one('//a[' . self::hasClass('btn') . ']');
        self::assertSame(['btn', 'btn-outline-success', 'btn-lg'], self::classes($button));
        self::assertSame(['/contact', '_blank', 'noopener noreferrer'], [$button->getAttribute('href'), $button->getAttribute('target'), $button->getAttribute('rel')]);
        self::assertSame('Contact', RenderedParticle::normalize($button->textContent));
        self::assertSame(1, $out->count('//a[' . self::hasClass('btn') . ']/i[@class="fa fa-envelope"][preceding-sibling::text()[normalize-space()="Contact"]]'), 'Icon after the text.');
    }

    public function testButtonDefaults(): void
    {
        $out = $this->renderParticle('imagecontent', ['buttontext' => 'Go', 'buttonicon' => 'fa fa-arrow', 'buttonsize' => 'small']);

        $button = $out->one('//a[' . self::hasClass('btn') . ']');
        self::assertSame(['btn', 'btn-primary', 'btn-sm'], self::classes($button));
        self::assertSame(['#', '_self'], [$button->getAttribute('href'), $button->getAttribute('target')]);
        self::assertFalse($button->hasAttribute('rel'));
        self::assertSame(1, $out->count('//a[' . self::hasClass('btn') . ']/i[following-sibling::text()[normalize-space()="Go"]]'), 'Icon before the text by default.');
    }

    public function testLinkStyleHasNoOutlineVariant(): void
    {
        $out = $this->renderParticle('imagecontent', ['buttontext' => 'Read', 'buttonstyle' => 'link', 'buttonoutline' => 'outline']);

        self::assertSame(['btn', 'btn-link'], self::classes($out->one('//a[' . self::hasClass('btn') . ']')), 'Bootstrap has no btn-outline-link.');
    }

    public function testImageColumnsOutsideTheGridAreClamped(): void
    {
        foreach ([[12, 11, 1], [0, 1, 11], ['abc', 6, 6], ['', 6, 6]] as [$columns, $image, $content]) {
            $out = $this->renderParticle('imagecontent', ['image' => '/a.jpg', 'imagecolumns' => $columns]);
            self::assertHasClass("col-lg-{$image}", $out->one('//div[' . self::hasClass('g-image-content-media') . ']'), var_export($columns, true));
            self::assertHasClass("col-lg-{$content}", $out->one('//div[' . self::hasClass('g-image-content-body') . ']'), var_export($columns, true));
        }
    }

    public function testUnknownHeadingFallsBackToH2(): void
    {
        $out = $this->renderParticle('imagecontent', ['heading' => 'h2 onmouseover=alert(1)']);

        self::assertNoInjectedMarkup($out);
        self::assertSame('Image Content', $out->text('//div[' . self::hasClass('g-image-content-body') . ']/h2'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $attributes = ['image' => self::XSS_ATTR, 'imagealt' => self::XSS_ATTR, 'buttontext' => self::XSS_SCRIPT, 'buttonlink' => self::XSS_ATTR, 'buttonicon' => self::XSS_ATTR_ONLY];
        foreach (['class', 'alignment', 'buttontarget', 'buttonstyle', 'background', 'padding', 'imageheight', 'imagefit', 'titlecolor'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }

        $out = $this->renderParticle('imagecontent', $attributes);

        self::assertNoInjectedMarkup($out);
        $button = $out->one('//a[' . self::hasClass('btn') . ']');
        self::assertSame(self::XSS_SCRIPT, RenderedParticle::normalize($button->textContent));
        self::assertSame(self::XSS_ATTR, $button->getAttribute('href'));
        self::assertSame(self::XSS_ATTR, $out->attr('//img', 'alt'));

        $js = $this->renderParticle('imagecontent', ['buttontext' => 'B', 'buttonlink' => self::XSS_URL]);
        self::assertJavascriptUrlKept($js, '//a/@href');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('imagecontent', ['title' => 'Default', 'imageposition' => 'right', 'image' => '/a.jpg']);
        $this->configureParticle('imagecontent', ['title' => 'Outline'], 'home');

        self::assertSame('Default', $this->renderParticle('imagecontent')->text('//h2'));
        $outline = $this->renderParticle('imagecontent', [], 'home');
        self::assertSame('Outline', $outline->text('//h2'));
        self::assertHasClass('order-lg-2', $outline->one('//div[' . self::hasClass('g-image-content-media') . ']'), 'The image position is inherited.');
    }
}
