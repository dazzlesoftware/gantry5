<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Divider particle: a separator whose look comes from CSS custom properties.
 */
final class DividerOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['divider'];

    private const WRAP = '//div[@id="divider-1-particle"]/div[contains(concat(" ", @class, " "), " g-divider-wrap ")]';

    public function testDefaults(): void
    {
        $out = $this->renderParticle('divider');

        $wrap = $out->one(self::WRAP);
        self::assertSame(['g-divider-wrap', 'g-divider-align-center'], self::classes($wrap));
        self::assertSame([
            '--gdivider-width' => '100%', '--gdivider-tablet-width' => '100%', '--gdivider-mobile-width' => '100%',
            '--gdivider-height' => '10px', '--gdivider-tablet-height' => '10px', '--gdivider-mobile-height' => '10px',
            '--gdivider-vertical-height' => '100px', '--gdivider-border-width' => '1px', '--gdivider-border-style' => 'solid',
            '--gdivider-border-color' => '#cccccc', '--gdivider-radius' => '0px', '--gdivider-margin-top' => '30px',
            '--gdivider-margin-bottom' => '30px', '--gdivider-repeat' => 'no-repeat', '--gdivider-image-size' => 'auto',
        ], self::styles($wrap));

        $divider = $out->one(self::WRAP . '/div[@role="separator"]');
        self::assertSame(['g-divider', 'g-divider-border', 'g-divider-horizontal'], self::classes($divider));
        self::assertFalse($divider->hasAttribute('aria-orientation'));
        self::assertSame(['bootstrap.5'], $out->frameworks());
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('divider', [
            'class' => 'my-divider',
            'type' => 'image',
            'orientation' => 'vertical',
            'image' => 'https://cdn.example/line.png',
            'repeat' => 'repeat-x',
            'imagesize' => 'cover',
            'width' => 300,
            'tabletwidth' => 200,
            'mobilewidth' => 100,
            'widthunit' => 'pixel',
            'height' => 4,
            'verticalheight' => 80,
            'borderwidth' => 3,
            'borderstyle' => 'dashed',
            'bordercolor' => 'rgb(1, 2, 3)',
            'borderradius' => 5,
            'alignment' => 'left',
            'margintop' => 0,
            'marginbottom' => 12,
        ]);

        $wrap = $out->one(self::WRAP);
        self::assertSame(['g-divider-wrap', 'g-divider-align-left', 'my-divider'], self::classes($wrap));
        $styles = self::styles($wrap);
        self::assertSame('300px', $styles['--gdivider-width']);
        self::assertSame('200px', $styles['--gdivider-tablet-width']);
        self::assertSame('4px', $styles['--gdivider-height']);
        self::assertSame('80px', $styles['--gdivider-vertical-height']);
        self::assertSame('3px', $styles['--gdivider-border-width']);
        self::assertSame('dashed', $styles['--gdivider-border-style']);
        self::assertSame('rgb(1, 2, 3)', $styles['--gdivider-border-color']);
        self::assertSame('5px', $styles['--gdivider-radius']);
        self::assertSame('0px', $styles['--gdivider-margin-top']);
        self::assertSame('12px', $styles['--gdivider-margin-bottom']);
        self::assertSame("url('https://cdn.example/line.png')", $styles['--gdivider-image']);
        self::assertSame('repeat-x', $styles['--gdivider-repeat']);
        self::assertSame('cover', $styles['--gdivider-image-size']);

        $divider = $out->one(self::WRAP . '/div[@role="separator"]');
        self::assertSame(['g-divider', 'g-divider-image', 'g-divider-vertical'], self::classes($divider));
        self::assertSame('vertical', $divider->getAttribute('aria-orientation'));
    }

    public function testStreamImageUrl(): void
    {
        $out = $this->renderParticle('divider', ['type' => 'image', 'image' => 'genesis-assets://css/lightcase.css']);

        self::assertSame("url('/assets/common/css/lightcase.css')", self::styles($out->one(self::WRAP))['--gdivider-image'], 'Stream URLs are resolved.');
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('divider', ['type' => '', 'orientation' => 'diagonal', 'width' => '', 'widthunit' => 'unknown', 'height' => null, 'image' => '']);

        $wrap = $out->one(self::WRAP);
        $styles = self::styles($wrap);
        self::assertSame('100%', $styles['--gdivider-width'], 'Empty width falls back to the default; unknown unit means percent.');
        self::assertSame('10px', $styles['--gdivider-height']);
        self::assertArrayNotHasKey('--gdivider-image', $styles);
        self::assertSame(['g-divider', 'g-divider-border', 'g-divider-diagonal'], self::classes($out->one(self::WRAP . '/div[@role="separator"]')));
    }

    public function testPayloadsStayInsideTheirAttributes(): void
    {
        $out = $this->renderParticle('divider', [
            'class' => self::XSS_ATTR_ONLY,
            'alignment' => self::XSS_ATTR,
            'type' => self::XSS_ATTR_ONLY,
            'orientation' => self::XSS_ATTR,
            'bordercolor' => self::XSS_ATTR,
            'borderstyle' => self::XSS_ATTR_ONLY,
            'image' => self::XSS_ATTR,
            'width' => self::XSS_SCRIPT,
        ]);

        self::assertNoInjectedMarkup($out);
        $wrap = $out->one(self::WRAP);
        self::assertStringContainsString('--gdivider-border-color:' . self::XSS_ATTR . ';', $wrap->getAttribute('style'), 'Values stay in the style attribute.');
        self::assertSame(1, $out->count('//div[@role="separator"]'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('divider', ['bordercolor' => '#ff0000', 'borderstyle' => 'dotted']);
        $this->configureParticle('divider', ['bordercolor' => '#00ff00'], 'home');

        self::assertSame('#ff0000', self::styles($this->renderParticle('divider')->one(self::WRAP))['--gdivider-border-color']);

        $styles = self::styles($this->renderParticle('divider', [], 'home')->one(self::WRAP));
        self::assertSame('#00ff00', $styles['--gdivider-border-color']);
        self::assertSame('dotted', $styles['--gdivider-border-style'], 'Inherited from the default outline.');
    }

    /**
     * Custom properties of a style attribute.
     *
     * @return array<string, string>
     */
    private static function styles(\DOMElement $element): array
    {
        $styles = [];
        foreach (array_filter(array_map('trim', explode(';', $element->getAttribute('style')))) as $declaration) {
            [$name, $value] = array_map('trim', explode(':', $declaration, 2)) + [1 => ''];
            $styles[$name] = $value;
        }

        return $styles;
    }
}
