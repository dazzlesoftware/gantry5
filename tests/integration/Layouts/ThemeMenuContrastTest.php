<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\MenuContrast;
use Genesis\Tests\Integration\Support\RendersThemePages;

/**
 * The main menu of every theme meets WCAG 2.1 AA contrast with the theme's default style: its top-level links
 * (normal, hover, active item and the parent item whose dropdown is open), the links of its first dropdown (normal,
 * hover and active item) and the submenu indicator of a parent item in it, on a desktop; the offcanvas panel's
 * text, top-level and dropdown links and indicators of the mobile menu.
 * Text needs 4.5:1, an indicator glyph 3:1 (non-text contrast).
 *
 * The default layout preset is rendered as a full page with the theme's stylesheets compiled by the SCSS compiler
 * from the blueprint defaults, and the colours are computed from those stylesheets (CssCascade: selectors,
 * specificity, inheritance, custom properties, @media) for a 1440 px and a 375 px wide viewport. The menu is
 * opened as Bootstrap and the Genesis menu script open it (MenuContrast). A menu particle that the preset disables
 * (Leviathan) is enabled: the theme styles it and enabling it is one click. Lilium's default layout has neither a
 * main menu nor an offcanvas panel (a vertical menu particle): nothing to check.
 *
 * The background behind a text is the composited background colours of its ancestors in the document. Two cases
 * cannot be decided from colours alone and fail the test with an explanation: a background image showing through
 * (no opaque background colour above it), and a dropdown that is not opaque (it is positioned over the page
 * content under the menu, whose colour depends on the page). Every theme's dropdown and offcanvas panel paints an
 * opaque background, so neither applies today. The top-level items are often over a background image (a header
 * picture): its colours are read (BackgroundImages: gradient stops, SVG paints, the lightest and darkest pixels
 * of a raster image) and the text needs the minimum contrast on each of them; only an image that cannot be read
 * fails as above.
 *
 * Group theme-particles: `php bin/test --suite=themes` runs it once per theme (data sets "<theme>/...").
 *
 * @group theme-particles
 */
final class ThemeMenuContrastTest extends IntegrationTestCase
{
    use RendersThemePages;

    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/layouts/default.yaml') ?: [] as $file) {
            $theme = basename(dirname($file, 3));
            if (self::platformDetails($theme) !== null) {
                yield $theme . '/menu-contrast' => [$theme];
            }
        }
    }

    /**
     * @dataProvider themes
     */
    public function testMenuAndOffcanvasTextContrast(string $theme): void
    {
        $html = $this->renderPage($theme, 'default', '<p>Page content</p>', static fn (string $yaml): string => (string) preg_replace(
            '/^(  menu-\\d+:\\R    attributes:\\R(?:      .*\\R)*?      enabled: )0(?=\R|$)/m',
            '${1}1',
            $yaml
        ));

        // Background images: url()s are relative to the compiled CSS (shared media folder); theme images are in
        // the theme's images folder.
        $results = MenuContrast::measure($html, $this->stylesheets($html), [
            GENESIS_ROOT . "/tests/.sites/.cache/{$theme}/media/css-compiled",
            GENESIS_ROOT . "/themes/{$theme}/common/images",
            GENESIS_ROOT . "/themes/{$theme}/common",
        ]);
        if ($results === ['desktop' => 'no menu', 'desktop top-level' => 'no menu', 'mobile' => 'no menu']) {
            self::assertStringNotContainsString('id="g-offcanvas"', $html, 'A page without a main menu: its offcanvas panel is checked.');

            return;
        }

        $failures = [];
        $checked = 0;
        foreach ($results as $check => $result) {
            if (is_string($result)) {
                // Themes whose default layout has no main menu (a vertical menu particle instead): the offcanvas
                // panel is still checked. A theme's own menu may draw no submenu indicator.
                self::assertContains($result, ['no menu', 'no dropdown', 'no glyph'], "{$check}: {$result}");
                continue;
            }
            $checked++;
            if ($result['image'] !== null) {
                $failures[] = "{$check}: a background image ({$result['image']}) shows through behind {$result['text']}; the contrast cannot be computed from colours.";
                continue;
            }
            if ($result['translucent']) {
                $failures[] = "{$check}: the background behind {$result['text']} is not opaque (what shows through depends on the page under the panel); the contrast cannot be computed from colours.";
                continue;
            }
            if ($result['ratio'] < $result['minimum']) {
                $failures[] = sprintf('%s: %s on %s is %.2f:1 (minimum %.1f:1) [%s]', $check, $result['text'], $result['background'], $result['ratio'], $result['minimum'], $result['rules']);
            }
        }

        self::assertGreaterThan(0, $checked, 'Something was checked.');
        self::assertSame([], $failures, "{$theme}: menu colours below WCAG AA contrast");
    }

    /**
     * The CSS of the page's stylesheets (local files) and style elements, in document order.
     *
     * @return list<string>
     */
    private function stylesheets(string $html): array
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOERROR);
        libxml_clear_errors();

        $sheets = [];
        foreach ((new \DOMXPath($document))->query('//link[@rel="stylesheet"] | //style') ?: [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            if ($node->tagName === 'style') {
                $sheets[] = $node->textContent;
                continue;
            }
            $href = $node->getAttribute('href');
            $path = parse_url($href, PHP_URL_PATH);
            if (preg_match('#^(https?:)?//#', $href) || !is_string($path)) {
                continue;
            }
            self::assertFileExists(GENESIS_ROOT . $path, "Stylesheet {$href}");
            $sheets[] = (string) file_get_contents(GENESIS_ROOT . $path);
        }

        return $sheets;
    }
}
