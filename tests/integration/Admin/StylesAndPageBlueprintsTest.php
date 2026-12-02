<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Page;
use Genesis\Admin\Styles;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The style blocks (Admin\Styles) and page settings (Admin\Page) of the administration:
 * blueprints grouped by type and ordered as the theme details say (admin.styles,
 * admin.page), and one blueprint by name.
 */
final class StylesAndPageBlueprintsTest extends IntegrationTestCase
{
    /**
     * @param array<string, mixed> $admin theme details "admin"
     */
    private function theme(array $admin): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Test', 'title' => 'Test Theme', 'version' => '1.0.0'], 'admin' => $admin], 10));
        $this->siteFile('theme/blueprints/styles/accent.yaml', Yaml::dump(['name' => 'Accent', 'type' => 'core', 'form' => ['fields' => []]]));
        $this->siteFile('theme/blueprints/styles/base.yaml', Yaml::dump(['name' => 'Base', 'type' => 'core', 'form' => ['fields' => []]]));
        $this->siteFile('theme/blueprints/styles/menu.yaml', Yaml::dump(['name' => 'Menu', 'type' => 'section', 'form' => ['fields' => []]]));
        $this->siteFile('theme/blueprints/styles/plain.yaml', Yaml::dump(['name' => 'Plain', 'form' => ['fields' => []]]));
        $this->siteFile('theme/blueprints/page/extra.yaml', Yaml::dump(['name' => 'Extra', 'type' => 'custom', 'form' => ['fields' => []]]));
        $this->bootTheme();
    }

    public function testStyleBlocksAreGroupedAndOrderedByTheTheme(): void
    {
        $this->theme(['styles' => ['section' => ['menu'], 'core' => ['base', 'missing', 'accent'], 'unknown' => ['x']]]);

        $groups = (new Styles($this->genesis))->group();

        // The theme order first (types without blocks are skipped), then the other types by name.
        self::assertSame(['section', 'core'], array_slice(array_keys($groups), 0, 2));
        self::assertSame(['base', 'accent'], array_keys($groups['core']), 'The blocks in the theme order.');
        self::assertSame(['plain'], array_keys($groups['block']), 'Blocks without a type are "block".');
        self::assertNotContains('unknown', array_keys($groups));
    }

    public function testStyleBlocksWithoutThemeOrderAreSortedByName(): void
    {
        $this->theme([]);

        $groups = (new Styles($this->genesis))->group();

        self::assertSame(array_keys($groups), array_values(array_unique(array_keys($groups))));
        $sorted = array_keys($groups);
        sort($sorted);
        self::assertSame($sorted, array_keys($groups));
        self::assertSame(['accent', 'base'], array_keys($groups['core']));
    }

    public function testOneStyleBlock(): void
    {
        $this->theme([]);

        $styles = new Styles($this->genesis);
        self::assertSame('Accent', $styles->get('accent')['name'], 'Read from its file.');

        $styles->all();
        self::assertSame('Menu', $styles->get('menu')['name'], 'From the loaded blocks.');

        $this->expectExceptionCode(404);
        $styles->get('missing');
    }

    public function testPageSettingsAreGroupedAndOrdered(): void
    {
        $this->theme(['page' => ['custom' => ['extra'], 'global' => ['body', 'head']]]);

        $page = new Page($this->genesis);
        $groups = $page->group();

        self::assertSame(['custom', 'global'], array_slice(array_keys($groups), 0, 2));
        self::assertSame(['body', 'head'], array_slice(array_keys($groups['global']), 0, 2));

        self::assertSame('Extra', $page->get('extra')['name']);
        $page->all();
        self::assertSame('Extra', $page->get('extra')['name'], 'From the loaded settings.');

        $this->expectExceptionCode(404);
        $page->get('missing');
    }

    public function testPageSettingsHaveADefaultOrder(): void
    {
        $this->theme([]);

        $groups = (new Page($this->genesis))->group();

        self::assertSame(['head', 'assets', 'body'], array_slice(array_keys($groups['global']), 0, 3));
    }
}
