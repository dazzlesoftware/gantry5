<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Tests\Integration\Support\CssCascade;
use Genesis\Tests\Integration\Support\IconFonts;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\MenuContrast;
use Genesis\Tests\Integration\Support\RendersThemePages;

/**
 * Every icon glyph that a theme's stylesheets draw with ::before or ::after (a Private Use Area character in the
 * content of the pseudo-element: a Font Awesome caret of a menu, a list bullet) has a font on the page that draws
 * it: a family of its computed font-family list with an @font-face rule in the page's stylesheets whose face, at
 * the computed font-weight, has the character (IconFonts). Otherwise the browser draws an empty box: a caret with
 * no font-family (the body font), a family of a Font Awesome version the page does not load, a Font Awesome Free
 * family at weight 400 (the regular face, which lacks most icons).
 *
 * The default layout preset is rendered as a full page with the theme's stylesheets compiled from the blueprint
 * defaults (Font Awesome 7 with the version 4 compatibility, the default), its main menu enabled, and prepared as
 * the menu checks see it (MenuContrast::openMenus: a dropdown open with a nested parent item, the mobile menu in
 * the offcanvas panel); every element is checked at 1440 and 375 px.
 *
 * Group theme-particles: `php bin/test --suite=themes` runs it once per theme (data sets "<theme>/...").
 *
 * @group theme-particles
 */
final class ThemeIconFontTest extends IntegrationTestCase
{
    use RendersThemePages;

    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/layouts/default.yaml') ?: [] as $file) {
            $theme = basename(dirname($file, 3));
            if (self::platformDetails($theme) !== null) {
                yield $theme . '/icon-fonts' => [$theme];
            }
        }
    }

    /**
     * @dataProvider themes
     */
    public function testIconGlyphsHaveALoadedFont(string $theme): void
    {
        $html = $this->renderPage($theme, 'default', '<p>Page content</p>', static fn (string $yaml): string => (string) preg_replace(
            '/^(  menu-\\d+:\\R    attributes:\\R(?:      .*\\R)*?      enabled: )0(?=\R|$)/m',
            '${1}1',
            $yaml
        ));
        $sheets = $this->pageStylesheets($html);
        $fonts = new IconFonts($sheets);
        self::assertSame([], $fonts->missing("\u{f107}", ['fontawesome'], 400), 'The page loads Font Awesome (the "FontAwesome" family of its version 4 compatibility).');

        $failures = [];
        $glyphs = 0;
        foreach (MenuContrast::openMenus($html) as $mode => [$document, $width]) {
            $css = new CssCascade(array_merge([MenuContrast::userAgent()], $sheets), $width);
            foreach ($document->getElementsByTagName('body')->item(0)?->getElementsByTagName('*') ?? [] as $element) {
                \assert($element instanceof \DOMElement);
                foreach ($css->pseudoTexts($element) as $pseudo) {
                    if (!array_filter(array_map(static fn (string $c): bool => IconFonts::isIcon((int) mb_ord($c, 'UTF-8')), mb_str_split($pseudo['text'], 1, 'UTF-8')))) {
                        continue;
                    }
                    $glyphs++;
                    $missing = $fonts->missing($pseudo['text'], $pseudo['family'], $pseudo['weight']);
                    if ($missing !== []) {
                        $failures[sprintf('%s::%s', self::describe($element), $pseudo['pseudo'])] = sprintf(
                            '%s %s::%s: %s in font-family "%s" at weight %d [%s]',
                            $mode,
                            self::describe($element),
                            $pseudo['pseudo'],
                            implode(' ', array_map(static fn (int $c): string => sprintf('U+%04X', $c), $missing)),
                            implode(', ', $pseudo['family']),
                            $pseudo['weight'],
                            $pseudo['rules']
                        );
                    }
                }
            }
        }

        $this->addToAssertionCount($glyphs);
        self::assertSame([], array_values($failures), "{$theme}: icon glyphs that no loaded font draws (empty boxes)");
    }

    private static function describe(\DOMElement $element): string
    {
        $path = [];
        for ($node = $element; $node instanceof \DOMElement && count($path) < 3; $node = $node->parentNode) {
            $classes = array_slice(preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [], 0, 2);
            $path[] = $node->tagName . ($node->getAttribute('id') !== '' ? '#' . $node->getAttribute('id') : '') . implode('', array_map(static fn (string $c): string => $c !== '' ? '.' . $c : '', $classes));
        }

        return implode(' < ', $path);
    }
}
