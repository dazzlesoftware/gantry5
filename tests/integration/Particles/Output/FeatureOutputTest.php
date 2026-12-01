<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Feature particle: media (icon / image / both / none), title, text, link area
 * and two Bootstrap buttons.
 */
final class FeatureOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['feature'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('feature');

        $root = $out->one("//div[@id='feature-1-particle']/div[@id='g-feature-feature-1']");
        self::assertSame(['g-feature', 'g-feature-top', 'text-left'], self::classes($root));
        self::assertTrue($root->hasAttribute('data-feature'));
        self::assertSame('0', $root->getAttribute('data-button1-present'));
        self::assertSame('0', $root->getAttribute('data-button2-present'));
        foreach (['--gf-icon-size' => '36px', '--gf-icon-color' => '#3366ff', '--gf-icon-hover-color' => '#3366ff', '--gf-border-width' => '1px', '--gf-border-color' => '#dddddd', '--gf-zoom' => '1.2', '--gf-title-margin' => '12px', '--gf-media-gap' => '20px'] as $var => $value) {
            self::assertSame($value, self::cssVar($root, $var), $var);
        }
        self::assertNull(self::cssVar($root, '--gf-padding'), 'No padding override by default.');

        $icon = $out->one(self::byClass('g-feature-media') . '/span[' . self::hasClass('g-feature-icon') . ']');
        self::assertSame('img', $icon->getAttribute('role'));
        self::assertSame('Feature Title', $icon->getAttribute('aria-label'));
        self::assertSame('fa fa-star', $out->attr(self::byClass('g-feature-icon') . '/i', 'class'));
        self::assertSame(['g-feature-media', 'g-feature-media-align-inherit'], self::classes($out->one(self::byClass('g-feature-media'))));

        $title = $out->one(self::byClass('g-feature-content') . '/h3');
        self::assertSame(['g-feature-title', 'g-feature-align-inherit'], self::classes($title));
        self::assertSame('Feature Title', $out->text('//h3'));
        self::assertSame('Add a short description of this feature.', $out->text(self::byClass('g-feature-text')));
        self::assertSame(0, $out->count('//a'), 'No link, no buttons.');
        self::assertSame(0, $out->count('//img'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/feature.js')));
    }

    public function testImageMediaLayoutAndBoxOptions(): void
    {
        $out = $this->renderParticle('feature', [
            'title' => 'Fast <em>sites</em>', 'heading' => 'h2', 'mediatype' => 'both', 'image' => 'https://cdn.example.com/f.png', 'imagewidth' => 120,
            'position' => 'left', 'alignment' => 'center', 'mediaalignment' => 'right', 'titlealignment' => 'left', 'textalignment' => 'right',
            'imagezoom' => 'enable', 'boxborder' => 'show', 'class' => 'feat', 'padding' => '2rem', 'titlefontsize' => 30, 'titlefont' => 'family=Inter',
        ]);

        $root = $out->one("//div[@id='g-feature-feature-1']");
        self::assertSame(['g-feature', 'g-feature-left', 'text-center', 'feat', 'has-image-zoom', 'has-box-border'], self::classes($root));
        self::assertSame('2rem', self::cssVar($root, '--gf-padding'));
        self::assertSame('30px', self::cssVar($root, '--gf-title-size'));
        self::assertSame('family=Inter', $root->getAttribute('data-title-font'));

        self::assertSame(['g-feature-media', 'g-feature-media-align-right'], self::classes($out->one(self::byClass('g-feature-media'))));
        $img = $out->one(self::byClass('g-feature-image') . '/img');
        self::assertSame('https://cdn.example.com/f.png', $img->getAttribute('src'));
        self::assertSame('Fast sites', $img->getAttribute('alt'), 'Alt defaults to the title without its HTML.');
        self::assertSame('120', $img->getAttribute('width'));
        self::assertSame('lazy', $img->getAttribute('loading'));
        self::assertSame(1, $out->count(self::byClass('g-feature-icon')), 'Both: image and icon.');
        self::assertSame('Fast sites', $out->attr(self::byClass('g-feature-icon'), 'aria-label'));

        self::assertSame(['g-feature-title', 'g-feature-align-left'], self::classes($out->one('//h2')));
        self::assertSame('sites', $out->text('//h2/em'), 'Title accepts HTML by design.');
        self::assertSame(['g-feature-text', 'g-feature-align-right'], self::classes($out->one(self::byClass('g-feature-text'))));

        $image = $this->renderParticle('feature', ['mediatype' => 'image', 'image' => 'https://cdn.example.com/f.png', 'imagealt' => 'Custom alt']);
        self::assertSame(0, $image->count(self::byClass('g-feature-icon')));
        self::assertSame('Custom alt', $image->attr('//img', 'alt'));

        $none = $this->renderParticle('feature', ['mediatype' => 'none', 'image' => 'https://cdn.example.com/f.png']);
        self::assertSame(0, $none->count(self::byClass('g-feature-media')));
    }

    public function testLinkAreas(): void
    {
        $title = $this->renderParticle('feature', ['link' => 'https://example.com', 'linktarget' => '_blank']);
        $a = $title->one('//h3/a');
        self::assertSame('https://example.com', $a->getAttribute('href'));
        self::assertSame('_blank', $a->getAttribute('target'));
        self::assertSame('noopener noreferrer', $a->getAttribute('rel'));
        self::assertSame(0, $title->count(self::byClass('g-feature-media') . '/a'), 'Link area "title" by default.');

        $media = $this->renderParticle('feature', ['link' => '/page', 'linkarea' => 'media']);
        self::assertSame('/page', $media->attr(self::byClass('g-feature-media') . '/a', 'href'));
        self::assertSame('_self', $media->attr(self::byClass('g-feature-media') . '/a', 'target'));
        self::assertFalse($media->one(self::byClass('g-feature-media') . '/a')->hasAttribute('rel'));
        self::assertSame(0, $media->count('//h3/a'));

        $both = $this->renderParticle('feature', ['link' => '/page', 'linkarea' => 'both']);
        self::assertSame(2, $both->count('//a[@href="/page"]'));

        $noLink = $this->renderParticle('feature', ['linkarea' => 'both']);
        self::assertSame(0, $noLink->count('//a'), 'No link: nothing linked.');
    }

    public function testButtons(): void
    {
        $out = $this->renderParticle('feature', [
            'buttonalignment' => 'center',
            'button1' => 'Start', 'button1link' => '/start', 'button1target' => '_blank', 'button1size' => 'lg', 'button1shape' => 'pill', 'button1fullwidth' => 'enable', 'button1icon' => 'fa fa-play', 'button1iconposition' => 'right', 'button1fontsize' => 18,
            'button2' => 'More', 'button2style' => 'custom', 'button2background' => '#abcdef',
        ]);

        $root = $out->one("//div[@id='g-feature-feature-1']");
        self::assertSame('1', $root->getAttribute('data-button1-present'));
        self::assertSame('1', $root->getAttribute('data-button2-present'));
        self::assertSame('18', $root->getAttribute('data-button1-size'));

        self::assertSame(['g-feature-buttons', 'g-feature-buttons-align-center'], self::classes($out->one(self::byClass('g-feature-buttons'))));
        $buttons = $out->all(self::byClass('g-feature-buttons') . '/a');
        self::assertCount(2, $buttons);

        self::assertSame(['btn', 'btn-primary', 'g-feature-button-pill', 'g-feature-button-full', 'btn-lg'], self::classes($buttons[0]));
        self::assertSame('/start', $buttons[0]->getAttribute('href'));
        self::assertSame('noopener noreferrer', $buttons[0]->getAttribute('rel'));
        self::assertFalse($buttons[0]->hasAttribute('style'));
        self::assertSame(['span', 'i'], array_map(static fn (\DOMElement $e): string => $e->tagName, $out->all(self::byClass('g-feature-buttons') . '/a[1]/*')));
        self::assertSame('Start', RenderedParticle::normalize($buttons[0]->textContent));

        self::assertSame(['btn', 'btn-custom', 'g-feature-button-rounded', 'g-feature-button-outline'], self::classes($buttons[1]), 'Button 2 defaults to the outline appearance.');
        self::assertSame('#abcdef', self::cssVar($buttons[1], '--gf-btn-bg'));
        self::assertSame('#e91e63', self::cssVar($buttons[1], '--gf-btn-color'));
        self::assertSame('#', $buttons[1]->getAttribute('href'), 'Missing link: #.');
        self::assertSame('_self', $buttons[1]->getAttribute('target'));

        $default2 = $this->renderParticle('feature', ['button2' => 'Two']);
        self::assertSame(['btn', 'btn-outline-primary', 'g-feature-button-rounded', 'g-feature-button-outline'], self::classes($default2->one('//a')));
    }

    public function testButtonTextIsPlainTextAndPayloadsAreEscaped(): void
    {
        $settings = [
            'heading' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR, 'position' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'icon' => self::XSS_ATTR,
            'mediatype' => 'both', 'image' => self::XSS_ATTR, 'imagealt' => self::XSS_ATTR_ONLY, 'imagewidth' => self::XSS_ATTR,
            'link' => self::XSS_ATTR, 'linktarget' => self::XSS_ATTR_ONLY, 'linkarea' => 'both', 'padding' => self::XSS_ATTR, 'boxshadow' => self::XSS_ATTR_ONLY,
            'titlefont' => self::XSS_ATTR, 'textfont' => self::XSS_ATTR_ONLY, 'titlefontsize' => self::XSS_ATTR,
            'button1' => self::XSS_SCRIPT, 'button1link' => self::XSS_ATTR, 'button1target' => self::XSS_ATTR_ONLY, 'button1style' => 'custom', 'button1color' => self::XSS_ATTR, 'button1icon' => self::XSS_ATTR_ONLY, 'button1size' => self::XSS_ATTR, 'button1shape' => self::XSS_ATTR_ONLY,
            'button2' => self::XSS_ATTR, 'button2link' => self::XSS_URL, 'button2font' => self::XSS_ATTR, 'button2fontweight' => self::XSS_ATTR_ONLY,
        ];
        foreach (['iconcolor', 'iconbackground', 'iconbordercolor', 'background', 'bordercolor', 'titlecolor', 'textcolor', 'iconsize', 'mediagap'] as $key) {
            $settings[$key] = self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('feature', $settings);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text(self::byClass('g-feature-buttons') . '/a[1]/span'), 'Button labels are plain text.');
        self::assertSame(self::XSS_ATTR, $out->text(self::byClass('g-feature-buttons') . '/a[2]/span'));
        self::assertSame('Feature Title', $out->text('//h3'), 'Unknown title element: h3.');
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//img', 'alt'));
        self::assertJavascriptUrlKept($out, self::byClass('g-feature-buttons') . '/a[2]/@href');

        $raw = $this->renderParticle('feature', ['title' => '<b class="t">T</b>', 'text' => '<p class="x">X</p>']);
        self::assertRawHtmlField($raw, '//h3/b[@class="t"]', 'Title accepts HTML by design.');
        self::assertRawHtmlField($raw, self::byClass('g-feature-text') . '/p[@class="x"]', 'Text accepts HTML by design.');
        self::assertSame('T', $raw->attr(self::byClass('g-feature-icon'), 'aria-label'), 'aria-label has no markup.');
    }

    public function testEmptyAndUnknownValues(): void
    {
        $out = $this->renderParticle('feature', ['title' => '', 'text' => '', 'mediatype' => 'video', 'icon' => '', 'position' => '', 'button1' => '', 'linkarea' => 'nowhere', 'link' => '/x']);

        self::assertSame(0, $out->count('//h3'));
        self::assertSame(0, $out->count(self::byClass('g-feature-text')));
        self::assertSame(0, $out->count(self::byClass('g-feature-buttons')));
        self::assertSame(0, $out->count('//a'), 'Unknown link area: nothing linked.');
        self::assertSame(1, $out->count(self::byClass('g-feature-media')), 'Unknown media type: empty media box.');
        self::assertSame(0, $out->count(self::byClass('g-feature-media') . '/*'));
        self::assertSame(['g-feature', 'g-feature-top', 'text-left'], self::classes($out->one("//div[@id='g-feature-feature-1']")));
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('feature', ['title' => 'Default', 'icon' => 'fa fa-rocket']);
        $this->configureParticle('feature', ['title' => 'Outline'], 'about');

        $outline = $this->renderParticle('feature', [], 'about');
        self::assertSame('Outline', $outline->text('//h3'));
        self::assertSame('fa fa-rocket', $outline->attr(self::byClass('g-feature-icon') . '/i', 'class'));
        self::assertSame('Default', $this->renderParticle('feature')->text('//h3'));
    }
}
