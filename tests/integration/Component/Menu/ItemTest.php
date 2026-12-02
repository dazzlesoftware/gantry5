<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Menu;

use Genesis\Component\Menu\Item;
use Genesis\Framework\Menu;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Menu items (Genesis\Component\Menu\Item): titles, columns and groups, child ordering,
 * iteration, serialization and the normalized (menu file) form.
 *
 * Uses the test platform menu (Home, About, About / Team, Contact).
 */
final class ItemTest extends IntegrationTestCase
{
    private Menu $menu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
        $this->menu = $this->genesis['menu']->instance(['menu' => 'mainmenu']);
    }

    protected function tearDown(): void
    {
        unset($this->menu);
        parent::tearDown();
    }

    /**
     * Breadcrumb titles are escaped, with or without the item itself.
     */
    public function testEscapedTitles(): void
    {
        $this->menu['about']->title = 'About & <Us>';

        self::assertSame(['About &amp; &lt;Us&gt;', 'Team'], $this->menu['about/team']->getEscapedTitles());
        self::assertSame(['About &amp; &lt;Us&gt;', ''], $this->menu['about/team']->getEscapedTitles(false));
        self::assertSame([''], $this->menu['about']->getEscapedTitles(false));
    }

    /**
     * Explicit dropdown type, column widths and Bootstrap column spans.
     */
    public function testDropdownAndColumns(): void
    {
        $about = $this->menu['about'];
        self::assertSame('standard', $about->getDropdown());
        $about->dropdown = 'fullwidth';
        self::assertSame('fullwidth', $about->getDropdown());

        self::assertSame(100, $about->columnWidth(0), 'One column takes the full width.');
        self::assertSame(12, $about->columnSpan(0));
        $about->update(['columns' => [25, 0.1]]);
        self::assertSame(3, $about->columnSpan(0));
        self::assertSame(1, $about->columnSpan(1), 'At least one column.');
        self::assertSame([$this->menu['about/team']], $about->getGroup(0));
        self::assertSame([], $about->getGroup(5), 'Missing columns are empty.');
    }

    /**
     * Grouping children into columns: unknown and non-list groups are skipped and leftover
     * children go to the first column; explicit groups skip children missing from the menu.
     */
    public function testGroupChildren(): void
    {
        $root = $this->menu->root();
        $root->groupChildren([1 => ['contact' => '', 'nowhere' => ''], 2 => 'not-a-list']);

        $groups = $root->groups();
        self::assertSame(['home', 'about'], array_keys($groups[0]), 'Leftover children go to the first column.');
        self::assertSame(['contact'], array_keys($groups[1]));
        self::assertSame(1, $this->menu['contact']->group);
        self::assertSame([0 => 2, 1 => 1], $root->columns_count);

        // Explicit groups (no column counts), with a child that is not in the menu.
        $root->addChild(new Item($this->menu, ['id' => 'ghost', 'alias' => 'ghost']));
        $root->groupChildren([['ghost' => '', 'home' => '']]);
        $root->update(['columns_count' => []]);
        $groups = $root->groups();
        self::assertCount(1, $groups);
        self::assertSame(['home', 'about', 'contact'], array_map(static fn (Item $item) => $item->id, $groups[0]), 'Children missing from the menu are skipped.');

        $empty = $this->menu['contact'];
        self::assertSame($empty, $empty->groupChildren([['x' => '']]), 'Items without children are not grouped.');
        self::assertSame([[]], $empty->groups());
    }

    /**
     * Children ordering: explicit order, alphabetical, reversed, unknown modes and reversing.
     */
    public function testSortAndReverseChildren(): void
    {
        $root = $this->menu->root();

        $root->sortChildren('cba');
        self::assertSame(['home', 'contact', 'about'], $this->ids($root));
        $root->sortChildren('abc');
        self::assertSame(['about', 'contact', 'home'], $this->ids($root));
        $root->sortChildren('unknown');
        self::assertSame(['about', 'contact', 'home'], $this->ids($root), 'Unknown modes keep the order.');
        $root->sortChildren(['home' => '', 'nowhere' => '']);
        self::assertSame(['home', 'about', 'contact'], $this->ids($root));
        $root->reverse();
        self::assertSame(['contact', 'about', 'home'], $this->ids($root));

        $leaf = $this->menu['contact'];
        self::assertSame($leaf, $leaf->sortChildren('abc'));
        self::assertSame([], $leaf->children());
    }

    /**
     * Removing children, iteration over children missing from the menu and an empty iterator.
     */
    public function testIteration(): void
    {
        $root = $this->menu->root();
        $root->removeChild($this->menu['contact']);
        self::assertSame(['home', 'about'], $this->ids($root));
        self::assertCount(2, $root);

        $ghost = new Item($this->menu, ['id' => 'ghost', 'alias' => 'ghost']);
        $parent = new Item($this->menu, ['id' => 'parent', 'alias' => 'parent']);
        $parent->addChild($ghost);
        $parent->addChild($this->menu['home']);
        self::assertSame(['home'], $this->ids($parent), 'Children missing from the menu are skipped, also the first one.');

        $leaf = $this->menu['contact'];
        $leaf->rewind();
        self::assertFalse($leaf->valid());
        self::assertNull($leaf->current());
    }

    /**
     * Serialization keeps the item data; unknown versions are rejected.
     */
    public function testSerialization(): void
    {
        $about = $this->menu['about'];
        $data = $about->__serialize();
        self::assertSame(Item::VERSION, $data['version']);
        self::assertSame(['about/team' => 'team'], $data['children']);
        self::assertSame('/about', $data['url']);

        $copy = (new \ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        $copy->__unserialize($data);
        self::assertSame($about->toArray(), $copy->toArray());
        self::assertSame('/about', $copy->url());

        $copy->__unserialize(['url' => null] + $data);
        self::assertNull($copy->url());

        $json = $about->jsonSerialize();
        self::assertSame(['id' => 'about', 'path' => 'about', 'alias' => 'about', 'title' => 'About', 'link' => '/about', 'level' => 1], $json['items']);
        self::assertSame('/about', $json['url']);
        self::assertSame(['items', 'groups', 'children', 'url'], array_keys($about->__debugInfo()));

        $this->expectException(\UnexpectedValueException::class);
        $copy->__unserialize(['version' => 1] + $data);
    }

    /**
     * The normalized form drops defaults, links of particles, ignored keys and YAML paths
     * equal to the path; defaults can be kept.
     */
    public function testNormalize(): void
    {
        self::assertSame(
            ['type' => 'particle', 'title' => 'P', 'yaml_alias' => 'other', 'enabled' => false],
            Item::normalize(['type' => 'particle', 'link' => '/x', 'title' => 'P', 'path' => 'p', 'yaml_path' => 'p', 'alias' => 'a', 'yaml_alias' => 'other', 'enabled' => 0, 'visible' => 1, 'tree' => [1]], ['path', 'alias'])
        );
        self::assertSame(
            ['type' => 'link', 'alias' => 'a', 'visible' => true],
            Item::normalize(['type' => 'link', 'alias' => 'a', 'yaml_alias' => 'a', 'visible' => 1], [], true)
        );
    }

    /**
     * @return list<string>
     */
    private function ids(Item $item): array
    {
        $ids = [];
        foreach ($item as $child) {
            $ids[] = (string) $child->id;
        }

        return $ids;
    }
}
