<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Menu;

use Genesis\Component\Config\Config;
use Genesis\Component\Menu\AbstractMenu;
use Genesis\Component\Menu\Item;
use Genesis\Framework\Menu;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The menu model without rendering: menu selection, menu editor data (ordering, columns,
 * custom menus, particles added in the editor), lookups and the item tree.
 *
 * The test platform menu (tests/integration/Support/Menu.php) has Home, About,
 * About / Team and Contact; Home is the active page.
 */
final class MenuModelTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
    }

    public function testMenuSelection(): void
    {
        /** @var Menu $menu */
        $menu = $this->genesis['menu'];

        // No default menu on the platform: the first menu.
        self::assertNull($menu->getDefaultMenuName());
        self::assertFalse($menu->hasDefaultMenu());
        self::assertNull($menu->getActiveMenuName());
        self::assertFalse($menu->hasActiveMenu());
        self::assertSame('mainmenu', $menu->instance()->name());
        self::assertSame('mainmenu', $menu->instance(['menu' => ''])->name());

        $this->assertMenuError('Menu not found', $menu, ['menu' => 'footer']);
        // The menu of the active page: the platform has none.
        $this->assertMenuError('No menu selected', $menu, ['menu' => '-active-']);
        $this->assertMenuError('Site does not have menus', new class extends Menu {
            public function getMenus(): array
            {
                return [];
            }
        }, []);
    }

    public function testPlatformDefaultAndActiveMenus(): void
    {
        $menu = new class extends Menu {
            public function getMenus(): array
            {
                return ['mainmenu', 'footer'];
            }

            public function getDefaultMenuName(): ?string
            {
                return 'footer';
            }

            public function getActiveMenuName(): ?string
            {
                return 'mainmenu';
            }
        };

        self::assertSame('footer', $menu->instance()->name());
        self::assertSame('mainmenu', $menu->instance(['menu' => '-active-'])->name());
    }

    public function testLookups(): void
    {
        $menu = $this->menu();

        self::assertSame('', $menu->root()->id);
        self::assertSame('team', $menu->get('about/team')->alias);
        self::assertNull($menu->get('missing'));
        self::assertSame('home', $menu->getBase()->id);
        self::assertSame('home', $menu->getDefault()->id);
        self::assertSame('home', $menu->getActive()->id);
        self::assertSame('home', $menu->getCacheId());
        self::assertSame(['title' => 'Mainmenu'], $menu->settings());

        self::assertTrue($menu->isActive($menu['home']));
        self::assertTrue($menu->isCurrent($menu['home']));
        self::assertFalse($menu->isActive($menu['about']));
        self::assertFalse($menu->isCurrent($menu['about']));
        self::assertFalse($menu->isActive(null));
        self::assertFalse($menu->isCurrent(null));
    }

    public function testActiveParents(): void
    {
        $menu = $this->menu();
        (new \ReflectionProperty(AbstractMenu::class, 'active'))->setValue($menu, 'about/team');

        self::assertTrue($menu->isActive($menu['about']), 'Parents of the active item are active.');
        self::assertFalse($menu->isCurrent($menu['about']));
        self::assertTrue($menu->isCurrent($menu['about/team']));

        (new \ReflectionProperty(AbstractMenu::class, 'active'))->setValue($menu, null);
        self::assertSame('-inactive-', $menu->getCacheId());
        self::assertFalse($menu->isActive($menu['about']));
        self::assertFalse($menu->isCurrent($menu['about']));
    }

    public function testOrderingInColumns(): void
    {
        $this->menuFile([
            'ordering' => ['home' => '', 'contact' => '', 'about' => [['team' => ''], []]],
            'items' => ['about' => ['columns' => [100]]],
        ]);
        $menu = $this->menu();

        self::assertSame(['', 'about'], array_keys($menu->ordering()), 'Only items with children are ordered.');
        self::assertSame([['home', 'contact', 'about']], $menu->ordering()['']);
        self::assertSame([['about/team']], $menu->ordering()['about']);
        self::assertSame('standard', $menu['about']->getDropdown());
    }

    public function testGroupedOrderingOfTheTopLevel(): void
    {
        // The menu editor saves columns of the top level as a list of groups.
        $menu = $this->genesis['menu'];
        $instance = $menu->instance(['menu' => 'mainmenu']);
        $instance->sortAll([['contact' => '', 'about' => ['team' => '']], ['home' => '']]);

        $groups = $instance->root()->groups();
        self::assertSame(['contact', 'about'], array_values(array_map(static fn (Item $item) => $item->id, $groups[0])));
        self::assertSame(['home'], array_values(array_map(static fn (Item $item) => $item->id, $groups[1])));
        self::assertSame(1, $instance['home']->group);
        self::assertSame('fullwidth', $instance->root()->getDropdown());
        self::assertSame(['contact', 'about', 'home'], array_map(static fn (Item $item) => $item->id, $instance->root()->children()));
    }

    /**
     * Regression: an item missing from the saved column ordering (added in the CMS later) is
     * put into the first column, but the children were ordered "ordered columns, then the
     * new item" while groups() slices the children by the column counts: the first column got
     * the first item of the second column and the new item moved to the second column.
     */
    public function testNewItemsStayInTheFirstColumn(): void
    {
        $this->menuFile([
            'ordering' => [['home' => ''], ['about' => ['team' => '']]],
            'items' => ['' => ['columns' => [50, 50]]],
        ]);
        $menu = $this->menu();
        $ids = static fn (array $items): array => array_values(array_map(static fn (Item $item) => $item->id, $items));

        self::assertSame([['home', 'contact'], ['about']], array_map($ids, $menu->root()->groups()));
        self::assertSame([2, 1], $menu->root()->columns_count);
    }

    public function testEditorDataOverridesTheMenuFile(): void
    {
        // The menu editor sends the edited menu (items and ordering) with an AJAX request.
        $config = new Config([
            'settings' => ['title' => 'Edited'],
            'ordering' => [['contact' => '', 'home' => '', 'about' => [['team' => '', '__particle-abc' => ''], []]]],
            'items' => [
                'about' => ['title' => 'About Us', 'dropdown_hide' => '1'],
                'about/__particle-abc' => ['id' => '__particle-abc', 'type' => 'particle', 'particle' => 'copyright', 'title' => 'Copyright', 'alias' => '__particle-abc', 'parent_id' => 'about'],
            ],
        ]);

        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu', 'POST' => true], $config);

        self::assertSame(['title' => 'Edited'], $menu->settings());
        self::assertSame('About Us', $menu['about']->title);
        self::assertSame(['contact', 'home', 'about'], array_map(static fn (Item $item) => $item->id, $menu->root()->children()));
        self::assertSame(['about/team', 'about/__particle-abc'], array_map(static fn (Item $item) => $item->path, $menu['about']->children()));
        self::assertSame('__particle-abc', $menu['__particle-abc']->id);

        // Particle items list their path; items not in the tree their key.
        $items = $menu->items(false);
        self::assertArrayHasKey('about/__particle-abc', $items);
        self::assertSame('About Us', $items['about']['title']);
    }

    public function testCustomMenus(): void
    {
        // A menu made in the menu editor only (no CMS items).
        $this->menuFile([
            'settings' => ['type' => 'custom', 'title' => 'Custom'],
            'ordering' => ['shop' => ['cart' => '']],
            'items' => [
                'shop' => ['type' => 'link', 'title' => 'Shop', 'link' => '/shop'],
                'shop/cart' => ['type' => 'link', 'title' => 'Cart', 'link' => '/cart'],
                'shop/__particle-off' => ['type' => 'particle', 'particle' => 'copyright', 'title' => 'Off', 'options' => ['particle' => ['enabled' => '0']]],
            ],
        ]);
        $menu = $this->menu();

        self::assertSame(['shop'], array_map(static fn (Item $item) => $item->id, $menu->root()->children()));
        self::assertSame(['shop/cart', 'shop/__particle-off'], array_map(static fn (Item $item) => $item->id, $menu['shop']->children()));
        self::assertSame(2, $menu['shop/cart']->level);
        self::assertSame('cart', $menu['shop/cart']->alias);
        self::assertFalse($menu['shop/__particle-off']->enabled, 'The particle setting decides.');
        self::assertTrue($menu['shop/cart']->enabled);
    }

    public function testCmsItemsKeepTheirGenesisMetadata(): void
    {
        // Platforms store Genesis data in the CMS item ("Genesis" metadata): the YAML file does not override it.
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu']);
        $menu['contact']->Genesis = true;
        $menu['contact']->title = 'Contact (CMS)';
        $menu->addCustom([], ['contact' => ['title' => 'From YAML'], 'about' => ['title' => 'About (YAML)']]);

        self::assertSame('Contact (CMS)', $menu['contact']->title);
        self::assertSame('About (YAML)', $menu['about']->title);

        // Only particles are added to a menu of the CMS (items removed in the CMS stay removed).
        $menu->addCustom([], ['removed' => ['title' => 'Removed']]);
        self::assertNull($menu['removed']);
    }

    public function testYamlPathsOfItems(): void
    {
        // Platforms with CMS aliases different from the menu editor paths (yaml_alias).
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu']);
        $menu['about']->yaml_path = 'about';
        $menu->add(new Item($menu, ['id' => 'news', 'parent_id' => 'about', 'alias' => 'news-2', 'yaml_alias' => 'news']));
        // Without a YAML path of the parent, the YAML path is the alias.
        $menu->add(new Item($menu, ['id' => 'faq', 'parent_id' => 'contact', 'alias' => 'faq-1', 'yaml_alias' => 'faq']));
        self::assertSame('faq', $menu['faq']->yaml_path);

        self::assertSame('about/news-2', $menu['news']->path);
        self::assertSame('about/news', $menu['news']->yaml_path);
        self::assertSame('news', $menu->get('about/news')->id);
        self::assertSame('news', $menu->get('about/news-2')->id);

        // Added once only; items without a parent are not in the tree.
        $menu->add(new Item($menu, ['id' => 'news', 'parent_id' => 'contact', 'alias' => 'other']));
        $menu->add(new Item($menu, ['id' => 'orphan', 'parent_id' => 'missing', 'alias' => 'orphan']));
        self::assertSame('about/news-2', $menu['news']->path);
        self::assertNull($menu->get('orphan'));
        self::assertSame('orphan', $menu['orphan']->id);
        self::assertArrayHasKey('orphan', $menu->items(false), 'Items without a path are listed by their key.');
    }

    public function testFlattenAndPrepareOrdering(): void
    {
        $ordering = [['home' => '', 'about' => [['team' => ''], ['history' => '']], 'contact' => '']];

        self::assertSame(
            ['home' => 1, 'about' => 2, 'about/team' => 3, 'about/history' => 4, 'contact' => 5],
            AbstractMenu::flattenOrdering($ordering)
        );
        self::assertSame([], AbstractMenu::flattenOrderingRecurse([]));

        $items = AbstractMenu::prepareMenuItems(
            ['contact' => ['title' => 'C'], 'about' => ['title' => 'A'], 'gone' => ['title' => 'G']],
            $ordering
        );

        // Items in the menu ordering, then the others; ordered paths without settings are not items.
        self::assertSame(['about', 'contact', 'gone'], array_keys($items));
        self::assertSame(['title' => 'A', 'columns_count' => [1, 1]], $items['about']);
        self::assertSame(['title' => 'C'], $items['contact']);

        // Trailing empty columns are removed; a single column has no column settings.
        $items = AbstractMenu::prepareMenuItems(['about' => ['columns' => [50, 50], 'columns_count' => [1, 0]]], ['about' => [['team' => ''], []]], []);
        self::assertSame(['columns' => [], 'columns_count' => []], $items['about']);
    }

    public function testItemTree(): void
    {
        $menu = $this->menu();
        $about = $menu['about'];
        $team = $menu['about/team'];

        self::assertSame(['About', 'Team'], $team->getEscapedTitles());
        self::assertSame(['About', ''], $team->getEscapedTitles(false));
        self::assertSame($about, $team->parent());
        self::assertTrue($about->hasChildren());
        self::assertFalse($team->hasChildren());
        self::assertCount(1, $about);
        self::assertSame([$team], $about->getGroup(0));
        self::assertSame([], $about->getGroup(3));
        self::assertSame(100, $about->columnWidth(0));
        self::assertSame(12, $about->columnSpan(0));

        $about->update(['columns' => [25, 75]]);
        self::assertSame(3, $about->columnSpan(0));
        self::assertSame(9, $about->columnSpan(1));

        self::assertSame('/about', $about->url());
        self::assertSame('/about-us', $about->url('/about-us'));
        self::assertNull($about->url(null));

        $about->removeChild($team);
        self::assertFalse($about->hasChildren());
        self::assertSame([], $about->children());
    }

    public function testChildOrderingAndGroups(): void
    {
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu']);
        $root = $menu->root();
        $ids = static fn (array $items): array => array_values(array_map(static fn (Item $item) => $item->id, $items));

        self::assertSame(['about', 'contact', 'home'], $ids($root->sortChildren('abc')->children()));
        self::assertSame(['home', 'contact', 'about'], $ids($root->sortChildren('cba')->children()));
        self::assertSame(['home', 'contact', 'about'], $ids($root->sortChildren('unknown')->children()));
        self::assertSame(['about', 'home', 'contact'], $ids($root->sortChildren(['about' => 1, 'missing' => 2])->children()));
        self::assertSame(['contact', 'home', 'about'], $ids($root->reverse()->children()));
        self::assertSame([], $ids($menu['contact']->sortChildren('abc')->children()), 'Nothing to sort.');

        // Two columns; children not in the ordering go to the first column.
        $root->update(['columns' => [50, 50]]);
        $root->groupChildren([['home' => ''], ['about' => ''], 'not a group']);
        self::assertSame([['home', 'contact'], ['about']], array_map($ids, $root->groups()));
        self::assertSame([2, 1], $root->columns_count);
        self::assertSame(['home', 'contact', 'about'], $ids($root->children()), 'Children are in the order of the columns.');
        self::assertSame(1, $menu['about']->group);
        self::assertSame($menu['contact'], $menu['contact']->groupChildren([['x' => '']]));

        // Column counts with children left over: they join the last column.
        $root->update(['columns_count' => [1]]);
        self::assertSame([['home', 'contact', 'about']], array_map($ids, $root->groups()));
    }

    public function testItemsWithUnknownChildren(): void
    {
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu']);
        $root = $menu->root();

        // Children that are no menu items (removed from the CMS) are skipped.
        $root->addChild(new Item($menu, ['id' => 'ghost', 'alias' => 'ghost']));
        unset($menu['home']);
        self::assertSame(['about', 'contact'], array_map(static fn (Item $item) => $item->id, $root->children()));

        // A first child that is missing is skipped too.
        $root->sortChildren(['ghost' => 1, 'home' => 2]);
        self::assertSame(['about', 'contact'], array_map(static fn (Item $item) => $item->id, $root->children()));

        $root->groupChildren([['ghost' => '', 'about' => '']]);
        self::assertSame(['about', 'contact'], array_values(array_map(static fn (Item $item) => $item->id, $root->groups()[0])));

        $root->update(['columns_count' => []]);
        $groups = (new \ReflectionProperty(Item::class, 'groups'));
        $groups->setValue($root, [['ghost' => 'ghost', 'contact' => 'contact']]);
        self::assertSame(['contact'], array_map(static fn (Item $item) => $item->id, $root->groups()[0]));
    }

    public function testGroupsOfAnItemLoopEnd(): void
    {
        // A broken tree (an item that is its own child) does not recurse forever.
        $menu = $this->genesis['menu']->instance(['menu' => 'mainmenu']);
        $menu['about']->update(['group' => 5]);
        $menu['about']->addChild($menu['about']);
        $menu->sortAll([]);

        self::assertSame(0, $menu['about']->group);
        self::assertSame(0, $menu['home']->group);
    }

    public function testSerialization(): void
    {
        $menu = $this->menu();
        $about = $menu['about'];

        $copy = unserialize(serialize($about));
        self::assertInstanceOf(Item::class, $copy);
        self::assertSame($about->toArray(), $copy->toArray());
        self::assertSame('/about', $copy->url());

        // \Serializable interface methods (Genesis\Component\Serializable\Serializable).
        $data = $about->serialize();
        $other = new Item($menu);
        $other->unserialize($data);
        self::assertSame($about->toArray(), $other->toArray());

        $json = json_decode((string) json_encode($about), true);
        self::assertSame(['items', 'groups', 'children', 'url'], array_keys($json));
        self::assertSame('About', $json['items']['title']);
        self::assertArrayNotHasKey('target', $json['items'], 'Default values are left out.');
        self::assertSame(['items', 'groups', 'children', 'url'], array_keys($about->__debugInfo()));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Serialized data is not valid');
        $other->__unserialize(['version' => 1, 'items' => []]);
    }

    public function testNormalize(): void
    {
        self::assertSame(
            ['type' => 'particle', 'title' => 'Particle', 'path' => 'a/c', 'yaml_path' => 'a/b', 'alias' => 'c'],
            Item::normalize(['type' => 'particle', 'link' => '/x', 'title' => 'Particle', 'path' => 'a/c', 'yaml_path' => 'a/b', 'alias' => 'c', 'yaml_alias' => 'c', 'tree' => [1], 'enabled' => 1, 'custom' => 'x'], ['custom'])
        );
        self::assertSame(
            ['link' => '/x', 'enabled' => true, 'target' => '_self', 'path' => 'a'],
            Item::normalize(['link' => '/x', 'enabled' => 'yes', 'target' => '_self', 'path' => 'a', 'yaml_path' => 'a'], [], true)
        );
    }

    // ---------------------------------------------------------------------------------

    private function menuFile(array $config): void
    {
        $this->siteFile('theme/config/menu/mainmenu.yaml', Yaml::dump($config, 10));
    }

    private function menu(): Menu
    {
        return $this->genesis['menu']->instance(['menu' => 'mainmenu']);
    }

    private function assertMenuError(string $message, AbstractMenu $menu, array $params): void
    {
        try {
            $menu->instance($params);
            self::fail("Expected: {$message}");
        } catch (\RuntimeException $e) {
            self::assertSame($message, $e->getMessage());
            self::assertSame(404, $e->getCode());
        }
    }
}
