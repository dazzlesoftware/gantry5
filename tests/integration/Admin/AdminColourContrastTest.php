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
        foreach (['fresh', 'light', 'blue', 'coffee', 'ectoplasm', 'midnight', 'ocean', 'sunrise'] as $scheme) {
            yield $scheme => [$scheme];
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
