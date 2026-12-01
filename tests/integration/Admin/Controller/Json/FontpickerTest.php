<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The font picker (Json\Fontpicker, GET fontpicker): Google fonts from
 * platforms/common/js/google-fonts.json and the local fonts of the theme
 * (theme.yaml, configuration.fonts).
 */
final class FontpickerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    public function testListsGoogleFontsWithTheirVariantsCategoriesAndSubsets(): void
    {
        $this->bootTheme();
        $json = $this->adminJson('GET', 'fontpicker');
        self::assertSame(200, $json['code']);
        self::assertTrue($json['success']);
        self::assertSame(['code', 'success', 'html'], array_keys($json));

        $google = json_decode((string) file_get_contents(GENESIS_ROOT . '/platforms/common/js/google-fonts.json'), true)['items'];
        self::assertNotEmpty($google);

        $xpath = $this->xpath($json['html']);
        $fonts = $xpath->query('//ul[@class="g-fonts-list"]/li[@data-font]');
        self::assertSame(\count($google), $fonts->length, 'One entry per Google font.');
        self::assertSame((string) \count($google), trim($xpath->evaluate('string(//span[@class="particle-search-total"])')));
        self::assertSame(0, $xpath->query('//li[@class="g-font-heading"]')->length, 'No local fonts heading without local fonts.');

        // Every font: first variant selected, its variants ("regular" is "normal" for the picker), subsets, category.
        foreach ($google as $i => $font) {
            $li = $fonts->item($i);
            \assert($li instanceof \DOMElement);
            self::assertSame($font['family'], $li->getAttribute('data-font'));
            self::assertSame($font['variants'][0], $li->getAttribute('data-variant'));
            self::assertSame(str_replace('regular', 'normal', implode(',', $font['variants'])), $li->getAttribute('data-variants'));
            self::assertSame(implode(',', $font['subsets']), $li->getAttribute('data-subsets'));
            self::assertSame($font['category'], $li->getAttribute('data-category'));
            self::assertSame(\count($font['variants']), $xpath->query('./ul/li[@data-variant]', $li)->length, $font['family']);
        }

        // Unique categories and subsets for the footer filters.
        $categories = array_values(array_unique(array_column($google, 'category')));
        sort($categories);
        $footer = explode(',', $xpath->evaluate('string(//span[@data-font-categories]/@data-font-categories)'));
        sort($footer);
        self::assertSame($categories, $footer);
        $subsets = array_values(array_unique(array_merge(...array_column($google, 'subsets'))));
        $footer = explode(',', $xpath->evaluate('string(//span[@data-font-subsets]/@data-font-subsets)'));
        self::assertEqualsCanonicalizing($subsets, $footer);
        self::assertSame(\count($footer), \count(array_unique($footer)), 'Subsets are listed once.');

        // Variant names: known weights have a label.
        $abeezee = $xpath->query('//li[@data-font="ABeeZee"]/ul/li');
        self::assertSame('Normal 400', trim($xpath->evaluate('string(.//small)', $abeezee->item(0))));
        self::assertSame('Normal 400 Italic', trim($xpath->evaluate('string(.//small)', $abeezee->item(1))));
        self::assertStringNotContainsString('GENESIS_PLATFORM_FONTS_UNKNOWN_VARIANT', $json['html']);
    }

    public function testListsTheLocalFontsOfTheThemeFirst(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', <<<'YAML'
details:
  name: Test
  title: Test Theme
  version: 1.0.0
configuration:
  fonts:
    roboto:
      400: 'genesis-theme://fonts/roboto/roboto-regular'
      700: 'genesis-theme://fonts/roboto/roboto-bold'
      400italic: 'genesis-theme://fonts/roboto/roboto-italic'
    'My <Font>': 'genesis-theme://fonts/my-font'
YAML);
        $this->bootTheme();

        $html = $this->adminJson('GET', 'fontpicker')['html'];
        $xpath = $this->xpath($html);

        $local = $xpath->query('//li[@class="g-local-font"]');
        self::assertSame(2, $local->length);
        $roboto = $local->item(0);
        \assert($roboto instanceof \DOMElement);
        self::assertSame('roboto', $roboto->getAttribute('data-font'));
        self::assertSame('400,700,400italic', $roboto->getAttribute('data-variants'));
        self::assertSame('local-fonts', $roboto->getAttribute('data-category'));
        $mine = $local->item(1);
        \assert($mine instanceof \DOMElement);
        self::assertSame('My <Font>', $mine->getAttribute('data-font'), 'Font names are escaped attribute values.');
        self::assertSame('regular', $mine->getAttribute('data-variants'), 'A single file is the regular variant.');
        self::assertStringNotContainsString('<Font>', $html);

        self::assertSame(2, $xpath->query('//li[@class="g-font-heading"]')->length, 'Local and remote headings.');
        $categories = explode(',', $xpath->evaluate('string(//span[@data-font-categories]/@data-font-categories)'));
        self::assertSame('local-fonts', $categories[0], 'Local fonts are the first category.');

        // The total counts the Google fonts.
        $google = json_decode((string) file_get_contents(GENESIS_ROOT . '/platforms/common/js/google-fonts.json'), true)['items'];
        self::assertSame((string) \count($google), trim($xpath->evaluate('string(//span[@class="particle-search-total"])')));
    }

    public function testOnlyGetIsAnAction(): void
    {
        $this->bootTheme();
        $this->assertAdminError(405, 'POST', 'fontpicker', [], 'json');
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'fontpicker/roboto', [], 'json');
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
