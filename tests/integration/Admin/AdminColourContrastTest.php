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

    private const JOOMLA = 'platforms/joomla/com_genesis/admin/css-compiled/joomla-g-admin.css';

    private const GRAV = 'platforms/grav/genesis/admin/css-compiled/grav-g-admin.css';

    /** Colour mode the colour tokens (var(--g-admin-*)) are resolved in, see setUp(). */
    private static string $mode = 'light';

    /** Stylesheets the tokens are read from (null: the stylesheet of the selectors). */
    private static ?string $tokenCss = null;

    protected function setUp(): void
    {
        self::$mode = 'light';
        self::$tokenCss = null;
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function commonStylesheets(): iterable
    {
        foreach (['light', 'dark'] as $mode) {
            yield "common, {$mode}" => [self::COMMON, $mode];
            yield "phpBB copy, {$mode}" => ['platforms/phpbb/genesis/admin/common/css-compiled/g-admin.css', $mode];
        }
    }

    /**
     * The same pairs in both colour modes: the stylesheets use colour tokens, so one test checks the light
     * values and the dark values (data-bs-theme="dark", Joomla's dark appearance).
     *
     * @dataProvider commonStylesheets
     */
    public function testTheCommonAdministrationColours(string $file, string $mode): void
    {
        self::$mode = $mode;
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
        self::assertContrast(self::value($css, "{$c} #configurations h4 > *.float-end", 'color'), self::token($css, 'surface'), 'Outline card hint');
        // The colour picker shows black or white text (colorContrast() chooses), never a grey.
        self::assertSame('#000', self::value($css, "{$c} .g-colorpicker input", 'color'));
        self::assertSame('#fff', self::value($css, "{$c} .g-colorpicker.light-text input", 'color'));
    }

    public function testThePhpbbCopyIsTheCommonStylesheet(): void
    {
        self::assertFileEquals(GENESIS_ROOT . '/' . self::COMMON, GENESIS_ROOT . '/platforms/phpbb/genesis/admin/common/css-compiled/g-admin.css');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function modes(): iterable
    {
        yield 'light' => ['light'];
        yield 'dark' => ['dark'];
    }

    /**
     * @dataProvider modes
     */
    public function testJoomlaColours(string $mode): void
    {
        self::$mode = $mode;
        // Joomla loads g-admin.css, then joomla-g-admin.css (which sets the Joomla values of some tokens).
        self::$tokenCss = self::css(self::COMMON) . self::css(self::JOOMLA);
        $css = self::css(self::JOOMLA);
        self::assertContrast('#fff', self::value($css, 'body.com_genesis [data-genesis-container] [data-mode-indicator=production]', 'background-color'), 'Header text');
        self::assertContrast(self::value($css, '[data-genesis-container] .button-primary', 'color'), self::value($css, '[data-genesis-container] .button-primary', 'background'), 'Primary buttons');
        $save = 'body.com_genesis [data-genesis-container] #main-header .button-save';
        self::assertContrast(self::value($css, $save, 'color'), self::value($css, $save, 'background'), 'Header Save button');
        self::assertContrast(self::value($css, '[data-genesis-container] .overview-header .theme-title', 'color'), self::token($css, 'surface'), 'Theme title');
        $footer = self::value(self::css(self::COMMON), '.com_genesis #footer', 'background-color');
        self::assertContrast(self::value($css, 'body.com_genesis #footer a', 'color'), $footer, 'Footer links');
    }

    /**
     * Text and background tokens used together, in the dark mode (Joomla's dark appearance). Light values
     * are the historical colours (the selector based tests above check the light pairs).
     *
     * @return iterable<string, array{string, string, 2?: float, 3?: string}>
     */
    public static function darkTokenPairs(): iterable
    {
        $text = ['text', 'text-soft', 'text-secondary', 'text-muted', 'heading', 'link', 'link-hover', 'link-alt', 'danger-text', 'update-text', 'atom-text'];
        foreach (['surface', 'main-bg', 'surface-muted', 'surface-subtle', 'surface-raised', 'surface-hover'] as $surface) {
            foreach ($text as $colour) {
                yield "{$colour} on {$surface}" => [$colour, $surface];
            }
        }
        yield 'text on surface-sunken' => ['text', 'surface-sunken'];
        yield 'text on surface-strong' => ['text', 'surface-strong'];
        yield 'text-muted on surface-strong' => ['text-muted', 'surface-strong'];
        yield 'input text' => ['input-text', 'input-bg'];
        yield 'input placeholder' => ['input-placeholder', 'input-bg'];
        yield 'disabled input' => ['input-text', 'input-disabled-bg'];
        // Non-text contrast of the input border (WCAG 1.4.11).
        yield 'input border' => ['input-border', 'input-bg', 3.0];
        yield 'input border on its surface' => ['input-border', 'surface', 3.0];
        yield 'navigation' => ['navbar-text', 'navbar-bg'];
        yield 'navigation hover' => ['navbar-hover-text', 'navbar-hover-bg'];
        yield 'navigation active' => ['navbar-active-text', 'navbar-active-bg'];
        yield 'footer text' => ['footer-text', 'footer-bg'];
        yield 'footer link' => ['footer-link', 'footer-bg'];
        yield 'footer link hover' => ['footer-link-hover', 'footer-bg'];
        yield 'footer version' => ['footer-version', 'footer-bg'];
        yield 'layout manager container title' => ['lm-canvas-text', 'lm-canvas'];
        yield 'layout manager spacer' => ['lm-spacer-text', 'lm-spacer-bg'];
        yield 'badge' => ['badge-text', 'badge-bg'];
        yield 'selected item' => ['selected-text', 'selected-bg'];
        yield 'active option' => ['option-active-text', 'option-active-bg', 4.5, 'surface-raised'];
        yield 'inherited settings cover' => ['text', 'inherit-overlay', 4.5, 'surface'];
        yield 'Joomla theme title' => ['brand-text', 'surface'];
        yield 'Joomla theme title on the main background' => ['brand-text', 'main-bg'];
    }

    /**
     * @dataProvider darkTokenPairs
     */
    public function testDarkModeTokenContrast(string $foreground, string $background, float $minimum = 4.5, ?string $under = null): void
    {
        self::$mode = 'dark';
        $css = self::css(self::COMMON) . self::css(self::JOOMLA);
        $bg = self::token($css, $background);
        if ($under !== null) {
            $bg = self::flatten($bg, self::token($css, $under));
        }
        $ratio = self::contrast(self::flatten(self::token($css, $foreground), $bg), $bg);
        self::assertGreaterThanOrEqual($minimum, $ratio, "{$foreground} on {$background}");
    }

    /**
     * Every token has a light and a dark value, and the dark values are opaque where they are backgrounds
     * of text (only overlays, shadows and covers are translucent).
     */
    public function testEveryTokenHasBothValues(): void
    {
        $css = self::css(self::COMMON);
        $light = self::tokens($css, 'light');
        $dark = self::tokens($css, 'dark');
        self::assertGreaterThan(40, count($light));
        self::assertSame(array_keys($light), array_keys($dark));
        // The shared stylesheet uses only defined tokens.
        preg_match_all('/var\(--g-admin-([a-z0-9-]+)\)/', $css, $used);
        self::assertSame([], array_values(array_diff(array_unique($used[1]), array_keys($light))), 'Undefined tokens');
        // No leftovers of the class based dark mode it replaces.
        self::assertStringNotContainsString('genesis-dark-mode', $css . self::css(self::JOOMLA));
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
     * @return iterable<string, array{string, string}>
     */
    public static function alertStylesheets(): iterable
    {
        yield 'WordPress' => ['platforms/wordpress/genesis/admin/css-compiled/wordpress-g-admin.css', 'light'];
        // Grav 2's Admin2 has a dark appearance (the alerts use Grav's colour tokens).
        yield 'Grav, light' => [self::GRAV, 'light'];
        yield 'Grav, dark' => [self::GRAV, 'dark'];
    }

    /**
     * The genesis-core alerts these stylesheets include (hints on the settings pages). The last rule with exactly
     * these selectors counts: the platform stylesheets override the core colours.
     *
     * @dataProvider alertStylesheets
     */
    public function testAlertTextColours(string $file, string $mode): void
    {
        self::$mode = $mode;
        $css = self::css($file);
        $alerts = [
            '.alert, .alert h4' => '.alert',
            '.alert-success, .alert-success h4' => '.alert-success',
            '.alert-danger, .alert-danger h4, .alert-error, .alert-error h4' => '.alert-danger, .alert-error',
            '.alert-info, .alert-info h4' => '.alert-info',
        ];
        foreach ($alerts as $text => $background) {
            self::assertContrast(self::value($css, $text, 'color', true), self::value($css, $background, 'background-color', true), $background);
        }
    }

    /**
     * Grav's stylesheet in both colour modes: Grav 1.7 (light only) and Grav 2, whose Genesis page follows Admin2's
     * appearance (data-bs-theme, see grav-admin/_color-modes.scss).
     *
     * @dataProvider modes
     */
    public function testGravColours(string $mode): void
    {
        self::$mode = $mode;
        // Grav loads g-admin.css, then grav-g-admin.css (with the tokens of the Grav colours).
        self::$tokenCss = self::css(self::COMMON) . self::css(self::GRAV);
        $css = self::css(self::GRAV);
        foreach (['.button', '.button-primary'] as $button) {
            $selector = "#admin-main [data-genesis-container] {$button}";
            self::assertContrast(self::value($css, $selector, 'color'), self::value($css, $selector, 'background'), $button);
        }
        $input = '#admin-main [data-genesis-container] .input-group-btn .button';
        self::assertContrast(self::value($css, $input, 'color'), self::value($css, $input, 'background'), 'Input group buttons');
        $link = self::value($css, '[data-genesis-container] #footer a', 'color');
        self::assertContrast($link, self::value($css, '[data-genesis-container] #footer', 'background'), 'Footer links');
        self::assertContrast($link, self::value($css, '.ga-theme-17x [data-genesis-container] #footer', 'background'), 'Footer links (Grav 1.7 theme)');
        $save = '[data-genesis-container] #main-header .button-save';
        self::assertContrast(self::value($css, $save, 'color'), self::value($css, $save, 'background'), 'Header Save button');
        $state = '[data-genesis-container] .settings-state';
        self::assertContrast(self::value($css, $state, 'color'), self::value($css, $state, 'background'), 'Settings state');

        // Text on the pages (main background and surfaces of the shared stylesheet).
        self::assertContrast(self::value($css, '[data-genesis-container] a', 'color'), self::token($css, 'main-bg'), 'Links on the page');
        self::assertContrast(self::value($css, '[data-genesis-container] a', 'color'), self::token($css, 'surface'), 'Links on cards');
        self::assertContrast(self::value($css, '[data-genesis-container] .page-title', 'color'), self::token($css, 'main-bg'), 'Page title');
        self::assertContrast(self::value($css, '[data-genesis-container] .overview-header .theme-title', 'color'), self::token($css, 'surface'), 'Theme title');

        // Grav 2: the header of the Genesis page and the page around it.
        $header = self::value($css, '.genesis-admin2 [data-genesis-container] #main-header', 'background');
        self::assertContrast(self::value($css, '.ga-theme-17x [data-genesis-container] #main-header', 'color'), $header, 'Header text (Grav 2)');
        self::assertContrast(self::value($css, 'body.genesis-admin2', 'color'), self::value($css, 'body.genesis-admin2', 'background'), 'Page text (Grav 2)');
        self::assertContrast(self::value($css, '.genesis-admin2-bar a', 'color'), self::value($css, '.genesis-admin2-bar', 'background'), 'Bar of the Genesis page (Grav 2)');
    }

    /**
     * Grav's text and background tokens used together, in the light mode (Grav 1.7, Grav 2 light) and the dark
     * mode (Grav 2 with Admin2's dark appearance).
     *
     * @return iterable<string, array{string, string, 2?: float}>
     */
    public static function gravDarkTokenPairs(): iterable
    {
        foreach (['grav-text', 'grav-link', 'grav-link-hover', 'grav-header-text', 'brand-text'] as $text) {
            foreach (['surface', 'main-bg', 'grav-footer-bg', 'grav-page-bg'] as $surface) {
                yield "{$text} on {$surface}" => [$text, $surface];
            }
        }
        yield 'simple button' => ['grav-button-simple-text', 'grav-button-simple-bg'];
        yield 'simple button hover' => ['grav-button-simple-text', 'grav-button-simple-hover'];
        yield 'input group button' => ['grav-button-light-text', 'grav-button-light-bg'];
        yield 'input group button hover' => ['grav-button-light-text', 'grav-button-light-hover'];
        yield 'read-only field' => ['input-text', 'grav-input-readonly-bg'];
        foreach (['alert', 'alert-success', 'alert-danger', 'alert-info'] as $alert) {
            yield "{$alert} text" => ["{$alert}-text", "{$alert}-bg"];
        }
    }

    /**
     * @dataProvider gravDarkTokenPairs
     */
    public function testGravDarkModeTokenContrast(string $foreground, string $background, float $minimum = 4.5): void
    {
        self::$mode = 'dark';
        $css = self::css(self::COMMON) . self::css(self::GRAV);
        $ratio = self::contrast(self::token($css, $foreground), self::token($css, $background));
        self::assertGreaterThanOrEqual($minimum, $ratio, "{$foreground} on {$background}");
    }

    /**
     * Regression: Genesis text on Grav 1.7 inherited the Admin's #6f7b8a (4.3:1), the "simple" buttons were #a2a2a2
     * on #eee (2.2:1).
     *
     * @dataProvider gravDarkTokenPairs
     */
    public function testGravLightModeTokenContrast(string $foreground, string $background, float $minimum = 4.5): void
    {
        self::$mode = 'light';
        $css = self::css(self::COMMON) . self::css(self::GRAV);
        $ratio = self::contrast(self::token($css, $foreground), self::token($css, $background));
        self::assertGreaterThanOrEqual($minimum, $ratio, "{$foreground} on {$background}");
    }

    /**
     * Grav's tokens have a light and a dark value, and Grav's stylesheet uses only defined tokens. The light values
     * are Grav's historical colours (Grav 1.7 has no dark appearance and must look as before).
     */
    public function testEveryGravTokenHasBothValues(): void
    {
        $grav = self::css(self::GRAV);
        $light = self::tokens($grav, 'light');
        $dark = self::tokens($grav, 'dark');
        self::assertNotEmpty($light);
        self::assertSame(array_keys($light), array_keys($dark));
        $defined = array_keys($light + self::tokens(self::css(self::COMMON), 'light'));
        preg_match_all('/var\(--g-admin-([a-z0-9-]+)\)/', $grav, $used);
        self::assertSame([], array_values(array_diff(array_unique($used[1]), $defined)), 'Undefined tokens');

        self::assertSame('#0070a1', $light['grav-link']);
        self::assertSame('#3d424e', $light['grav-header-text']);
        self::assertSame('#f7f7f7', $light['grav-page-bg']);
        self::assertSame('#fcf8e3', $light['alert-bg']);
        self::assertSame('#8a6a32', $light['alert-text']);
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
                return self::resolve($css, $found);
            }
        }
        if ($found !== null) {
            return self::resolve($css, $found);
        }
        self::fail("No {$property} for {$selector}");
    }

    /** A colour token (var(--g-admin-*)) resolved to its value in the current mode. */
    private static function resolve(string $css, string $value): string
    {
        if (preg_match('/^var\(--g-admin-([a-z0-9-]+)\)$/', $value, $m)) {
            return self::token($css, $m[1]);
        }

        return $value;
    }

    /**
     * The value of a token in the current mode: the last definition in the rules of the mode
     * (`:root, [data-bs-theme=light]` or `[data-bs-theme=dark]`, see _color-modes.scss).
     */
    private static function token(string $css, string $name): string
    {
        $tokens = self::tokens(self::$tokenCss ?? $css, self::$mode);
        self::assertArrayHasKey($name, $tokens, "Colour token --g-admin-{$name} ({$name})");

        return $tokens[$name];
    }

    /**
     * @return array<string, string>
     */
    private static function tokens(string $css, string $mode): array
    {
        $selectors = $mode === 'dark' ? ['[data-bs-theme=dark]'] : [':root', '[data-bs-theme=light]'];
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $tokens = [];
        foreach ($rules as $rule) {
            if (array_map(static fn ($s) => trim((string) preg_replace('/\s+/', ' ', $s)), explode(',', $rule[1])) !== $selectors) {
                continue;
            }
            preg_match_all('/--g-admin-([a-z0-9-]+)\s*:\s*([^;]+)/', $rule[2], $values, PREG_SET_ORDER);
            foreach ($values as $value) {
                $tokens[$value[1]] = strtolower(trim($value[2]));
            }
        }

        return $tokens;
    }

    /** A translucent colour (rgba) over a solid background, as rendered. */
    private static function flatten(string $colour, string $background): string
    {
        if (!preg_match('/^rgba\(\s*([\d.]+),\s*([\d.]+),\s*([\d.]+),\s*([\d.]+)\)$/', $colour, $m)) {
            return $colour;
        }
        $under = self::rgb($background);
        $alpha = (float) $m[4];
        $mixed = [];
        foreach ([1, 2, 3] as $i) {
            $mixed[] = round((float) $m[$i] * $alpha + $under[$i - 1] * (1 - $alpha));
        }

        return 'rgb(' . implode(', ', $mixed) . ')';
    }

    /**
     * @return array{float, float, float}
     */
    private static function rgb(string $colour): array
    {
        if (preg_match('/^rgba?\(\s*([\d.]+),\s*([\d.]+),\s*([\d.]+)/', $colour, $m)) {
            return [(float) $m[1], (float) $m[2], (float) $m[3]];
        }
        $hex = ltrim($colour, '#');
        self::assertMatchesRegularExpression('/^([0-9a-f]{3}|[0-9a-f]{6})$/', $hex, "A solid colour: {$colour}");
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return array_map(static fn (string $pair): float => (float) hexdec($pair), str_split($hex, 2));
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
        $rgb = self::rgb($colour);
        $linear = array_map(static function ($channel): float {
            $channel /= 255;

            return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
