<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Styles;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The style blocks of the theme (Admin\Styles, $genesis['styles']): the blueprints in
 * genesis-blueprints://styles, grouped by type and ordered as the theme's details say
 * (admin.styles in theme.yaml), then by name.
 */
final class StylesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['base' => 'core', 'accent' => 'core', 'menu' => 'section', 'footer' => 'section', 'extra' => null] as $name => $type) {
            $this->siteFile("theme/blueprints/styles/{$name}.yaml", Yaml::dump(['name' => ucfirst($name)] + ($type ? ['type' => $type] : []) + ['form' => ['fields' => [
                'color' => ['type' => 'input.colorpicker', 'label' => 'Color', 'default' => '#000000'],
            ]]], 10));
        }
    }

    public function testTheBlocksAreGroupedByTypeInTheThemeOrder(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Test', 'version' => '1.0.0'], 'admin' => ['styles' => [
            'section' => ['menu'],
            'missing' => ['nothing'],
            'core' => ['base', 'missing'],
        ]]], 10));
        $this->bootTheme();

        $groups = (new Styles($this->genesis))->group();

        // "particle": the Particle Styles sections of the engine (genesis-core/blueprints/styles).
        self::assertSame(['section', 'core', 'block', 'particle'], array_keys($groups), 'The theme order, then the other types by name.');
        self::assertSame(['menu', 'footer'], array_keys($groups['section']), 'The theme order, then by name.');
        self::assertSame(['base', 'accent'], array_keys($groups['core']));
        self::assertSame(['extra'], array_keys($groups['block']), 'Blocks without a type.');
        self::assertSame('Menu', $groups['section']['menu']['name']);
    }

    public function testWithoutThemeOrderTheBlocksAreSortedByName(): void
    {
        $this->bootTheme();

        $groups = (new Styles($this->genesis))->group();

        self::assertSame(['block', 'core', 'particle', 'section'], array_keys($groups));
        // Without an order for the type, the blocks stay in the order they were found.
        self::assertEqualsCanonicalizing(['accent', 'base'], array_keys($groups['core']));
    }

    public function testOneBlock(): void
    {
        $this->bootTheme();
        $styles = new Styles($this->genesis);

        // Before the blocks are loaded: read from its file.
        self::assertSame('Accent', $styles->get('accent')['name']);
        self::assertSame('core', $styles->get('accent')['type']);

        // After: from the loaded blocks.
        $all = $styles->all();
        $theme = array_filter($all, static fn (array $block): bool => ($block['type'] ?? null) !== 'particle');
        self::assertCount(5, $theme, 'The blocks of the theme.');
        self::assertCount(5 + 52, $all, 'With the 52 Particle Styles sections of the engine.');
        self::assertSame($all['menu'], $styles->get('menu'));

        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Settings not found.');
        $styles->get('missing');
    }

    public function testTheBlueprintFormOfABlock(): void
    {
        $this->bootTheme();

        $form = (new Styles($this->genesis))->getBlueprintForm('footer');

        self::assertSame('Footer', $form->get('name'));
        self::assertSame('#000000', $form->get('form/fields/color/default', null, '/'));
    }
}
