<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Component\Layout\LayoutReader;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every layout preset of every theme (themes/<theme>/common/layouts) rendered as a
 * full page, with the theme's real stylesheets compiled by the SCSS compiler:
 * document structure, Bootstrap grid, unique ids, assets that exist, and the page
 * content where the preset has a content particle.
 *
 * Group theme-particles: `php bin/test --suite=themes` runs it once per theme
 * (the data set names start with "<theme>/"). The compiled CSS of a theme is
 * shared by its presets (tests/.sites/.cache/<theme>/media).
 *
 * @group theme-particles
 */
final class ThemePageTest extends IntegrationTestCase
{
    private const CONTENT = '<p id="test-page-content">Page content</p>';

    public static function presets(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/layouts/*.yaml') ?: [] as $file) {
            $theme = basename(dirname($file, 3));
            if (self::platformDetails($theme) === null) {
                continue;
            }
            yield $theme . '/' . basename($file, '.yaml') => [$theme, basename($file, '.yaml')];
        }
    }

    /**
     * @dataProvider presets
     */
    public function testPresetRendersAsAFullPage(string $theme, string $preset): void
    {
        $raw = Yaml::parseFile(GENESIS_ROOT . "/themes/{$theme}/common/layouts/{$preset}.yaml");
        self::assertSame(3, LayoutReader::version($raw), 'Presets use layout format 3.');
        $layout = LayoutReader::data($raw);
        self::assertGreaterThan(0, count($layout) - 1, 'The preset has sections.');

        // Particles of a CMS engine (engines/<platform>/genesis-core/particles: Joomla modules,
        // WordPress widgets, CMS articles, ...) need their CMS: the end-to-end tests render them.
        $platformOnly = self::platformOnlyParticles();
        $source = (string) file_get_contents(GENESIS_ROOT . "/themes/{$theme}/common/layouts/{$preset}.yaml");
        if (preg_match('/(?<![a-z])(module|widget)-\d+\b/', $source, $cms)) {
            $this->markTestSkipped("The preset has a {$cms[1]} particle, which needs its CMS (tests/e2e).");
        }

        $html = $this->renderPage($theme, $preset);

        self::assertMatchesRegularExpression('/^\s*<!DOCTYPE html>/i', $html);
        foreach (['Error</strong> while rendering', '{{', '{%'] as $error) {
            self::assertStringNotContainsString($error, $html);
        }

        // Particles the preset uses but the theme does not have (known issue, may only shrink).
        preg_match_all("#Missing content:</strong> '([^']+)'#", $html, $missing);
        $known = [];
        foreach (file(__DIR__ . '/fixtures/presets-with-missing-particles.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if ($line !== '' && $line[0] !== '#' && str_starts_with($line, "{$theme}/{$preset}: ")) {
                $known[] = substr($line, strlen("{$theme}/{$preset}: "));
            }
        }
        $missingHere = array_values(array_diff(array_unique($missing[1]), $platformOnly));
        self::assertSame($known, $missingHere, 'Particles missing from the theme (fixtures/presets-with-missing-particles.txt).');

        $xpath = $this->xpath($html);
        self::assertSame(1, $xpath->query('/html/head/title')->length, 'One title.');
        self::assertStringContainsString('g-', (string) $xpath->query('/html/body/@class')->item(0)?->nodeValue, 'Body classes name the outline style.');

        // Ids are unique (particle and section ids come from the preset).
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }
        self::assertSame([], array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1)), 'Duplicate ids.');

        // The page content is shown where the preset has a content particle.
        $hasContent = (bool) preg_match('/\bsystem-content(-\w+)?\b/',(string) file_get_contents(GENESIS_ROOT . "/themes/{$theme}/common/layouts/{$preset}.yaml"));
        self::assertSame($hasContent ? 1 : 0, $xpath->query('//*[@id="test-page-content"]')->length, $hasContent ? 'Page content is shown.' : 'No content particle: no page content.');

        // Bootstrap grid: columns are in rows, and a row has at most 12 columns per breakpoint.
        // Layout blocks have the classes "col col-<n> ..."; particles have their own grids (wrapping
        // rows of items are valid Bootstrap), so only the layout outside particles is checked.
        $outsideParticles = "[not(ancestor::*[contains(concat(' ', normalize-space(@class), ' '), ' g-particle ')])]";
        foreach ($xpath->query("//*[starts-with(normalize-space(@class), 'col col-')]" . $outsideParticles) as $column) {
            $parent = $column->parentNode;
            self::assertTrue($parent instanceof \DOMElement && preg_match('/(^|\s)row(\s|$)/', $parent->getAttribute('class')) === 1, 'Column outside a row: ' . $column->getAttribute('class'));
        }
        foreach ($xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' row ')]" . $outsideParticles) as $row) {
            $widths = [];
            foreach ($row->childNodes as $column) {
                if ($column instanceof \DOMElement && str_starts_with(trim($column->getAttribute('class')), 'col col-') && preg_match_all('/(?:^|\s)col-(?:(sm|md|lg|xl)-)?(\d+)(?=\s|$)/', $column->getAttribute('class'), $m, PREG_SET_ORDER)) {
                    foreach ($m as [, $breakpoint, $size]) {
                        $widths[$breakpoint ?: 'xs'] = ($widths[$breakpoint ?: 'xs'] ?? 0) + (int) $size;
                    }
                }
            }
            foreach ($widths as $breakpoint => $sum) {
                $classes = [];
                foreach ($row->childNodes as $column) {
                    if ($column instanceof \DOMElement) {
                        $classes[] = $column->getAttribute('class') . ($column->getAttribute('id') ? '#' . $column->getAttribute('id') : '');
                    }
                }
                self::assertLessThanOrEqual(12, $sum, "Row with more than 12 columns ({$breakpoint}): " . implode(' | ', $classes));
            }
        }

        // Stream URLs (genesis-media://...) are resolved: a browser cannot load them.
        $unresolved = [];
        foreach ($xpath->query('//@src | //@href | //@srcset | //@poster | //@data-src') as $attribute) {
            if (preg_match('#(genesis|gantry)-[a-z]+://#', $attribute->nodeValue)) {
                $unresolved[] = $attribute->ownerElement->tagName . '[' . $attribute->name . ']=' . $attribute->nodeValue;
            }
        }
        self::assertSame([], $unresolved, 'Unresolved stream URLs.');

        // Stylesheets and scripts of the page exist.
        foreach ($xpath->query('//link[@rel="stylesheet"]/@href | //script/@src') as $url) {
            $path = parse_url($url->nodeValue, PHP_URL_PATH);
            if (!is_string($path) || preg_match('#^(https?:)?//#', (string) $url->nodeValue)) {
                continue;
            }
            $file = GENESIS_ROOT . $path;
            self::assertFileExists($file, "Asset {$url->nodeValue}");
            self::assertGreaterThan(0, filesize($file), "Asset {$url->nodeValue} is empty.");
        }
    }

    /**
     * The theme's main stylesheet compiles from its SCSS with the Bootstrap and Genesis Core
     * sources, and contains Bootstrap and the theme's own rules.
     *
     * @dataProvider themes
     */
    public function testThemeStylesheetsCompile(string $theme): void
    {
        $this->renderPage($theme, 'default');
        $details = self::platformDetails($theme);
        $css = GENESIS_ROOT . "/tests/.sites/.cache/{$theme}/media/css-compiled/{$theme}.css";
        if (!in_array($theme, $details['configuration']['css']['files'], true)) {
            $css = GENESIS_ROOT . "/tests/.sites/.cache/{$theme}/media/css-compiled/" . $details['configuration']['css']['files'][0] . '.css';
        }
        self::assertFileExists($css);
        $contents = (string) file_get_contents($css);
        self::assertGreaterThan(1000, strlen($contents), 'The theme stylesheet has rules.');
        self::assertStringNotContainsString('@import', preg_replace('#/\*.*?\*/#s', '', $contents), 'All imports were resolved.');

        $responsive = GENESIS_ROOT . "/tests/.sites/.cache/{$theme}/media/css-compiled/genesis-core-responsive.css";
        self::assertFileExists($responsive, 'The Genesis Core responsive stylesheet is compiled per outline.');
    }

    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/layouts/default.yaml') ?: [] as $file) {
            $theme = basename(dirname($file, 3));
            if (self::platformDetails($theme) !== null) {
                yield $theme . '/stylesheets' => [$theme];
            }
        }
    }

    // ---------------------------------------------------------------------------------

    /**
     * @return list<string> particles only CMS engines have
     */
    private static function platformOnlyParticles(): array
    {
        $common = array_map(static fn (string $f): string => basename($f, '.yaml'), glob(GENESIS_ROOT . '/engines/common/genesis-core/particles/*.yaml') ?: []);
        $platform = array_map(static fn (string $f): string => basename($f, '.yaml'), glob(GENESIS_ROOT . '/engines/{joomla,wordpress,grav,phpbb}/genesis-core/particles/*.yaml', GLOB_BRACE) ?: []);

        return array_values(array_diff(array_unique($platform), $common));
    }

    private function renderPage(string $theme, string $preset): string
    {
        $details = self::platformDetails($theme);
        // Compiled CSS goes to the shared media folder, never into the theme.
        $details['configuration']['css']['target'] = 'genesis-media://css-compiled';
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump($details, 10));

        // The preset as the outline's layout.
        copy(GENESIS_ROOT . "/themes/{$theme}/common/layouts/{$preset}.yaml", $this->siteFile('theme/config/default/layout.yaml', ''));

        Platform::$media = "tests/.sites/.cache/{$theme}/media";
        if (!is_dir(GENESIS_ROOT . '/' . Platform::$media)) {
            mkdir(GENESIS_ROOT . '/' . Platform::$media, 0777, true);
        }
        $this->bootTheme('default', $theme)->setLayout('default', true);

        return $this->genesis['theme']->render('index.html.twig', ['page_content' => self::CONTENT]);
    }

    /**
     * The theme details of a platform variant of the theme (Joomla, else WordPress, else Grav),
     * with only the stylesheets the shared folders have: platform stylesheets
     * (themes/<theme>/<platform>/scss) need that platform's theme folder.
     */
    private static function platformDetails(string $theme): ?array
    {
        foreach (['joomla', 'wordpress', 'grav'] as $platform) {
            $file = GENESIS_ROOT . "/themes/{$theme}/{$platform}/genesis/theme.yaml";
            if (!is_file($file)) {
                continue;
            }
            $details = Yaml::parseFile($file);
            foreach (['files', 'persistent', 'overrides'] as $list) {
                if (isset($details['configuration']['css'][$list])) {
                    $details['configuration']['css'][$list] = array_values(array_filter(
                        (array) $details['configuration']['css'][$list],
                        static fn (string $name): bool => is_file(GENESIS_ROOT . "/themes/{$theme}/common/scss/{$name}.scss")
                            || is_file(GENESIS_ROOT . "/engines/common/genesis-core/scss/{$name}.scss")
                    ));
                }
            }

            return $details;
        }

        return null;
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
