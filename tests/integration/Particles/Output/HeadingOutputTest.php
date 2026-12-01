<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Heading particle: heading text (plain text, line breaks kept), optional link, icon and
 * subtitle (HTML by design), styled with CSS custom properties.
 */
final class HeadingOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['heading'];

    private const WRAP = '//div[@id="heading-1-particle"]/div[contains(concat(" ", @class, " "), " g-heading-wrap ")]';

    public function testDefaults(): void
    {
        $out = $this->renderParticle('heading');

        $wrap = $out->one(self::WRAP);
        self::assertSame(['g-heading-wrap', 'text-left'], self::classes($wrap), 'Bootstrap text alignment utility.');
        self::assertTrue($wrap->hasAttribute('data-heading'));
        self::assertSame('', $wrap->getAttribute('data-font'));
        self::assertStringContainsString('--gheading-size:32px;', $wrap->getAttribute('style'));
        self::assertStringContainsString('--gheading-color:#222222;', $wrap->getAttribute('style'));

        $heading = $out->one(self::WRAP . '/h3');
        self::assertSame(['g-heading'], self::classes($heading));
        self::assertSame('This is a heading', $out->text(self::WRAP . '/h3/span'));
        self::assertSame(0, $out->count('//a'));
        self::assertSame(0, $out->count('//i'));
        self::assertSame(0, $out->count('//p'));

        self::assertSame(['/assets/common/js/heading.js'], $out->scripts('footer'));
        self::assertSame(['bootstrap.5'], $out->frameworks());
    }

    public function testTextElementIconSubtitleAndAlignment(): void
    {
        $out = $this->renderParticle('heading', [
            'text' => "First line\nSecond line",
            'subtitle' => 'Sub <em>title</em>',
            'element' => 'h1',
            'alignment' => 'center',
            'class' => 'mine',
            'icon' => 'fa fa-star',
            'iconposition' => 'after',
            'colortype' => 'gradient',
            'font' => 'family=Roboto',
            'fontsize' => 48,
        ]);

        $wrap = $out->one(self::WRAP);
        self::assertSame(['g-heading-wrap', 'text-center', 'mine'], self::classes($wrap));
        self::assertSame('family=Roboto', $wrap->getAttribute('data-font'));
        self::assertStringContainsString('--gheading-size:48px;', $wrap->getAttribute('style'));

        $heading = $out->one(self::WRAP . '/h1');
        self::assertSame(['g-heading', 'g-heading-gradient'], self::classes($heading));
        self::assertSame(1, $out->count(self::WRAP . '/h1/span/br'), 'Line breaks of the text are kept.');
        self::assertSame('First line Second line', $out->text(self::WRAP . '/h1/span'));
        $icon = $out->one(self::WRAP . '/h1/i');
        self::assertSame(['g-heading-icon', 'fa', 'fa-star'], self::classes($icon));
        self::assertSame('true', $icon->getAttribute('aria-hidden'));
        self::assertSame('span', $icon->previousSibling?->nodeName, 'Icon after the text.');

        self::assertSame('Sub title', $out->text(self::WRAP . '/p[@class="g-heading-subtitle"]'));
        self::assertRawHtmlField($out, self::WRAP . '/p[@class="g-heading-subtitle"]/em', 'The subtitle accepts HTML by design.');
    }

    public function testIconBeforeByDefault(): void
    {
        $out = $this->renderParticle('heading', ['icon' => 'fa fa-star']);

        self::assertSame('i', $out->one(self::WRAP . '/h3')->firstChild?->nodeName);
    }

    public function testLinkTargetsAndRel(): void
    {
        $out = $this->renderParticle('heading', ['link' => '/about']);
        $link = $out->one(self::WRAP . '/a[@class="g-heading-link"]');
        self::assertSame('/about', $link->getAttribute('href'));
        self::assertSame('_self', $link->getAttribute('target'));
        self::assertFalse($link->hasAttribute('rel'));
        self::assertSame(1, $out->count(self::WRAP . '/a/h3'), 'The link wraps the heading element.');

        $link = $this->renderParticle('heading', ['link' => 'https://example.com', 'target' => '_blank', 'nofollow' => true])->one('//a');
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame(['noopener', 'noreferrer', 'nofollow'], preg_split('/\s+/', trim($link->getAttribute('rel'))));

        $link = $this->renderParticle('heading', ['link' => '/x', 'nofollow' => true])->one('//a');
        self::assertSame('nofollow', trim($link->getAttribute('rel')));
    }

    public function testTextIsPlainTextAndAttributesAreEscaped(): void
    {
        $out = $this->renderParticle('heading', [
            'text' => self::XSS_SCRIPT . self::XSS_ATTR,
            'link' => self::XSS_ATTR,
            'target' => self::XSS_ATTR_ONLY,
            'class' => self::XSS_ATTR_ONLY,
            'alignment' => self::XSS_ATTR,
            'icon' => self::XSS_ATTR_ONLY,
            'font' => self::XSS_ATTR,
            'color' => self::XSS_ATTR,
            'margin' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT . self::XSS_ATTR, $out->text('//h3/span'), 'The heading text is escaped (plain text).');
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));
        self::assertSame(self::XSS_ATTR, $out->attr(self::WRAP, 'data-font'));
    }

    public function testJavascriptLinkStaysInsideTheAttribute(): void
    {
        $out = $this->renderParticle('heading', ['link' => self::XSS_URL]);

        self::assertJavascriptUrlKept($out, '//a/@href');
    }

    public function testUnknownElementFallsBackToH3(): void
    {
        foreach (['script', 'h3 onmouseover=alert(1)', self::XSS_ATTR_ONLY, ''] as $element) {
            $out = $this->renderParticle('heading', ['element' => $element, 'text' => 'Title']);

            self::assertNoInjectedMarkup($out, "element {$element}");
            self::assertSame('Title', $out->text(self::WRAP . '/h3[@class="g-heading"]'), "Element '{$element}' is not a heading element of the blueprint.");
        }

        self::assertSame(1, $this->renderParticle('heading', ['element' => 'div'])->count(self::WRAP . '/div[@class="g-heading"]'));
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('heading', ['text' => '', 'fontsize' => 'big', 'iconposition' => 'middle', 'icon' => 'fa fa-x', 'alignment' => '']);

        self::assertSame('This is a heading', $out->text(self::WRAP . '/h3/span'), 'Empty text shows the default.');
        self::assertSame(0, $out->count('//i'), 'Unknown icon position: no icon.');
        self::assertSame(['g-heading-wrap', 'text-left'], self::classes($out->one(self::WRAP)));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('heading', ['text' => 'Default heading', 'element' => 'h2']);
        $this->configureParticle('heading', ['text' => 'Outline heading'], 'home');

        self::assertSame('Default heading', $this->renderParticle('heading')->text(self::WRAP . '/h2'));
        self::assertSame('Outline heading', $this->renderParticle('heading', [], 'home')->text(self::WRAP . '/h2'), 'Element inherited from the default outline.');
    }
}
