<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Date particle: today's date in the selected PHP date format.
 */
final class DateOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['date'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('date');

        $root = $out->one('//div[@id="date-1-particle"]/div');
        self::assertSame(['date'], self::classes($root), 'The CSS class of the blueprint (date) is used.');
        self::assertSame(date('l, F d, Y'), $out->text('//div[@id="date-1-particle"]/div/span'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        foreach (['l, d F', 'D, d F', 'F d', 'd M', 'D, M d, y', 'l', 'j F Y'] as $format) {
            yield $format => [$format];
        }
    }

    /**
     * @dataProvider formats
     */
    public function testFormats(string $format): void
    {
        $out = $this->renderParticle('date', ['date' => ['formats' => $format]]);

        self::assertSame(date($format), $out->text('//div[@id="date-1-particle"]/div/span'));
    }

    public function testCssClass(): void
    {
        $out = $this->renderParticle('date', ['css' => ['class' => 'my-date small']]);

        self::assertSame(['my-date', 'small'], self::classes($out->one('//div[@id="date-1-particle"]/div')));

        $out = $this->renderParticle('date', ['css' => ['class' => '']]);
        self::assertFalse($out->one('//div[@id="date-1-particle"]/div')->hasAttribute('class'), 'No empty class attribute.');
    }

    public function testEmptyFormatUsesTheDefault(): void
    {
        $out = $this->renderParticle('date', ['date' => ['formats' => '']]);

        self::assertSame(date('l, F d, Y'), $out->text('//div[@id="date-1-particle"]/div/span'));
    }

    public function testPayloadsAreEscaped(): void
    {
        // Format characters are replaced by date parts; escaped ones (\x) are kept: the output is escaped.
        $out = $this->renderParticle('date', [
            'date' => ['formats' => '\<\s\c\r\i\p\t\>'],
            'css' => ['class' => self::XSS_ATTR_ONLY],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(0, $out->count('//script'));
        self::assertSame('<script>', $out->text('//div[@id="date-1-particle"]/div/span'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//div[@id="date-1-particle"]/div', 'class'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('date', ['date' => ['formats' => 'F d'], 'css' => ['class' => 'from-default']]);
        $this->configureParticle('date', ['date' => ['formats' => 'd M']], 'home');

        self::assertSame(date('F d'), $this->renderParticle('date')->text('//div[@id="date-1-particle"]//span'));

        $outline = $this->renderParticle('date', [], 'home');
        self::assertSame(date('d M'), $outline->text('//div[@id="date-1-particle"]//span'));
        self::assertSame(['from-default'], self::classes($outline->one('//div[@id="date-1-particle"]/div')));
    }
}
