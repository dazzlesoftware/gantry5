<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Argon for phpBB: the style's templates and stylesheets inside a Genesis page.
 *
 * Found by the phpBB end-to-end tests and the review of their screenshots:
 * - prosilver's navigation bars were ARIA menu bars (role="menubar"/"menu"/"menuitem") whose <li> were neither
 *   menu items nor list items, and the Quick links toggle lost its only text at narrow widths (axe);
 * - their class, navbar, is also Bootstrap's: Bootstrap's flex .navbar shrank phpBB's bar to its content (phpBB
 *   then shortened the breadcrumbs to "B... Gen..."), and prosilver's .navbar colours landed on Genesis' menu;
 * - the header bar kept only the search box: an empty dark bar above it;
 * - <body id="phpbb" class="nojs ..."> was gone (Genesis renders <body>): phpBB's scripts and the theme's .hasjs,
 *   .rtl, ... rules had no element to work with;
 * - prosilver's element rules (ul, li, h1, a, button, ...) applied to the whole Genesis page.
 */
final class PhpbbArgonStyleMarkupTest extends TestCase
{
    private const STYLE = __DIR__ . '/../../themes/argon/phpbb';

    private function template(string $name): string
    {
        return (string) file_get_contents(self::STYLE . '/template/' . $name);
    }

    /** Template markup without Twig comments. */
    private function markup(string $name): string
    {
        return (string) preg_replace('/\{#.*?#\}/s', '', $this->template($name));
    }

    public function testTheNavigationBarsAreListsInNavigationLandmarks(): void
    {
        foreach (['navbar_header.html', 'navbar_footer.html', 'overall_footer.html'] as $name) {
            $markup = $this->markup($name);
            self::assertDoesNotMatchRegularExpression('/role="(menubar|menu|menuitem)"/', $markup, $name);
            self::assertDoesNotMatchRegularExpression('/class="navbar[" ]/', $markup, "{$name}: Bootstrap's .navbar");
        }

        $header = $this->markup('navbar_header.html');
        self::assertSame(2, substr_count($header, '<nav '), 'board links and breadcrumbs');
        self::assertStringContainsString('aria-label="{{ lang(\'GENESIS_PHPBB_NAV_BOARD\') }}"', $header);
        self::assertStringContainsString('aria-label="{{ lang(\'GENESIS_PHPBB_NAV_BREADCRUMBS\') }}"', $header);
        self::assertStringContainsString('<label for="keywords" class="sr-only">', $header);
        self::assertMatchesRegularExpression('/<a href="#" class="dropdown-trigger" role="button" aria-expanded="false" aria-controls="quick-links-dropdown">/', $header);

        $footer = $this->markup('navbar_footer.html');
        self::assertStringContainsString('aria-label="{{ lang(\'GENESIS_PHPBB_NAV_FOOTER\') }}"', $footer);

        // The extension provides the landmark names.
        $lang = (string) file_get_contents(__DIR__ . '/../../platforms/phpbb/genesis/language/en/genesis_frontend.php');
        foreach (['GENESIS_PHPBB_NAV_BOARD', 'GENESIS_PHPBB_NAV_BREADCRUMBS', 'GENESIS_PHPBB_NAV_FOOTER', 'GENESIS_PHPBB_MORE_LINKS'] as $key) {
            self::assertStringContainsString("'{$key}' =>", $lang);
        }
        $listener = (string) file_get_contents(__DIR__ . '/../../platforms/phpbb/genesis/event/listener.php');
        self::assertStringContainsString("'lang_set' => 'genesis_frontend'", $listener);
    }

    public function testThePageHasPhpbbsWrapperAndNoHeaderBar(): void
    {
        $header = $this->markup('overall_header.html');

        self::assertStringContainsString('<div id="phpbb" class="phpbb-page nojs notouch section-{SCRIPT_NAME} {S_CONTENT_DIRECTION} {BODY_CLASS}">', $header);
        self::assertStringNotContainsString('class="headerbar"', $header);
        self::assertStringNotContainsString('role="banner"', $header);
        self::assertStringNotContainsString('role="main"', $header);
        // The header bar's template events stay, for extensions.
        foreach (['overall_header_headerbar_before', 'overall_header_headerbar_after', 'overall_header_navbar_before'] as $event) {
            self::assertStringContainsString("<!-- EVENT {$event} -->", $header);
        }
        foreach (['overall_header_searchbox_before', 'overall_header_searchbox_after'] as $event) {
            self::assertStringContainsString("<!-- EVENT {$event} -->", $this->markup('navbar_header.html'));
        }

        $footer = $this->markup('overall_footer.html');
        self::assertStringNotContainsString('role="contentinfo"', $footer);
        self::assertMatchesRegularExpression('#</div>\{\# \#phpbb \(overall_header\.html\) \#\}#', $this->template('overall_footer.html'));
    }

    public function testTheThemeStylesheetsApplyToPhpbbsPageOnly(): void
    {
        foreach (glob(self::STYLE . '/theme/*.css') as $file) {
            $name = basename($file);
            if ($name === 'stylesheet.css') {
                continue;
            }
            $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
            // Strip at-rule preludes; every selector list is followed by a block.
            preg_match_all('/(?:^|[{};])\s*([^{};@]+)\{/', $css, $matches);
            foreach ($matches[1] as $list) {
                foreach (explode(',', $list) as $selector) {
                    $selector = trim($selector);
                    if ($selector === '' || preg_match('/^(from|to|\d+%)$/', $selector)) {
                        continue;
                    }
                    self::assertMatchesRegularExpression(
                        '/^(:where\(#phpbb[^)]*\)|#phpbb\b|html\b|body\b)/',
                        $selector,
                        "{$name}: {$selector}"
                    );
                }
            }
            self::assertStringNotContainsString('.navbar', str_replace('.phpbb-navbar', '', $css), $name);
        }
    }
}
