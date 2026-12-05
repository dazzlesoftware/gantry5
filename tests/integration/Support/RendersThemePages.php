<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Framework\Platform;
use Symfony\Component\Yaml\Yaml;

/**
 * Renders a layout preset of a real theme (themes/<theme>/common) as a full page on the test platform, with the
 * theme's stylesheets compiled by the SCSS compiler from its default outline configuration (blueprint defaults).
 * The compiled CSS of a theme is shared by its tests (tests/.sites/.cache/<theme>/media).
 *
 * For IntegrationTestCase subclasses.
 */
trait RendersThemePages
{
    /**
     * @param callable(string): string|null $layout changes the preset's YAML before it is used
     */
    private function renderPage(string $theme, string $preset, string $content = '', ?callable $layout = null): string
    {
        $details = self::platformDetails($theme);
        // Compiled CSS goes to the shared media folder, never into the theme.
        $details['configuration']['css']['target'] = 'genesis-media://css-compiled';
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump($details, 10));

        // The preset as the outline's layout.
        $yaml = (string) file_get_contents(GENESIS_ROOT . "/themes/{$theme}/common/layouts/{$preset}.yaml");
        $this->siteFile('theme/config/default/layout.yaml', $layout !== null ? $layout($yaml) : $yaml);

        Platform::$media = "tests/.sites/.cache/{$theme}/media";
        if (!is_dir(GENESIS_ROOT . '/' . Platform::$media)) {
            mkdir(GENESIS_ROOT . '/' . Platform::$media, 0777, true);
        }
        $this->bootTheme('default', $theme)->setLayout('default', true);

        return $this->genesis['theme']->render('index.html.twig', ['page_content' => $content]);
    }

    /**
     * The CSS of a rendered page's stylesheets (local files) and style elements, in document order.
     *
     * @return list<string>
     */
    private function pageStylesheets(string $html): array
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
}
