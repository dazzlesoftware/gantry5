<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Menu;

use Genesis\Component\Config\Config;
use Genesis\Component\Menu\Item;
use Genesis\Framework\Menu;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The menu model (Genesis\Component\Menu\AbstractMenu, Item) and the Menu particle:
 * CMS items, levels, menu editor overrides (genesis-config://menu/<menu>.yaml: titles,
 * hidden items, ordering, columns, particles in menus) and the rendered navigation.
 *
 * The test platform menu (tests/integration/Support/Menu.php) has Home, About,
 * About / Team and Contact; Home is the active page.
 */
final class MenuTest extends IntegrationTestCase
{
    public function testLevelsLimitTheItems(): void
    {
        $this->bootTheme();

        self::assertSame(['home', 'about', 'about/team', 'contact'], $this->routes(['startLevel' => 1, 'maxLevels' => 0]));
        self::assertSame(['home', 'about', 'contact'], $this->routes(['startLevel' => 1, 'maxLevels' => 1]));
        self::assertSame(['about/team'], $this->routes(['startLevel' => 2, 'maxLevels' => 0, 'base' => 'about']));
    }

    public function testMenuEditorOverridesTitlesOrderingAndVisibility(): void
    {
        $this->menuFile([
            'ordering' => ['contact' => '', 'about' => ['team' => ''], 'home' => ''],
            'items' => [
                'about' => ['title' => 'About Us', 'columns' => [60, 40], 'dropdown' => 'fullwidth'],
                'contact' => ['enabled' => false],
            ],
        ]);
        $this->bootTheme();

        $menu = $this->menu();
        self::assertSame('About Us', $menu['about']->title);
        self::assertSame('fullwidth', $menu['about']->dropdown);
        self::assertSame(['contact', 'about', 'home'], array_keys($this->childrenOf($menu->root())), 'Ordering from the menu editor.');
        self::assertSame(60, $menu['about']->columnWidth(0));
        self::assertSame(40, $menu['about']->columnWidth(1));

        $html = $this->renderMenu();
        self::assertStringContainsString('About Us', $html);
        self::assertStringNotContainsString('>Contact<', $html, 'Disabled items are not shown.');
    }

    public function testParticlesInMenus(): void
    {
        $this->menuFile(['items' => [
            'about/__particle-copyright' => [
                'type' => 'particle',
                'particle' => 'copyright',
                'title' => 'Copyright',
                'options' => ['particle' => ['enabled' => '1', 'owner' => 'Menu Particle Owner', 'date' => ['start' => '2020', 'end' => '2020']]],
            ],
        ]]);
        $this->bootTheme();

        self::assertArrayHasKey('about/__particle-copyright', $this->childrenOf($this->menu()['about']));
        self::assertStringContainsString('Menu Particle Owner', $this->renderMenu(), 'The particle renders in the dropdown.');
    }

    public function testRenderedNavigation(): void
    {
        $this->menuFile(['items' => ['about' => ['title' => '<img src=x onerror=alert(1)>About', 'class' => 'about-item', 'target' => '_blank']]]);
        $this->bootTheme();

        $html = $this->renderMenu();
        $xpath = $this->xpath($html);

        self::assertSame(1, $xpath->query('//ul[contains(@class, "g-toplevel")]')->length, 'One top level list.');
        $home = $xpath->query('//li[contains(@class, "g-menu-item-home")]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $home);
        self::assertStringContainsString('active', $home->getAttribute('class'), 'The current page is active.');

        $about = $xpath->query('//li[contains(@class, "g-menu-item-about")]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $about);
        self::assertStringContainsString('about-item', $about->getAttribute('class'), 'Custom item class.');
        self::assertStringContainsString('g-parent', $about->getAttribute('class'), 'Items with children are parents.');
        self::assertSame(0, $xpath->query('//img[@onerror]')->length, 'Titles are escaped.');

        $link = $xpath->query('.//a', $about)->item(0);
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertStringContainsString('noopener', $link->getAttribute('rel'), 'New windows do not get access to the opener.');
        self::assertSame(1, $xpath->query('.//ul//li[contains(@class, "g-menu-item-about/team") or contains(@class, "g-menu-item-team")]', $about)->length, 'The child is in the submenu.');
    }

    /**
     * The nested ordering of the menu editor (columns are lists) flattens to [path => position].
     */
    public function testFlattenOrdering(): void
    {
        self::assertSame(
            ['home' => 1, 'about' => 2, 'about/team' => 3, 'about/__particle-x' => 4, 'contact' => 5, '2024' => 6],
            Menu::flattenOrdering(['home' => '', 'about' => [['team' => ''], ['__particle-x' => ''], []], 'contact' => '', '2024' => ''])
        );
        self::assertSame(['home' => 1], Menu::flattenOrdering([['home' => '']]), 'A main level wrapped in a column is unwrapped.');
        self::assertSame([], Menu::flattenOrdering([]));
    }

    /**
     * Menu editor items get their column counts from the ordering and come in ordering order;
     * a single column (or only empty ones) removes the column settings.
     */
    public function testPrepareMenuItemsEmbedsColumns(): void
    {
        $items = Menu::prepareMenuItems(
            ['contact' => ['title' => 'C'], 'about' => ['title' => 'A'], 'about/team' => ['title' => 'T'], 'home/x' => ['title' => 'X']],
            ['about' => [['team' => ''], ['__particle-x' => ''], [], []], 'contact' => [['sub' => '']], 'home' => [[]]]
        );

        self::assertSame(['about', 'about/team', 'contact', 'home', 'home/x'], array_keys($items), 'Items follow the ordering; ordering entries without data are dropped.');
        self::assertSame([1, 1], $items['about']['columns_count']);
        self::assertSame([], $items['contact']['columns'], 'A single column has no column settings.');
        self::assertSame([], $items['contact']['columns_count']);
        self::assertSame(['columns' => [], 'columns_count' => []], $items['home'], 'Only empty columns: no column settings.');

        self::assertSame(['a' => ['title' => 'A']], Menu::prepareMenuItems(['a' => ['title' => 'A']], [], ['a' => 1, 'b' => 2]), 'A given order map is used.');
    }

    /**
     * Saving in the menu editor: the posted configuration (items + ordering with columns)
     * overrides the CMS menu and particles are added to their parent item.
     */
    public function testInstanceWithPostedConfiguration(): void
    {
        $this->bootTheme();

        $posted = new Config([
            'settings' => ['title' => 'Main'],
            'ordering' => ['contact' => '', 'about' => [['team' => ''], ['__particle-copyright' => '']], 'home' => ''],
            'items' => [
                'about' => ['title' => 'About Us'],
                'about/__particle-copyright' => [
                    'id' => 'about/__particle-copyright',
                    'parent_id' => 'about',
                    'alias' => '__particle-copyright',
                    'type' => 'particle',
                    'particle' => 'copyright',
                    'title' => 'Copyright',
                ],
                'contact/ignored' => ['title' => 'Not a particle'],
            ],
        ]);
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu', 'POST' => true], $posted);

        self::assertSame($posted, $menu->config());
        self::assertSame('Main', $menu->settings()['title']);
        self::assertSame('About Us', $menu['about']->title);
        self::assertNull($menu['contact/ignored'], 'Only particles are added to a CMS menu.');
        self::assertSame(['contact', 'about', 'home'], array_keys($this->childrenOf($menu->root())));

        $about = $menu['about'];
        self::assertCount(2, $about->groups());
        self::assertSame('fullwidth', $about->getDropdown(), 'Several columns default to a full width dropdown.');
        self::assertSame(1, $menu['about/__particle-copyright']->group);
        self::assertSame(
            ['' => [['contact', 'about', 'home']], 'about' => [['about/team'], ['about/__particle-copyright']]],
            $menu->ordering()
        );
        self::assertSame($menu['about/__particle-copyright'], $menu->get('about/__particle-copyright'));
        self::assertNull($menu->get('nowhere'));
    }

    /**
     * Items not in the column counts go to the last column.
     */
    public function testItemsMissingFromColumnCountsGoToTheLastColumn(): void
    {
        $this->bootTheme();

        $posted = new Config([
            'ordering' => [],
            'items' => [
                'about' => ['columns_count' => [0]],
                'about/__particle-a' => ['id' => 'about/__particle-a', 'parent_id' => 'about', 'alias' => '__particle-a', 'type' => 'particle', 'title' => 'A'],
            ],
        ]);
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu', 'POST' => true], $posted);

        $groups = $menu['about']->groups();
        self::assertCount(1, $groups);
        self::assertSame(['about/team', 'about/__particle-a'], array_map(static fn ($item) => $item->id, array_values($groups[0])));
        self::assertSame('standard', $menu['about']->getDropdown());
    }

    /**
     * Menu selection: the default (first) menu, the active menu and unknown menus.
     */
    public function testMenuSelection(): void
    {
        $this->bootTheme();

        /** @var Menu $menus */
        $menus = $this->genesis['menu'];
        self::assertSame('mainmenu', $menus->instance(['menu' => ''])->name(), 'Without a default menu the first menu is used.');
        self::assertFalse($menus->hasDefaultMenu());
        self::assertFalse($menus->hasActiveMenu());
        self::assertNull($menus->getActiveMenuName());

        foreach (['-active-' => 'No menu selected', 'nope' => 'Menu not found'] as $name => $message) {
            try {
                $menus->instance(['menu' => $name]);
                self::fail("Menu {$name} was accepted.");
            } catch (\RuntimeException $e) {
                self::assertSame($message, $e->getMessage());
                self::assertSame(404, $e->getCode());
            }
        }

        $empty = new class extends Menu {
            public function getMenus(): array
            {
                return [];
            }
        };
        $this->expectExceptionObject(new \RuntimeException('Site does not have menus', 404));
        $empty->instance(['menu' => 'mainmenu']);
    }

    /**
     * Base, default and active items, and which items are active or current.
     */
    public function testActiveDefaultAndBaseItems(): void
    {
        $this->bootTheme();

        $menu = $this->menu(['base' => 'about']);
        self::assertSame('about', $menu->getBase()->id);
        self::assertSame('home', $menu->getDefault()->id);
        self::assertSame('home', $menu->getActive()->id);
        self::assertSame('home', $menu->getCacheId());
        self::assertTrue($menu->isActive($menu['home']));
        self::assertTrue($menu->isCurrent($menu['home']));
        self::assertFalse($menu->isActive($menu['about']));
        self::assertFalse($menu->isCurrent($menu['about']));
        self::assertFalse($menu->isActive(null));
        self::assertFalse($menu->isCurrent(null));

        $team = new class extends Menu {
            public function __construct()
            {
                parent::__construct();
                $this->active = 'about/team';
            }
        };
        $menu = $team->instance(['menu' => 'mainmenu']);
        self::assertTrue($menu->isActive($menu['about']), 'Parents of the active item are active.');
        self::assertFalse($menu->isCurrent($menu['about']), 'Only the active item is current.');

        $inactive = new class extends Menu {
            public function __construct()
            {
                parent::__construct();
                $this->active = null;
            }
        };
        $menu = $inactive->instance(['menu' => 'mainmenu']);
        self::assertSame('-inactive-', $menu->getCacheId());
        // Regression: getActive() returned the root item (no path) and isActive() threw a TypeError in strpos().
        self::assertNull($menu->getActive(), 'Without an active page no item is active.');
        self::assertFalse($menu->isActive($menu['home']));
        self::assertFalse($menu->isCurrent($menu['home']));
    }

    /**
     * A custom menu (settings.type: custom) is built from the menu file only.
     */
    public function testCustomMenu(): void
    {
        $this->menuFile([
            'settings' => ['type' => 'custom'],
            'items' => [
                'docs' => ['title' => 'Docs', 'link' => '/docs'],
                'docs/__particle-logo' => ['type' => 'particle', 'particle' => 'logo', 'title' => 'Logo', 'options' => ['particle' => ['enabled' => '0']]],
            ],
        ]);
        $this->bootTheme();

        $menu = $this->menu();
        self::assertSame(['docs', 'docs/__particle-logo'], array_keys($menu->items(false)));
        self::assertSame(1, $menu['docs']->level);
        self::assertSame('docs', $menu['docs/__particle-logo']->parent_id);
        self::assertSame(2, $menu['docs/__particle-logo']->level);
        self::assertFalse($menu['docs/__particle-logo']->enabled, 'Enabled follows the particle setting.');
        self::assertNull($menu['about'], 'No CMS items in a custom menu.');
    }

    /**
     * Adding items: once only, items with a YAML path, and orphans that are not attached.
     */
    public function testAddingItems(): void
    {
        $this->bootTheme();

        $menu = $this->menu();
        $count = \count($menu['about']->children());
        $menu->add($menu['about/team']);
        self::assertCount($count, $menu['about']->children(), 'An item is added once.');

        $menu->add(new Item($menu, ['id' => 'about-yaml', 'parent_id' => 'about', 'alias' => 'yaml', 'yaml_alias' => 'yaml-alias', 'title' => 'Y']));
        self::assertSame('about/yaml', $menu['about-yaml']->path);
        self::assertSame('yaml-alias', $menu['about-yaml']->yaml_path, 'The parent has no YAML path.');
        self::assertSame($menu['about-yaml'], $menu->get('yaml-alias'), 'Items are found by their YAML path.');

        $menu->add(new Item($menu, ['id' => 'orphan', 'parent_id' => 'missing', 'alias' => 'orphan']));
        self::assertNotNull($menu['orphan']);
        self::assertNull($menu['orphan']->path, 'Items without a parent are not attached.');
        self::assertArrayHasKey('orphan', $menu->items(false), 'Unattached items are listed by their key.');
    }

    /**
     * Sorting without a path map uses the item keys; a list ordering makes columns.
     */
    public function testSortAllWithoutPathMap(): void
    {
        $this->bootTheme();

        $menu = $this->menu();
        $menu->sortAll(['contact' => '', 'home' => '', 'about' => ['team' => '']], '', []);
        self::assertSame(['contact', 'home', 'about'], array_keys($this->childrenOf($menu->root())));

        $menu->sortAll([['contact' => ''], ['home' => '', 'about' => ['team' => '']]], '', []);
        $groups = $menu->root()->groups();
        self::assertSame(['contact'], array_map(static fn ($item) => $item->id, array_values($groups[0])));
        self::assertSame(['home', 'about'], array_map(static fn ($item) => $item->id, array_values($groups[1])));

        // The platform menu object itself has no items and no path map.
        $this->genesis['menu']->sortAll([], '', null);
        self::assertCount(0, $this->genesis['menu']);
    }

    /**
     * Assigning columns to children stops at the depth limit (a menu item that is its own child).
     */
    public function testColumnAssignmentStopsOnCyclicMenus(): void
    {
        $this->bootTheme();

        $menu = $this->menu();
        $loop = $menu['contact'];
        $loop->addChild($loop);
        $loop->group = 3;

        $menu->sortAll([], '', []);
        self::assertSame(0, $loop->group, 'The cyclic item got its column and the recursion ended.');
    }

    // ---------------------------------------------------------------------------------

    private function menuFile(array $config): void
    {
        $this->siteFile('theme/config/menu/mainmenu.yaml', Yaml::dump($config, 10));
    }

    private function menu(array $params = []): Menu
    {
        return $this->genesis['menu']->instance($params + ['menu' => 'mainmenu', 'base' => '/', 'startLevel' => 1, 'maxLevels' => 0, 'showAllChildren' => true, 'highlightAlias' => true, 'highlightParentAlias' => true]);
    }

    /**
     * @return list<string>
     */
    private function routes(array $params): array
    {
        $routes = [];
        foreach ($this->menu($params)->items(false) as $route => $item) {
            $routes[] = (string) $route;
        }

        return $routes;
    }

    /**
     * @return array<string, mixed>
     */
    private function childrenOf(?object $item): array
    {
        $children = [];
        foreach ($item?->children() ?? [] as $child) {
            $children[(string) $child->path] = $child;
        }

        return $children;
    }

    private function renderMenu(): string
    {
        return $this->genesis['theme']->getContent([
            'type' => 'particle',
            'subtype' => 'menu',
            'id' => 'menu-1',
            'attributes' => ['menu' => 'mainmenu', 'base' => '/', 'startLevel' => 1, 'maxLevels' => 0, 'renderTitles' => 0, 'hoverExpand' => 1, 'mobileTarget' => 0],
        ])->toString();
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
