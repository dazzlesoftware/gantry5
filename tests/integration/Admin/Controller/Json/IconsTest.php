<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The icon picker (Json\Icons, GET icons): the generated icon tables
 * (src/classes/Genesis/Admin/Controller/Json/Icons/*.php) and the picker the
 * administration shows, for every Font Awesome version and with libraries turned off
 * in the page settings of the base outline.
 */
final class IconsTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const TABLES = GENESIS_ROOT . '/src/classes/Genesis/Admin/Controller/Json/Icons';
    private const CSS = GENESIS_ROOT . '/assets/common/css';

    /**
     * @return array<string, array{string, string}> table => stylesheet with its icon classes
     */
    public static function fontAwesomeTables(): array
    {
        return [
            'Font Awesome 5' => ['FontAwesome5', 'font-awesome5-all.min.css'],
            'Font Awesome 6' => ['FontAwesome6', 'font-awesome6-all.min.css'],
            'Font Awesome 7' => ['FontAwesome7', 'font-awesome7-all.min.css'],
        ];
    }

    /**
     * @dataProvider fontAwesomeTables
     */
    public function testFontAwesomeTablesListUniqueIconsOfTheirStylesheet(string $table, string $stylesheet): void
    {
        $icons = $this->table($table);
        self::assertNotEmpty($icons);
        self::assertTrue(array_is_list($icons));
        self::assertSame($icons, array_values(array_unique($icons)), "{$table}: icons are listed once.");

        $css = (string) file_get_contents(self::CSS . '/' . $stylesheet);
        $missing = [];
        foreach ($icons as $icon) {
            self::assertMatchesRegularExpression('/^fa[bsr] fa-[a-z0-9]+(?:-[a-z0-9]+)*$/', $icon, "{$table}: '{$icon}' is a style and an icon class.");
            [, $class] = explode(' ', $icon);
            if (!str_contains($css, ".{$class}:") && !str_contains($css, ".{$class},") && !str_contains($css, ".{$class}{")) {
                $missing[] = $icon;
            }
        }
        self::assertSame([], $missing, "{$table}: every icon has a rule in {$stylesheet}.");

        // The number in the generated header is the number of icons.
        self::assertMatchesRegularExpression('/\((\d+) style\/name combinations\)/', $this->header($table));
        preg_match('/\((\d+) style\/name/', $this->header($table), $count);
        self::assertSame((int) $count[1], \count($icons));
    }

    public function testLucideTableListsUniqueIconsOfItsStylesheet(): void
    {
        $icons = $this->table('Lucide');
        self::assertNotEmpty($icons);
        self::assertSame($icons, array_values(array_unique($icons)));

        $css = (string) file_get_contents(self::CSS . '/lucide-icons.css');
        $missing = [];
        foreach ($icons as $icon) {
            self::assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $icon);
            if (!preg_match('/\.icon-lucide-' . preg_quote($icon, '/') . '[:,\s{]/', $css)) {
                $missing[] = $icon;
            }
        }
        self::assertSame([], $missing, 'Every Lucide icon has a rule in lucide-icons.css.');
    }

    public function testTablerTableListsUniqueOutlineAndFilledIconsOfItsStylesheets(): void
    {
        $tabler = $this->table('Tabler');
        self::assertSame(['outline', 'filled'], array_keys($tabler));

        preg_match('/\((\d+) outline and (\d+) filled icons\)/', $this->header('Tabler'), $count);
        self::assertCount(3, $count, 'The header gives the number of icons.');

        foreach (['outline' => ['tabler-icons.css', '.ti-'], 'filled' => ['tabler-icons-filled.css', '.ti-filled.ti-']] as $style => [$stylesheet, $selector]) {
            $icons = $tabler[$style];
            self::assertNotEmpty($icons, $style);
            self::assertSame($icons, array_values(array_unique($icons)), "Tabler {$style}: icons are listed once.");
            self::assertCount((int) $count[$style === 'outline' ? 1 : 2], $icons, "Tabler {$style}: header count.");

            $css = (string) file_get_contents(self::CSS . '/' . $stylesheet);
            $missing = [];
            foreach ($icons as $icon) {
                self::assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $icon);
                if (!preg_match('/' . preg_quote($selector . $icon, '/') . '[:,\s{]/', $css)) {
                    $missing[] = $icon;
                }
            }
            self::assertSame([], $missing, "Every Tabler {$style} icon has a rule in {$stylesheet}.");
        }
    }

    public function testTablesAreNotServedDirectly(): void
    {
        // Each table starts with the platform guard (it lives in a web-accessible folder).
        foreach (['FontAwesome5', 'FontAwesome6', 'FontAwesome7', 'Lucide', 'Tabler'] as $table) {
            self::assertStringContainsString("if (!defined('GENESIS_PLATFORM')) {\n    exit;\n}", $this->header($table), $table);
        }
    }

    /**
     * @return array<string, array{?string, string, int}> page.fontawesome.version => table, expected FA icons
     */
    public static function fontAwesomeVersions(): array
    {
        return [
            'default (7)' => [null, 'FontAwesome7'],
            'fa5css' => ['fa5css', 'FontAwesome5'],
            'fa5js' => ['fa5js', 'FontAwesome5'],
            'fa6css' => ['fa6css', 'FontAwesome6'],
            'fa6js' => ['fa6js', 'FontAwesome6'],
            'fa7js' => ['fa7js', 'FontAwesome7'],
            'unknown version' => ['fa4', 'FontAwesome7'],
        ];
    }

    /**
     * @dataProvider fontAwesomeVersions
     */
    public function testThePickerListsTheIconsOfTheConfiguredLibraries(?string $version, string $table): void
    {
        if ($version !== null) {
            $this->siteFile('theme/config/default/page/fontawesome.yaml', "version: {$version}\n");
        }
        $this->bootTheme();

        $json = $this->adminJson('GET', 'icons');
        self::assertSame(200, $json['code']);
        self::assertTrue($json['success']);
        self::assertSame(['code', 'success', 'html'], array_keys($json));

        $picker = $this->picker($json['html']);
        $expected = $this->table($table);
        sort($expected);
        $tabler = $this->table('Tabler');
        $lucide = $this->table('Lucide');

        self::assertSame($expected, $picker['font-awesome'], 'Font Awesome icons, sorted.');
        self::assertSame(array_map(static fn ($i) => "lucide icon-lucide-{$i}", $lucide), $picker['lucide']);
        self::assertSame(
            array_merge(array_map(static fn ($i) => "ti ti-{$i}", $tabler['outline']), array_map(static fn ($i) => "ti-filled ti-{$i}", $tabler['filled'])),
            $picker['tabler']
        );

        $total = \count($expected) + \count($lucide) + \count($tabler['outline']) + \count($tabler['filled']);
        $xpath = $this->xpath($json['html']);
        self::assertSame((string) $total, trim($xpath->evaluate('string(//span[@class="particle-search-total"])')), 'Total shown in the search box.');
        self::assertSame(['font-awesome', 'lucide', 'tabler'], $this->options($xpath, 'data-g-icon-library'));
        self::assertSame(['solid', 'regular', 'brands', 'outline', 'filled'], $this->options($xpath, 'data-g-icon-style'));
        self::assertSame(1, $xpath->query('//*[@data-g-icon-modifiers="font-awesome"]')->length, 'Font Awesome modifiers (size, rotation, ...).');
        self::assertSame(1, $xpath->query('//input[@name="fa-spin"][@value="fa-spin"]')->length);
        self::assertSame(1, $xpath->query('//option[@value="fa-rotate-90"]')->length);

        // Style of each Font Awesome icon from its prefix.
        $styles = ['fab' => 'brands', 'far' => 'regular', 'fas' => 'solid'];
        foreach ($xpath->query('//li[@data-g-icon-library="font-awesome"]') as $li) {
            \assert($li instanceof \DOMElement);
            $icon = $li->getAttribute('data-g-icon');
            self::assertSame($styles[strtok($icon, ' ')], $li->getAttribute('data-g-icon-style'), $icon);
            self::assertSame($icon, $li->getElementsByTagName('i')->item(0)->getAttribute('class'));
        }
    }

    public function testDisabledLibrariesAreNotListed(): void
    {
        $this->siteFile('theme/config/default/page/fontawesome.yaml', "enable: 0\n");
        $this->siteFile('theme/config/default/page/tabler.yaml', "enable: 0\n");
        $this->bootTheme();

        $html = $this->adminJson('GET', 'icons')['html'];
        $picker = $this->picker($html);
        self::assertSame(['lucide'], array_keys($picker));
        $xpath = $this->xpath($html);
        self::assertSame(['lucide'], $this->options($xpath, 'data-g-icon-library'));
        self::assertSame(['outline'], $this->options($xpath, 'data-g-icon-style'));
        self::assertSame(0, $xpath->query('//*[@data-g-icon-modifiers]')->length, 'No Font Awesome modifiers without Font Awesome.');
        self::assertStringContainsString('Displaying Lucide icons.', $html);

        $this->siteFile('theme/config/default/page/lucide.yaml', "enable: 0\n");
        $this->nextRequest();
        $html = $this->adminJson('GET', 'icons')['html'];
        self::assertSame([], $this->picker($html), 'Every library disabled: no icons.');
        self::assertSame('0', trim($this->xpath($html)->evaluate('string(//span[@class="particle-search-total"])')));
    }

    public function testOutlineSettingsAreIgnored(): void
    {
        // The picker always uses the base outline: the icon libraries are global page settings.
        $this->siteFile('theme/config/46/index.yaml', "name: '46'\n");
        $this->siteFile('theme/config/46/page/lucide.yaml', "enable: 0\n");
        $this->bootTheme('46');

        self::assertArrayHasKey('lucide', $this->picker($this->adminJson('GET', 'icons')['html']));
    }

    public function testOnlyGetIsAnAction(): void
    {
        $this->bootTheme();
        $this->assertAdminError(405, 'POST', 'icons', [], 'json');
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'icons/fa', [], 'json');
    }

    // ---------------------------------------------------------------------------------

    private function table(string $name): array
    {
        return include self::TABLES . "/{$name}.php";
    }

    private function header(string $name): string
    {
        return (string) file_get_contents(self::TABLES . "/{$name}.php", false, null, 0, 600);
    }

    /**
     * @return array<string, list<string>> library => icon values in the order of the picker
     */
    private function picker(string $html): array
    {
        $icons = [];
        foreach ($this->xpath($html)->query('//li[@data-g-icon]') as $li) {
            \assert($li instanceof \DOMElement);
            $icons[$li->getAttribute('data-g-icon-library')][] = $li->getAttribute('data-g-icon');
        }

        return $icons;
    }

    private function options(\DOMXPath $xpath, string $select): array
    {
        $values = [];
        foreach ($xpath->query("//select[@{$select}]/option[@value!='']") as $option) {
            \assert($option instanceof \DOMElement);
            $values[] = $option->getAttribute('value');
        }

        return $values;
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
