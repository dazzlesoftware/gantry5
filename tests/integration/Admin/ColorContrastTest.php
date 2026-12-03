<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Component\Admin\ColorContrast;
use PHPUnit\Framework\TestCase;

/**
 * Text colour over the admin colour fields (colorContrast() in Twig): black or white by the WCAG contrast
 * ratio, translucent colours composited over the checkerboard. The matrix is shared with
 * tests/js/admin/utils/color-contrast.test.js (the same rule in the colour picker).
 */
final class ColorContrastTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function matrix(): iterable
    {
        $fixture = json_decode((string) file_get_contents(GENESIS_ROOT . '/tests/fixtures/color-contrast.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($fixture['cases'] as $case) {
            yield var_export($case['value'], true) . ' (' . $case['note'] . ')' => [$case['value'], $case['dark']];
        }
    }

    /**
     * @dataProvider matrix
     */
    public function testTheSharedMatrix(?string $value, bool $dark): void
    {
        self::assertSame($dark, ColorContrast::prefersDarkText($value));
    }

    public function testLuminanceAndContrastRatio(): void
    {
        self::assertSame(0.0, ColorContrast::luminance([0.0, 0.0, 0.0]));
        self::assertSame(1.0, ColorContrast::luminance([255.0, 255.0, 255.0]));
        self::assertSame(21.0, ColorContrast::contrastRatio([0.0, 0.0, 0.0], [255.0, 255.0, 255.0]));
        self::assertEqualsWithDelta(4.48, ColorContrast::contrastRatio([119.0, 119.0, 119.0], [255.0, 255.0, 255.0]), 0.005);
        self::assertEqualsWithDelta(5.25, ColorContrast::contrastRatio([255.0, 0.0, 0.0], [0.0, 0.0, 0.0]), 0.005);
    }

    public function testParse(): void
    {
        self::assertSame([0.0, 0.0, 255.0, 128 / 255], ColorContrast::parse('#0000ff80'));
        self::assertSame([255.0, 0.0, 0.0, 136 / 255], ColorContrast::parse('#f008'));
        self::assertSame([10.0, 20.0, 30.0, 0.25], ColorContrast::parse('rgba(10, 20, 30, .25)'));
        self::assertSame([10.0, 20.0, 30.0, 0.25], ColorContrast::parse('rgb(10 20 30 / 25%)'));
        self::assertSame([255.0, 0.0, 0.0, 1.0], ColorContrast::parse('rgba(300, -5, 0, 2)'));
        self::assertSame([0.0, 255.0, 0.0, 0.3], ColorContrast::parse('hsla(120, 100%, 50%, 0.3)'));
        self::assertSame([0.0, 0.0, 0.0, 0.0], ColorContrast::parse(' Transparent '));
        self::assertSame([240.0, 248.0, 255.0, 1.0], ColorContrast::parse('aliceblue'));
        self::assertNull(ColorContrast::parse('rgb(1, 2, 3, 4, 5)'));
        self::assertNull(ColorContrast::parse(null));
    }

    public function testCompositeOverTheCheckerboard(): void
    {
        self::assertSame([[255.0, 255.0, 255.0], [202.0, 202.0, 202.0]], ColorContrast::CHECKERBOARD);
        self::assertSame([127.5, 127.5, 127.5], ColorContrast::composite([0.0, 0.0, 0.0, 0.5], [255.0, 255.0, 255.0]));
        self::assertSame([0.0, 0.0, 255.0], ColorContrast::composite([0.0, 0.0, 255.0, 1.0], [255.0, 255.0, 255.0]));
        // Over a black background a transparent colour needs white text.
        self::assertFalse(ColorContrast::prefersDarkText('transparent', [[0.0, 0.0, 0.0]]));
        self::assertTrue(ColorContrast::prefersDarkText('rgba(255, 255, 255, 0.5)', [[0.0, 0.0, 0.0]]));
    }

    public function testEveryOpaqueColourReachesAa(): void
    {
        $lowest = INF;
        for ($i = 0; $i < 4096; $i++) {
            $colour = [($i >> 8) * 17.0, (($i >> 4) & 15) * 17.0, ($i & 15) * 17.0];
            $hex = sprintf('#%02x%02x%02x', ...array_map('intval', $colour));
            $text = ColorContrast::prefersDarkText($hex) ? [0.0, 0.0, 0.0] : [255.0, 255.0, 255.0];
            $lowest = min($lowest, ColorContrast::contrastRatio($text, $colour));
        }
        self::assertGreaterThanOrEqual(4.5, $lowest);
    }

    /**
     * The phpBB admin renders the colour fields from its own template copies: same function.
     */
    public function testTheColourFieldTemplatesUseColorContrast(): void
    {
        foreach (['platforms/common', 'platforms/phpbb/genesis/admin/common', 'platforms/phpbb/genesis/admin'] as $base) {
            $template = (string) file_get_contents(GENESIS_ROOT . "/{$base}/templates/forms/fields/input/colorpicker.html.twig");
            self::assertStringContainsString("colorContrast(value|lower) ? '' : 'light-text'", $template, $base);
        }
    }
}
