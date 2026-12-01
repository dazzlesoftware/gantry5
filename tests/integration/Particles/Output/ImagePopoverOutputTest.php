<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Image Popover particle: background image with positioned markers and their popover cards.
 */
final class ImagePopoverOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['imagepopover'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('imagepopover');

        $section = $out->one("//div[@id='imagepopover-1-particle']/section");
        self::assertSame(['g-image-popover'], self::classes($section));
        self::assertSame('click', $section->getAttribute('data-mode'));
        self::assertTrue($section->hasAttribute('data-image-popover'));
        self::assertSame(['--gpop-height' => '520px', '--gpop-marker' => '#3366ff', '--gpop-marker-color' => '#ffffff', '--gpop-bg' => '#ffffff', '--gpop-color' => '#333333', '--gpop-width' => '280px', '--gpop-radius' => '4px'], self::cssVars($section->getAttribute('style')));
        self::assertSame(['g-image-popover-stage', 'g-popover-ripple'], self::classes($out->one('//section/div')));
        self::assertSame(0, $out->count('//img | //h3 | //button'));
        self::assertSame(['/assets/common/js/genesis-imagepopover.js'], $out->scripts('footer'));
    }

    public function testImageAndMarkers(): void
    {
        [$image, $imageUrl] = $this->mediaImage('map.jpg');
        [$thumb, $thumbUrl] = $this->mediaImage('thumb.jpg');
        $out = $this->renderParticle('imagepopover', [
            'title' => 'Floor <b>plan</b>', 'image' => $image, 'alt' => 'The floor plan', 'mode' => 'hover', 'ripple' => 'disable', 'class' => 'plan', 'height' => 600,
            'items' => [
                ['title' => 'Kitchen', 'icon' => 'fa fa-cutlery', 'left' => 20, 'top' => 30, 'position' => 'right', 'image' => $thumb, 'meta' => 'Room 1', 'content' => '<p class="c">Big kitchen</p>', 'linktext' => 'More', 'link' => '/kitchen'],
                ['title' => 'Hidden', 'enabled' => false],
                ['title' => 'Bare'],
            ],
        ]);

        $section = $out->one('//section');
        self::assertHasClass('plan', $section);
        self::assertSame('hover', $section->getAttribute('data-mode'));
        self::assertSame('600px', self::cssVars($section->getAttribute('style'))['--gpop-height']);
        self::assertSame('plan', $out->text('//section/h3[@class="g-title"]/b'), 'The title accepts HTML by design.');
        self::assertSame(['g-image-popover-stage'], self::classes($out->one('//section/div')));
        $img = $out->one('//div[' . self::hasClass('g-image-popover-stage') . ']/img');
        self::assertSame([$imageUrl, 'The floor plan', 'lazy'], [$img->getAttribute('src'), $img->getAttribute('alt'), $img->getAttribute('loading')]);

        $markers = $out->all('//div[' . self::hasClass('g-popover-marker-wrap') . ']');
        self::assertCount(2, $markers, 'Disabled markers are not shown.');
        self::assertHasClass('g-popover-right', $markers[0]);
        self::assertSame(['left' => '20%', 'top' => '30%'], self::cssVars($markers[0]->getAttribute('style')));
        $button = $out->one('(//div[' . self::hasClass('g-popover-marker-wrap') . '])[1]/button[@class="g-popover-marker"]');
        self::assertSame(['button', 'false', 'Open Kitchen popover'], [$button->getAttribute('type'), $button->getAttribute('aria-expanded'), $button->getAttribute('aria-label')]);
        self::assertSame('fa fa-cutlery', $out->attr('(//button[@class="g-popover-marker"])[1]/i', 'class'));
        $card = '(//article[@class="g-popover-card"])[1]';
        self::assertTrue($out->one($card)->hasAttribute('hidden'));
        self::assertSame([$thumbUrl, 'Kitchen'], [$out->attr("{$card}/img", 'src'), $out->attr("{$card}/img", 'alt')]);
        self::assertSame('Room 1', $out->text("{$card}/div[@class='g-popover-meta']"));
        self::assertSame('Kitchen', $out->text("{$card}/h4"));
        self::assertSame('Big kitchen', $out->text("{$card}/div/p[@class='c']"), 'Content accepts HTML by design.');
        self::assertSame(['/kitchen', 'More'], [$out->attr("{$card}/a", 'href'), $out->text("{$card}/a")]);

        $bare = '(//div[' . self::hasClass('g-popover-marker-wrap') . '])[2]';
        self::assertHasClass('g-popover-top', $out->one($bare));
        self::assertSame(['left' => '50%', 'top' => '50%'], self::cssVars($out->attr($bare, 'style')));
        self::assertSame('fa fa-plus', $out->attr("{$bare}//i", 'class'));
        self::assertSame(0, $out->count("{$bare}//a | {$bare}//img | {$bare}//div[@class='g-popover-meta']"));
    }

    public function testLinkTextWithoutLinkPointsToTheAnchor(): void
    {
        $out = $this->renderParticle('imagepopover', ['items' => [['title' => 'A', 'linktext' => 'Go']]]);

        self::assertSame('#', $out->attr('//article/a', 'href'));
    }

    public function testDefaultAltIsTheTitle(): void
    {
        $out = $this->renderParticle('imagepopover', ['title' => 'Plan <b>A</b>', 'image' => '/images/a.jpg']);

        self::assertSame('Plan <b>A</b>', $out->attr('//section//img', 'alt'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $attributes = ['image' => self::XSS_ATTR, 'alt' => self::XSS_ATTR];
        foreach (['class', 'mode', 'height', 'markercolor', 'popoverwidth', 'radius'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }
        $attributes['items'] = [['title' => 'T', 'content' => 'C', 'icon' => self::XSS_ATTR_ONLY, 'left' => self::XSS_ATTR, 'top' => self::XSS_ATTR_ONLY, 'position' => self::XSS_ATTR_ONLY, 'image' => self::XSS_ATTR, 'meta' => self::XSS_SCRIPT, 'linktext' => self::XSS_SCRIPT, 'link' => self::XSS_ATTR]];

        $out = $this->renderParticle('imagepopover', $attributes);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//div[@class="g-popover-meta"]'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//article/a'));
        self::assertSame(self::XSS_ATTR, $out->attr('//article/a', 'href'));

        $label = $this->renderParticle('imagepopover', ['items' => [['title' => self::XSS_ATTR, 'content' => 'C']]]);
        self::assertSame('Open ' . self::XSS_ATTR . ' popover', $label->attr('//button[@class="g-popover-marker"]', 'aria-label'));

        $js = $this->renderParticle('imagepopover', ['items' => [['title' => 'T', 'linktext' => 'Go', 'link' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//article/a/@href');
    }

    public function testTitleAndContentAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('imagepopover', ['title' => '<b class="t">T</b>', 'items' => [['title' => '<b class="it">I</b>', 'content' => self::XSS_SCRIPT]]]);

        self::assertRawHtmlField($out, '//h3/b[@class="t"]');
        self::assertRawHtmlField($out, '//h4/b[@class="it"]');
        self::assertRawHtmlField($out, '//article/div/script');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('imagepopover', ['mode' => 'hover', 'items' => [['title' => 'Inherited']]]);
        $this->configureParticle('imagepopover', ['mode' => 'click'], 'home');

        self::assertSame('hover', $this->renderParticle('imagepopover')->attr('//section', 'data-mode'));
        $outline = $this->renderParticle('imagepopover', [], 'home');
        self::assertSame('click', $outline->attr('//section', 'data-mode'));
        self::assertSame('Inherited', $outline->text('//article/h4'));
    }
}
