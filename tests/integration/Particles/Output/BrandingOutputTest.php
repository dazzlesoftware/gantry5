<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Branding particle: an HTML text (textarea, raw by design) in a div with CSS classes.
 */
final class BrandingOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['branding'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('branding');

        $root = $out->one('//div[@id="branding-1-particle"]/div');
        self::assertSame(['g-branding', 'branding'], self::classes($root), 'Default CSS class from the blueprint.');
        self::assertSame('Powered by Genesis Framework', $out->text('//div[contains(@class, "g-branding")]'));
        $link = $out->one('//div[contains(@class, "g-branding")]/a');
        self::assertSame('https://dazzlecms.org/', $link->getAttribute('href'));
        self::assertSame('g-powered-by', $link->getAttribute('class'));
    }

    public function testContentAndClasses(): void
    {
        $out = $this->renderParticle('branding', ['content' => 'Made by <strong class="me">Me</strong>', 'css' => ['class' => 'one two']]);

        $root = $out->one('//div[contains(@class, "g-branding")]');
        self::assertSame(['g-branding', 'one', 'two'], self::classes($root));
        self::assertSame('Made by Me', $out->text('//div[contains(@class, "g-branding")]'));
        self::assertRawHtmlField($out, '//div[contains(@class, "g-branding")]/strong[@class="me"]', 'Content is HTML by design (textarea).');
    }

    public function testEmptyContentAndClasses(): void
    {
        $out = $this->renderParticle('branding', ['content' => '', 'css' => ['class' => '']]);

        $root = $out->one('//div[contains(@class, "g-branding")]');
        self::assertSame(['g-branding'], self::classes($root));
        self::assertSame('', $out->text('//div[contains(@class, "g-branding")]'));
    }

    public function testClassCannotBreakOutOfTheAttribute(): void
    {
        $out = $this->renderParticle('branding', ['content' => 'x', 'css' => ['class' => self::XSS_ATTR]]);
        self::assertNoInjectedMarkup($out);

        $out = $this->renderParticle('branding', ['content' => 'x', 'css' => ['class' => self::XSS_ATTR_ONLY]]);
        self::assertNoInjectedMarkup($out);
        self::assertSame('g-branding ' . self::XSS_ATTR_ONLY, $out->attr('//div[@id="branding-1-particle"]/div', 'class'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('branding', ['content' => 'Default branding', 'css' => ['class' => 'from-default']]);
        $this->configureParticle('branding', ['content' => 'Outline branding'], 'home');

        self::assertSame('Default branding', $this->renderParticle('branding')->text('//div[contains(@class, "g-branding")]'));

        $outline = $this->renderParticle('branding', [], 'home');
        self::assertSame('Outline branding', $outline->text('//div[contains(@class, "g-branding")]'));
        self::assertHasClass('from-default', $outline->one('//div[contains(@class, "g-branding")]'), 'Inherited from the default outline.');
    }
}
