<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use PHPUnit\Framework\TestCase;

/**
 * Colour contrast of the layout manager page (the page the end-to-end axe scan checks,
 * tests/e2e/support/a11y-baseline.ts): text and its background in the compiled administration
 * stylesheets reach WCAG AA (4.5:1 for normal text). Each pair is one the scan reported.
 */
final class AdminColourContrastTest extends TestCase
{
    private const COMMON = 'platforms/common/css-compiled/g-admin.css';

    /**
     * @return iterable<string, array{string}>
     */
    public static function commonStylesheets(): iterable
    {
        yield 'common' => [self::COMMON];
        yield 'phpBB copy' => ['platforms/phpbb/genesis/admin/common/css-compiled/g-admin.css'];
    }

    /**
     * @dataProvider commonStylesheets
     */
    public function testTheCommonAdministrationColours(string $file): void
    {
        $css = self::css($file);
        $c = '[data-genesis-container]';

        $header = self::value($css, "{$c} [data-mode-indicator=production]", 'background-color');
        self::assertContrast(self::value($css, "{$c} #main-header", 'color'), $header, 'Header text');

        self::assertContrast(
            self::value($css, "{$c} #navbar ul li:not(.config-select-wrap) a", 'color'),
            self::value($css, "{$c} .navbar-block", 'background'),
            'Navigation links'
        );

        foreach (['.button', '.button-primary'] as $button) {
            self::assertContrast(self::value($css, "{$c} {$button}", 'color'), self::value($css, "{$c} {$button}", 'background'), $button);
        }

        // Layout manager blocks: white titles and secondary lines.
        $blocks = "{$c} .lm-blocks .particle";
        self::assertSame('#fff', self::value($css, $blocks, 'color'));
        self::assertSame('#fff', self::value($css, "{$blocks} > span span:last-child", 'color'), 'The secondary line (particle type) is not translucent.');
        $backgrounds = [self::value($css, $blocks, 'background-color'), self::value($css, "{$c} .lm-blocks .system", 'background-color'), self::value($css, "{$c} .lm-blocks .particle, {$c} .lm-blocks .position", 'background')];
        foreach (['dynamic-content', 'general', 'content', 'media', 'slider'] as $category) {
            $backgrounds[] = self::value($css, "{$blocks}.particle-category-{$category}", 'background-color');
        }
        foreach ($backgrounds as $background) {
            self::assertContrast('#fff', $background, 'Block title');
        }
        self::assertContrast(self::value($css, "{$c} .lm-blocks .spacer", 'color', true), self::value($css, "{$c} .lm-blocks .spacer", 'background-color'), 'Spacer');

        self::assertContrast(self::value($css, "{$c} .grid-structure-menu", 'color'), self::value($css, "{$c} .grid-structure-menu", 'background'), 'Row menu');
        self::assertContrast(
            self::value($css, "{$c} .lm-blocks [data-lm-blocktype=container] .container-wrapper", 'color'),
            self::value($css, "{$c} .lm-blocks [data-lm-blocktype=container]", 'background'),
            'Container title'
        );

        $footer = self::value($css, '.com_genesis #footer', 'background-color');
        self::assertContrast(self::value($css, '.com_genesis #footer', 'color'), $footer, 'Footer text');
        self::assertContrast(self::value($css, '.com_genesis #footer a', 'color'), $footer, 'Footer links');
        self::assertContrast(self::value($css, '.com_genesis #footer .g-version', 'color'), $footer, 'Footer version');

        // Other pages: selected selectize items, the default outline badge and the outline card hints.
        $item = '.g-selectize-control.g-multi .g-selectize-input > div';
        self::assertContrast(self::value($css, $item, 'color'), self::value($css, $item, 'background'), 'Selected items');
        self::assertContrast('#fff', self::value($css, "{$c} #configurations .outline-is-default:after", 'background'), 'Default outline badge');
        self::assertContrast(self::value($css, "{$c} #configurations h4 > *.float-end", 'color'), '#fff', 'Outline card hint');
        // The colour picker shows black or white text (colorContrast() chooses), never a grey.
        self::assertSame('#000', self::value($css, "{$c} .g-colorpicker input", 'color'));
        self::assertSame('#fff', self::value($css, "{$c} .g-colorpicker.light-text input", 'color'));
    }

    public function testThePhpbbCopyIsTheCommonStylesheet(): void
    {
        self::assertFileEquals(GENESIS_ROOT . '/' . self::COMMON, GENESIS_ROOT . '/platforms/phpbb/genesis/admin/common/css-compiled/g-admin.css');
    }

    public function testJoomlaColours(): void
    {
        $css = self::css('platforms/joomla/com_genesis/admin/css-compiled/joomla-g-admin.css');
        self::assertContrast('#fff', self::value($css, 'body.com_genesis [data-genesis-container] [data-mode-indicator=production]', 'background-color'), 'Header text');
        self::assertContrast(self::value($css, '[data-genesis-container] .button-primary', 'color'), self::value($css, '[data-genesis-container] .button-primary', 'background'), 'Primary buttons');
        $save = 'body.com_genesis [data-genesis-container] #main-header .button-save';
        self::assertContrast(self::value($css, $save, 'color'), self::value($css, $save, 'background'), 'Header Save button');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wordpressSchemes(): iterable
    {
        // Every colour scheme of WordPress 6.8+ (wp-admin/css/colors).
        foreach (['fresh', 'light', 'modern', 'blue', 'coffee', 'ectoplasm', 'midnight', 'ocean', 'sunrise'] as $scheme) {
            yield $scheme => [$scheme];
        }
    }

    /**
     * Each Genesis accent is its WordPress scheme's highlight colour, only darker (same hue): the scheme
     * colours are in the comment of configuration/admin/_colors.scss.
     *
     * @dataProvider wordpressSchemes
     */
    public function testWordpressAccentsKeepTheSchemeHue(string $name): void
    {
        $highlights = ['fresh' => '#2271b1', 'light' => '#888888', 'modern' => '#3858e9', 'blue' => '#096484', 'coffee' => '#c7a589', 'ectoplasm' => '#a3b745', 'midnight' => '#e14d43', 'ocean' => '#9ebaa0', 'sunrise' => '#dd823b'];
        $css = self::css('platforms/wordpress/genesis/admin/css-compiled/wordpress-g-admin.css');
        $accent = self::value($css, "body.genesis.admin-color-{$name} [data-genesis-container] [data-mode-indicator=production]", 'background-color');
        [$h1, $s1, $l1] = self::hsl($highlights[$name]);
        [$h2, $s2, $l2] = self::hsl($accent);
        self::assertEqualsWithDelta($h1, $h2, 1.5, "{$name}: hue of {$accent}");
        self::assertEqualsWithDelta($s1, $s2, 1.5, "{$name}: saturation of {$accent}");
        self::assertLessThanOrEqual($l1, $l2, "{$name}: {$accent} is not lighter than the scheme");
        // The smallest whole-percent darkening of the scheme colour: one percent less is below 4.5:1 with white.
        $steps = (int) round($l1 - $l2);
        if ($steps > 0) {
            self::assertLessThan(4.5, self::contrast('#fff', self::hslToHex($h1, $s1, $l1 - $steps + 1)), "{$name}: {$accent} is darker than needed");
        }
    }

    /**
     * @dataProvider wordpressSchemes
     */
    public function testWordpressColoursOfEachAdminColourScheme(string $name): void
    {
        $css = self::css('platforms/wordpress/genesis/admin/css-compiled/wordpress-g-admin.css');
        $scheme = "body.genesis.admin-color-{$name} [data-genesis-container]";
        $accent = self::value($css, "{$scheme} [data-mode-indicator=production]", 'background-color');
        self::assertContrast('#fff', $accent, 'Header text');
        self::assertContrast($accent, '#fff', 'The accent as text');
        foreach (["{$scheme} .button-primary", "{$scheme} #main-header .button-save"] as $button) {
            self::assertContrast(self::value($css, $button, 'color'), self::value($css, $button, 'background'), $button);
        }

        // Links in the accent on the grey footers (Genesis and WordPress).
        $footer = self::value($css, "body.genesis.admin-color-{$name} #wpfooter", 'background-color');
        self::assertContrast(self::value($css, "body.genesis.admin-color-{$name} #wpfooter a", 'color'), $footer, 'WordPress footer links');
        self::assertContrast(self::value($css, "body.genesis.admin-color-{$name} #footer a", 'color'), $footer, 'Genesis footer links');

        // Keyboard focus: an outline in the accent, 3:1 against the page backgrounds; white in the header.
        $focus = "{$scheme} a:focus-visible";
        self::assertSame('2px solid ' . $accent, self::value($css, $focus, 'outline'));
        foreach (['#fff', '#f1f1f1'] as $background) {
            self::assertGreaterThanOrEqual(3.0, self::contrast($accent, $background), "Focus outline on {$background}");
        }
        self::assertSame('#fff', self::value($css, "{$scheme} #main-header a:focus-visible", 'outline-color'));
        self::assertGreaterThanOrEqual(3.0, self::contrast('#fff', $accent), 'Focus outline in the header');
    }

    public function testWordpressPagesKeepTheWordpressTextColour(): void
    {
        // body.genesis used to set #ddd: WordPress notices (update nag) inherited it, 1.35:1 on white.
        $css = self::css('platforms/wordpress/genesis/admin/css-compiled/wordpress-g-admin.css');
        preg_match_all('/(?:^|\})\s*body\.genesis\s*\{([^{}]*)\}/', $css, $rules);
        self::assertNotEmpty($rules[1]);
        foreach ($rules[1] as $body) {
            self::assertDoesNotMatchRegularExpression('/(?<![-\w])color\s*:/', $body);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function alertStylesheets(): iterable
    {
        yield 'WordPress' => ['platforms/wordpress/genesis/admin/css-compiled/wordpress-g-admin.css'];
        yield 'Grav' => ['platforms/grav/genesis/admin/css-compiled/grav-g-admin.css'];
    }

    /**
     * The genesis-core alerts these stylesheets include (hints on the settings pages).
     *
     * @dataProvider alertStylesheets
     */
    public function testAlertTextColours(string $file): void
    {
        $css = self::css($file);
        $alerts = [
            '.alert, .alert h4' => '.alert',
            '.alert-success, .alert-success h4' => '.alert-success',
            '.alert-danger, .alert-danger h4, .alert-error, .alert-error h4' => '.alert-danger',
            '.alert-info, .alert-info h4' => '.alert-info',
        ];
        foreach ($alerts as $text => $background) {
            self::assertContrast(self::value($css, $text, 'color', true), self::value($css, $background, 'background-color'), $background);
        }
    }

    public function testGravColours(): void
    {
        $css = self::css('platforms/grav/genesis/admin/css-compiled/grav-g-admin.css');
        foreach (['.button', '.button-primary'] as $button) {
            $selector = "#admin-main [data-genesis-container] {$button}";
            self::assertContrast(self::value($css, $selector, 'color'), self::value($css, $selector, 'background'), $button);
        }
        $link = self::value($css, '[data-genesis-container] #footer a', 'color');
        self::assertContrast($link, self::value($css, '[data-genesis-container] #footer', 'background'), 'Footer links');
        self::assertContrast($link, self::value($css, '.ga-theme-17x [data-genesis-container] #footer', 'background'), 'Footer links (Grav 1.7 theme)');
        $save = '[data-genesis-container] #main-header .button-save';
        self::assertContrast(self::value($css, $save, 'color'), self::value($css, $save, 'background'), 'Header Save button');
        $state = '[data-genesis-container] .settings-state';
        self::assertContrast(self::value($css, $state, 'color'), self::value($css, $state, 'background'), 'Settings state');
    }

    private static function css(string $file): string
    {
        $css = (string) file_get_contents(GENESIS_ROOT . '/' . $file);

        return (string) preg_replace('#/\*.*?\*/#s', '', $css);
    }

    /**
     * The value of a property in the first rule whose selector list contains $selector (a selector,
     * or several separated by ", " that must all be in the list). With $exact, the list is only
     * those, and the last such rule counts (a later rule with the same selectors overrides).
     */
    private static function value(string $css, string $selector, string $property, bool $exact = false): string
    {
        $wanted = array_map('trim', explode(', ', $selector));
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $found = null;
        foreach ($rules as $rule) {
            $selectors = array_map(static fn ($s) => trim((string) preg_replace('/\s+/', ' ', $s)), explode(',', $rule[1]));
            if (array_diff($wanted, $selectors) !== [] || ($exact && count($selectors) !== count($wanted)) || !preg_match('/(?:^|;|\s)' . preg_quote($property, '/') . '\s*:\s*([^;!]+)/', $rule[2], $value)) {
                continue;
            }

            $found = strtolower(trim($value[1]));
            if (!$exact) {
                return $found;
            }
        }
        if ($found !== null) {
            return $found;
        }
        self::fail("No {$property} for {$selector}");
    }

    private static function assertContrast(string $foreground, string $background, string $what): void
    {
        self::assertGreaterThanOrEqual(4.5, self::contrast($foreground, $background), "{$what}: {$foreground} on {$background}");
    }

    private static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /**
     * @return array{float, float, float} Hue (degrees), saturation and lightness (percent) of a hex colour.
     */
    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = array_map(static fn ($v) => hexdec($v) / 255, str_split(ltrim($hex, '#'), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $h = $s = 0.0;
        if ($max !== $min) {
            $d = $max - $min;
            $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
            $h = match ($max) {
                $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
                $g => ($b - $r) / $d + 2,
                default => ($r - $g) / $d + 4,
            } * 60;
        }

        return [$h, $s * 100, $l * 100];
    }

    private static function hslToHex(float $h, float $s, float $l): string
    {
        $s /= 100;
        $l /= 100;
        $a = $s * min($l, 1 - $l);
        $f = static function (int $n) use ($h, $l, $a): string {
            $k = fmod($n + $h / 30, 12);

            return sprintf('%02x', (int) round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1)))));
        };

        return '#' . $f(0) . $f(8) . $f(4);
    }

    private static function luminance(string $colour): float
    {
        if (preg_match('/^rgba?\(\s*([\d.]+),\s*([\d.]+),\s*([\d.]+)/', $colour, $m)) {
            $rgb = [(float) $m[1], (float) $m[2], (float) $m[3]];
        } else {
            $hex = ltrim($colour, '#');
            self::assertMatchesRegularExpression('/^([0-9a-f]{3}|[0-9a-f]{6})$/', $hex, "A solid colour: {$colour}");
            if (strlen($hex) === 3) {
                $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            }
            $rgb = array_map('hexdec', str_split($hex, 2));
        }
        $linear = array_map(static function ($channel): float {
            $channel /= 255;

            return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
