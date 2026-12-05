<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Tests\Integration\Support\BackgroundImages;
use Genesis\Tests\Integration\Support\CssCascade;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersThemePages;

/**
 * The icons of the Social particles on the default page of every theme reach the 3:1 of WCAG 1.4.11 (non-text
 * contrast) against what is behind them, on a desktop (1440 px) and a phone (375 px), normal and under the pointer.
 *
 * Found by the visual tests: Argon darkened its link colour to #337677 for 4.5:1 on light backgrounds, and the
 * social icons in its dark navigation took it (2.5:1). Colours are computed as in ThemeMenuContrastTest
 * (CssCascade over the stylesheets compiled from the theme's defaults; background images read by
 * BackgroundImages). The icon colour is the colour of the icon element in the link (the glyph is drawn with it).
 * A frame image on the link (an outline with a transparent middle placed around the glyph, as Leviathan's
 * hexagons) is not behind the glyph: what is behind the link is (CssCascade::backdrops()).
 *
 * @group theme-particles
 */
final class ThemeSocialIconContrastTest extends IntegrationTestCase
{
    use RendersThemePages;

    private const USER_AGENT = 'html{color:canvastext} a{color:linktext}'
        . ' head,script,style,template,[hidden]{display:none} div,section,nav,ul,li,header,footer,main,aside{display:block}';

    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/layouts/default.yaml') ?: [] as $file) {
            $theme = basename(dirname($file, 3));
            if (self::platformDetails($theme) !== null) {
                yield $theme . '/social-contrast' => [$theme];
            }
        }
    }

    /**
     * @dataProvider themes
     */
    public function testSocialIconContrast(string $theme): void
    {
        $html = $this->renderPage($theme, 'default', '<p>Page content</p>');
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOERROR);
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        $links = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' g-social ')]//a[*]") ?: [];
        if ($links->length === 0) {
            $this->addToAssertionCount(1);

            return;
        }

        $folders = [
            GENESIS_ROOT . "/tests/.sites/.cache/{$theme}/media/css-compiled",
            GENESIS_ROOT . "/themes/{$theme}/common/images",
            GENESIS_ROOT . "/themes/{$theme}/common",
        ];
        $sheets = array_merge([self::USER_AGENT], $this->stylesheets($xpath));
        $failures = [];
        foreach (['desktop' => 1440.0, 'phone' => 375.0] as $mode => $width) {
            $css = new CssCascade($sheets, $width);
            foreach ($links as $index => $link) {
                \assert($link instanceof \DOMElement);
                $icon = null;
                foreach ($link->childNodes as $child) {
                    if ($child instanceof \DOMElement) {
                        $icon = $child;
                        break;
                    }
                }
                if ($icon === null) {
                    continue;
                }
                foreach (['' => [], ' hover' => [$link]] as $state => $hover) {
                    $css->setHover($hover);
                    $color = $css->color($icon);
                    // The glyph is centred in the link: a frame image around it is not its backdrop.
                    [$backdrops] = $css->backdrops($icon, static fn (string $layer): ?array => BackgroundImages::paint($layer, $folders), $link);
                    foreach ($backdrops as $backdrop) {
                        $ratio = CssCascade::contrast($color, $backdrop);
                        if ($ratio < 3.0) {
                            $failures[] = sprintf('%s icon %d%s: %s on %s is %.2f:1', $mode, $index + 1, $state, CssCascade::hex($color), CssCascade::hex($backdrop), $ratio);
                        }
                    }
                }
            }
        }

        // Known issue (fixtures/social-icons-below-contrast.txt, may only shrink).
        $known = \in_array($theme, \file(__DIR__ . '/fixtures/social-icons-below-contrast.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], true);
        if ($known) {
            self::assertNotSame([], $failures, "{$theme} reaches 3:1 now: remove it from fixtures/social-icons-below-contrast.txt");
            $this->markTestIncomplete("{$theme}: known issue (fixtures/social-icons-below-contrast.txt): " . \implode('; ', \array_slice($failures, 0, 3)));
        }
        self::assertSame([], $failures, "{$theme}: social icons below the 3:1 non-text contrast");
    }

    /**
     * @return list<string> the CSS of the page's local stylesheets and style elements, in document order
     */
    private function stylesheets(\DOMXPath $xpath): array
    {
        $sheets = [];
        foreach ($xpath->query('//link[@rel="stylesheet"] | //style') ?: [] as $node) {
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
