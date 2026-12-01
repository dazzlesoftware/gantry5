<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Copyright particle: years, owner (HTML by design), owner link, additional text.
 */
final class CopyrightOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['copyright'];

    public function testDefaultsShowTheCurrentYearOnly(): void
    {
        $out = $this->renderParticle('copyright');

        $root = $out->one("//div[@id='copyright-1-particle']/div[contains(concat(' ', normalize-space(@class), ' '), ' g-copyright ')]");
        $year = date('Y');
        self::assertSame("Copyright © {$year}", $out->text("//div[@id='copyright-1-particle']"));
        self::assertSame(0, $out->count('//a'), 'No owner, no link.');
        self::assertSame(0, $out->count('//br'), 'No additional text.');
        self::assertSame(['g-copyright'], self::classes($root));
    }

    public function testYearRangeOwnerLinkAndAdditionalText(): void
    {
        $out = $this->renderParticle('copyright', [
            'date' => ['start' => '2001', 'end' => '2020'],
            'owner' => 'Acme <b>Corp</b>',
            'link' => 'https://acme.example/about',
            'target' => '_blank',
            'additional' => ['text' => 'All rights reserved.'],
            'css' => ['class' => 'my-copy extra'],
        ]);

        $root = $out->first('//div[contains(@class, "g-copyright")]');
        self::assertHasClass('my-copy', $root);
        self::assertHasClass('extra', $root);
        self::assertStringContainsString('Copyright © 2001 - 2020 Acme Corp', $out->text('//div[contains(@class, "g-copyright")]'));

        $link = $out->one('//div[contains(@class, "g-copyright")]/a');
        self::assertSame('https://acme.example/about', $link->getAttribute('href'));
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('Acme <b>Corp</b>', $link->getAttribute('title'), 'The title attribute is the escaped owner.');
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'), 'New window links do not give the opened page window.opener.');
        // Owner accepts HTML by design.
        self::assertSame('Corp', $out->text('//div[contains(@class, "g-copyright")]/a/b'));

        self::assertSame(1, $out->count('//div[contains(@class, "g-copyright")]/br'));
        self::assertStringEndsWith('All rights reserved.', $out->text('//div[contains(@class, "g-copyright")]'));
    }

    public function testSameStartAndEndYearShowsOneYear(): void
    {
        $out = $this->renderParticle('copyright', ['date' => ['start' => '2015', 'end' => '2015']]);

        self::assertSame('Copyright © 2015', $out->text('//div[contains(@class, "g-copyright")]'));
    }

    public function testNowAndEmptyYearsMeanTheCurrentYear(): void
    {
        $year = date('Y');
        $out = $this->renderParticle('copyright', ['date' => ['start' => '1999', 'end' => ' ']]);

        self::assertSame("Copyright © 1999 - {$year}", $out->text('//div[contains(@class, "g-copyright")]'));
    }

    public function testSelfTargetHasNoRel(): void
    {
        $out = $this->renderParticle('copyright', ['owner' => 'Acme', 'link' => '/about', 'target' => '_parent']);

        $link = $out->one('//a');
        self::assertSame('_parent', $link->getAttribute('target'));
        self::assertFalse($link->hasAttribute('rel'));
        self::assertSame('/about', $link->getAttribute('href'));
    }

    public function testLinkWithoutOwnerIsNotShown(): void
    {
        $out = $this->renderParticle('copyright', ['link' => 'https://acme.example']);

        self::assertSame(0, $out->count('//a'));
    }

    public function testPayloadsInAttributesAreEscaped(): void
    {
        $out = $this->renderParticle('copyright', [
            'date' => ['start' => self::XSS_ATTR, 'end' => self::XSS_SCRIPT],
            'owner' => 'Owner',
            'link' => self::XSS_ATTR,
            'target' => self::XSS_ATTR_ONLY,
            'css' => ['class' => self::XSS_ATTR_ONLY],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//a', 'target'));
        self::assertStringContainsString(self::XSS_SCRIPT, $out->text('//div[contains(@class, "g-copyright")]'), 'Years are text.');
    }

    public function testJavascriptLinkStaysInsideTheAttribute(): void
    {
        $out = $this->renderParticle('copyright', ['owner' => 'Owner', 'link' => self::XSS_URL]);

        self::assertJavascriptUrlKept($out, '//a/@href');
        self::assertNoInjectedMarkup($out);
    }

    public function testOwnerAndAdditionalTextAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('copyright', ['owner' => '<em class="owner">Acme</em>', 'additional' => ['text' => '<span class="extra">Extra</span>']]);

        self::assertRawHtmlField($out, '//em[@class="owner"]');
        self::assertRawHtmlField($out, '//span[@class="extra"]');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('copyright', ['owner' => 'Default Owner', 'date' => ['start' => '2000', 'end' => '2010']]);
        $this->configureParticle('copyright', ['owner' => 'Outline Owner'], 'home');

        $default = $this->renderParticle('copyright');
        self::assertStringContainsString('2000 - 2010 Default Owner', $default->text());

        $outline = $this->renderParticle('copyright', [], 'home');
        self::assertStringContainsString('2000 - 2010 Outline Owner', $outline->text(), 'The outline overrides the owner and inherits the years.');

        $instance = $this->renderParticle('copyright', ['owner' => 'Instance Owner'], 'home');
        self::assertStringContainsString('Instance Owner', $instance->text(), 'Layout instance settings override the outline.');
    }

    public function testDisabledInTheOutlineRendersNothing(): void
    {
        $this->configureParticle('copyright', ['enabled' => false]);

        self::assertTrue($this->renderParticle('copyright')->isEmpty());
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('copyright', ['owner' => 12345, 'date' => 'not-an-array', 'link' => '', 'target' => 'unknown', 'additional' => null, 'css' => ['class' => null]]);

        self::assertSame('Copyright © ' . date('Y') . ' 12345', $out->text("//div[contains(@class, 'g-copyright')]"));
        self::assertSame(0, $out->count('//a'), 'An empty link is no link.');
    }
}
