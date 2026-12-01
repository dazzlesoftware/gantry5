<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Pie Progress: an SVG circle filled by genesis-pieprogress.js from data-value.
 */
final class PieprogressOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['pieprogress'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-pie-progress ')]";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('pieprogress');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-pie-progress', 'text-center'], self::classes($root));
        self::assertTrue($root->hasAttribute('data-pie-progress'));
        self::assertSame('75', $root->getAttribute('data-value'));
        self::assertSame('1800', $root->getAttribute('data-duration'));
        self::assertSame('--gpie-size:180px;--gpie-stroke:10;--gpie-track:#e5e5e5;--gpie-active:#3366ff;--gpie-value-color:#222222;--gpie-value-size:32px;--gpie-icon-size:28px;', $root->getAttribute('style'));

        self::assertSame(0, $out->count('//h3'));
        self::assertSame(0, $out->count('//i'), 'No icon by default.');
        self::assertSame(2, $out->count(self::ROOT . "/div[@class='g-pie-circle']/svg[@aria-hidden='true']/circle"));
        self::assertSame(1, $out->count("//circle[@class='g-pie-track']"));
        self::assertSame(1, $out->count("//circle[@class='g-pie-active']"));
        self::assertSame('0%', $out->text("//div[@class='g-pie-center']/span[@data-pie-value]"), 'The script counts up from 0%.');
        self::assertSame(1, $out->count(self::ROOT . '/*'), 'Only the circle: no title, no text.');

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/genesis-pieprogress.js'], $out->scripts('footer'));
    }

    public function testConfiguredValues(): void
    {
        $out = $this->renderParticle('pieprogress', [
            'title' => 'Coffee',
            'percentage' => 42,
            'duration' => 500,
            'circlesize' => 120,
            'borderwidth' => 6,
            'trackcolor' => '#000000',
            'activecolor' => '#ff0000',
            'percentagecolor' => '#00ff00',
            'percentagesize' => 20,
            'icon' => 'fa fa-coffee',
            'iconsize' => 14,
            'text' => '<p>Cups a day</p>',
            'alignment' => 'right',
            'class' => 'stats',
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-pie-progress', 'text-right', 'stats'], self::classes($root));
        self::assertSame('42', $root->getAttribute('data-value'));
        self::assertSame('500', $root->getAttribute('data-duration'));
        self::assertSame('--gpie-size:120px;--gpie-stroke:6;--gpie-track:#000000;--gpie-active:#ff0000;--gpie-value-color:#00ff00;--gpie-value-size:20px;--gpie-icon-size:14px;', $root->getAttribute('style'));
        self::assertSame('Coffee', $out->text(self::ROOT . "/h3[@class='g-title']"));
        self::assertSame(['fa', 'fa-coffee'], self::classes($out->one("//div[@class='g-pie-center']/i")));
        self::assertSame('Cups a day', $out->text(self::ROOT . '/div/p'));
    }

    public function testZeroPercentIsKept(): void
    {
        $out = $this->renderParticle('pieprogress', ['percentage' => 0]);

        self::assertSame('0', $out->attr(self::ROOT, 'data-value'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('pieprogress', [
            'percentage' => self::XSS_ATTR,
            'duration' => self::XSS_ATTR_ONLY,
            'circlesize' => self::XSS_ATTR,
            'trackcolor' => self::XSS_ATTR_ONLY,
            'activecolor' => self::XSS_SCRIPT,
            'icon' => self::XSS_ATTR,
            'alignment' => self::XSS_ATTR_ONLY,
            'class' => self::XSS_ATTR,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr(self::ROOT, 'data-value'));
        self::assertSame(self::XSS_ATTR, $out->attr("//div[@class='g-pie-center']/i", 'class'));
    }

    public function testTitleAndTextAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('pieprogress', ['title' => '<em class="t">T</em>', 'text' => '<strong class="x">X</strong>']);

        self::assertRawHtmlField($out, "//h3/em[@class='t']");
        self::assertRawHtmlField($out, "//strong[@class='x']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('pieprogress', ['percentage' => '', 'alignment' => '', 'circlesize' => null, 'icon' => '', 'title' => null]);

        self::assertSame('75', $out->attr(self::ROOT, 'data-value'));
        self::assertHasClass('text-center', $out->one(self::ROOT));
        self::assertStringContainsString('--gpie-size:180px;', $out->attr(self::ROOT, 'style'));
        self::assertSame(0, $out->count('//i'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('pieprogress', ['percentage' => 10, 'title' => 'Default title']);
        $this->configureParticle('pieprogress', ['percentage' => 90], 'home');

        self::assertSame('10', $this->renderParticle('pieprogress')->attr(self::ROOT, 'data-value'));
        $outline = $this->renderParticle('pieprogress', [], 'home');
        self::assertSame('90', $outline->attr(self::ROOT, 'data-value'));
        self::assertSame('Default title', $outline->text('//h3'));
    }
}
