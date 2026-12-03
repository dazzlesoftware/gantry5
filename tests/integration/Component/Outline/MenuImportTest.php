<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Outline;

use Genesis\Component\Outline\AssignmentImport;
use Genesis\Component\Outline\MenuImport;
use Genesis\Tests\Integration\Support\MemoryMenuStore;
use PHPUnit\Framework\TestCase;

/**
 * MenuImport and AssignmentImport: the Joomla menus of an archive (joomla/menus.yaml) on a fresh
 * site, on a site that has some of them, imported twice, with ids and aliases that the site
 * already uses, and with menu items or components that the site does not have; then the
 * assignments of the outlines mapped to the site's menu items.
 */
final class MenuImportTest extends TestCase
{
    /**
     * joomla/menus.yaml of a site: Main Menu (Home, Blog > Archive, an alias of Blog, a contact
     * page), Footer (About, at the first level in another menu).
     *
     * @return array<string, mixed>
     */
    private static function archive(): array
    {
        return [
            'menus' => [
                'mainmenu' => ['title' => 'Main Menu', 'description' => 'The main menu'],
                'footer' => ['title' => 'Footer', 'description' => ''],
            ],
            'items' => [
                ['id' => 101, 'menutype' => 'mainmenu', 'parent' => 0, 'title' => 'Home', 'alias' => 'home', 'path' => 'home', 'type' => 'component', 'link' => 'index.php?option=com_content&view=featured', 'component' => 'com_content', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 1, 'img' => '', 'note' => '', 'params' => ['show_title' => '1']],
                ['id' => 102, 'menutype' => 'mainmenu', 'parent' => 0, 'title' => 'Blog', 'alias' => 'blog', 'path' => 'blog', 'type' => 'component', 'link' => 'index.php?option=com_content&view=category&layout=blog&id=8', 'component' => 'com_content', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []],
                ['id' => 105, 'menutype' => 'mainmenu', 'parent' => 102, 'title' => 'Archive', 'alias' => 'archive', 'path' => 'blog/archive', 'type' => 'component', 'link' => 'index.php?option=com_content&view=archive', 'component' => 'com_content', 'language' => '*', 'published' => 0, 'access' => 9, 'browserNav' => 1, 'home' => 0, 'img' => '', 'note' => 'old', 'params' => []],
                ['id' => 103, 'menutype' => 'mainmenu', 'parent' => 0, 'title' => 'News', 'alias' => 'news', 'path' => 'news', 'type' => 'alias', 'link' => 'index.php?Itemid=', 'component' => '', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => ['aliasoptions' => '102', 'alias_redirect' => '0']],
                ['id' => 104, 'menutype' => 'mainmenu', 'parent' => 0, 'title' => 'Shop', 'alias' => 'shop', 'path' => 'shop', 'type' => 'component', 'link' => 'index.php?option=com_shop&view=products', 'component' => 'com_shop', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []],
                ['id' => 106, 'menutype' => 'mainmenu', 'parent' => 104, 'title' => 'Cart', 'alias' => 'cart', 'path' => 'shop/cart', 'type' => 'url', 'link' => 'https://example.com/cart', 'component' => '', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []],
                ['id' => 110, 'menutype' => 'footer', 'parent' => 0, 'title' => 'About', 'alias' => 'about', 'path' => 'about', 'type' => 'heading', 'link' => '', 'component' => '', 'language' => 'en-GB', 'published' => 1, 'access' => 2, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => ['menu_text' => 1]],
                ['id' => 111, 'menutype' => 'footer', 'parent' => 0, 'title' => 'Images', 'alias' => 'images', 'path' => 'images', 'type' => 'separator', 'link' => '', 'component' => '', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []],
            ],
        ];
    }

    /**
     * @return array<string, array{type: string, text: string}[]>
     */
    private static function texts(array $messages): array
    {
        return array_map(static fn (array $message): string => "{$message['type']}: {$message['text']}", $messages);
    }

    public function testAFreshSiteGetsTheMenusWithNewIdsInTheirOrder(): void
    {
        $site = new MemoryMenuStore();
        $site->addItem(101, 'mainmenu-site', 1, 'start', ['title' => 'Start']);
        $site->nextId = 200;

        $result = (new MenuImport())->import(MenuImport::parse(self::archive()), $site);

        self::assertSame(['mainmenu', 'footer'], $result['menus_created']);
        self::assertSame(['title' => 'Main Menu', 'description' => 'The main menu'], $site->menus['mainmenu']);
        self::assertSame([101 => 200, 102 => 201, 105 => 202, 103 => 203, 110 => 204, 111 => 205], $result['ids'], 'Archive ids are remapped: 101 is a site item of another menu.');
        self::assertSame([6, 0, 2], [$result['created'], $result['matched'], $result['skipped']]);

        self::assertSame('Start', $site->items[101]['title'], 'The item with the same id stays as it is.');
        self::assertSame(['mainmenu', 1, 'home', 'Home', 0], [$site->items[200]['menutype'], $site->items[200]['parent_id'], $site->items[200]['path'], $site->items[200]['title'], $site->items[200]['template_style_id']]);
        self::assertSame(['show_title' => '1'], $site->items[200]['params']);
        self::assertSame(['blog/archive', 201, 0, 1], [$site->items[202]['path'], $site->items[202]['parent_id'], $site->items[202]['published'], $site->items[202]['access']]);
        self::assertSame(['aliasoptions' => '201', 'alias_redirect' => '0'], $site->items[203]['params'], 'An alias points to the new id of its target.');
        self::assertSame(['footer', 'about', 'en-GB', 2], [$site->items[204]['menutype'], $site->items[204]['path'], $site->items[204]['language'], $site->items[204]['access']]);
        self::assertSame('images-2', $site->items[205]['alias'], 'A first-level alias cannot be a folder of the site.');
        $firstLevel = array_filter($site->items, static fn (array $item): bool => $item['parent_id'] === 1);
        uasort($firstLevel, static fn (array $a, array $b): int => $a['ordering'] <=> $b['ordering']);
        self::assertSame([101, 200, 201, 203, 204, 205], array_keys($firstLevel), 'Items are added after the existing ones, in the order of the archive.');

        self::assertSame([
            'warning: Menus: 6 menu item(s) created, 0 already on the site, 2 not imported. New menus: mainmenu, footer.',
            'info: Menu item mainmenu/home was the home page of the exported site; it is imported as a normal item.',
            'info: Menu item mainmenu/blog links to index.php?option=com_content&view=category&layout=blog&id=8: the id is the one of the exported site.',
            'info: Menu item mainmenu/blog/archive: the site does not have the access level 9, the item is Public.',
            'warning: Menu item mainmenu/shop was not imported: the site does not have the component com_shop.',
            'warning: Menu item mainmenu/shop/cart was not imported: its parent item was not imported.',
            'info: Menu item footer/images: the alias images is already used at that level, the item was imported as images-2.',
        ], self::texts($result['messages']));
    }

    public function testASecondImportCreatesNothing(): void
    {
        $site = new MemoryMenuStore();
        $data = MenuImport::parse(self::archive());
        $first = (new MenuImport())->import($data, $site);
        $items = $site->items;

        $second = (new MenuImport())->import($data, $site);

        self::assertSame($items, $site->items, 'Nothing is created or changed.');
        self::assertSame($first['ids'], $second['ids'], 'The archive items map to the same site items.');
        self::assertSame([], $second['menus_created']);
        self::assertSame([0, 6, 2], [$second['created'], $second['matched'], $second['skipped']]);
        self::assertSame('warning: Menus: 0 menu item(s) created, 6 already on the site, 2 not imported.', self::texts($second['messages'])[0]);
    }

    public function testExistingItemsAreMappedByMenuAndPathAndConflictingAliasesRenamed(): void
    {
        $site = new MemoryMenuStore();
        $site->menus['mainmenu'] = ['title' => 'My menu', 'description' => 'mine'];
        // The site's own Blog (same menu, path and language: used as it is) and a first-level
        // "home" of another menu (the alias is taken at that level).
        $site->addItem(7, 'mainmenu', 1, 'blog', ['title' => 'My Blog', 'link' => 'index.php?option=com_content&view=category&id=2']);
        $site->addItem(8, 'other', 1, 'home');

        $result = (new MenuImport())->import(MenuImport::parse(self::archive()), $site);

        self::assertSame(['title' => 'My menu', 'description' => 'mine'], $site->menus['mainmenu'], 'An existing menu stays as it is.');
        self::assertSame(['footer'], $result['menus_created']);
        self::assertSame(7, $result['ids'][102]);
        self::assertSame('My Blog', $site->items[7]['title'], 'Matched items are not changed.');
        $archiveItem = $site->items[$result['ids'][105]];
        self::assertSame([7, 'blog/archive'], [$archiveItem['parent_id'], $archiveItem['path']], 'Children of a matched item go below it.');
        $home = $site->items[$result['ids'][101]];
        self::assertSame(['mainmenu', 'home-2', 'home-2'], [$home['menutype'], $home['alias'], $home['path']]);
        self::assertSame((string) 7, $site->items[$result['ids'][103]]['params']['aliasoptions']);

        // Imported again: the renamed item is found by its alias with "-2", nothing is added.
        $count = \count($site->items);
        $again = (new MenuImport())->import(MenuImport::parse(self::archive()), $site);
        self::assertCount($count, $site->items);
        self::assertSame($result['ids'], $again['ids']);
    }

    public function testItemsThatJoomlaRefusesAreReportedWithTheirChildren(): void
    {
        $site = new MemoryMenuStore();
        $site->failAliases = ['blog'];

        $result = (new MenuImport())->import(MenuImport::parse(self::archive()), $site);

        self::assertArrayNotHasKey(102, $result['ids']);
        self::assertArrayNotHasKey(105, $result['ids']);
        self::assertSame(['aliasoptions' => '', 'alias_redirect' => '0'], $site->items[$result['ids'][103]]['params'], 'An alias of an item that was not imported has no target.');
        $texts = self::texts($result['messages']);
        self::assertContains('warning: Menu item mainmenu/blog was not imported: the menu item could not be stored (Joomla refused it).', $texts);
        self::assertContains('warning: Menu item mainmenu/blog/archive was not imported: its parent item was not imported.', $texts);
        self::assertContains('warning: Menu item mainmenu/news is an alias of an item that was not imported: choose its target in the menu manager.', $texts);
    }

    public function testParseIgnoresUnknownValuesAndKeepsTheParentOrder(): void
    {
        $parsed = MenuImport::parse([
            'menus' => ['main' => ['title' => "Main\x00 Menu", 'description' => null]],
            'items' => [['id' => 5, 'menutype' => 'main', 'parent' => 0, 'title' => '', 'alias' => 'x', 'type' => 'url', 'link' => 'https://example.com', 'component' => '../evil', 'language' => 'evil', 'published' => -2, 'browserNav' => 7, 'access' => -1]],
        ]);

        self::assertSame(['main' => ['title' => 'Main Menu', 'description' => '']], $parsed['menus']);
        self::assertSame(['id' => 5, 'menutype' => 'main', 'parent' => 0, 'title' => 'x', 'alias' => 'x', 'path' => 'x', 'type' => 'url', 'link' => 'https://example.com', 'component' => '', 'language' => '*', 'published' => 0, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []], $parsed['items'][0]);
        self::assertSame(['menus' => [], 'items' => []], MenuImport::parse(null));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidMenus(): array
    {
        $item = ['id' => 5, 'menutype' => 'main', 'parent' => 0, 'alias' => 'x', 'type' => 'url'];
        $menus = ['main' => ['title' => 'Main']];

        return [
            'not a map' => ['text'],
            'menus not a map' => [['menus' => 'x']],
            'menu type with a quote' => [['menus' => ["main'" => ['title' => 'x']]]],
            'menu type too long' => [['menus' => [str_repeat('m', 25) => ['title' => 'x']]]],
            'item of an unknown menu' => [['menus' => $menus, 'items' => [['menutype' => 'other'] + $item]]],
            'item without an id' => [['menus' => $menus, 'items' => [['id' => null] + $item]]],
            'same id twice' => [['menus' => $menus, 'items' => [$item, $item]]],
            'unknown type' => [['menus' => $menus, 'items' => [['type' => 'php'] + $item]]],
            'alias with a slash' => [['menus' => $menus, 'items' => [['alias' => '../x'] + $item]]],
            'child before its parent' => [['menus' => $menus, 'items' => [['parent' => 6] + $item, ['id' => 6] + $item]]],
            'params not a map' => [['menus' => $menus, 'items' => [['params' => 'x'] + $item]]],
        ];
    }

    /**
     * @dataProvider invalidMenus
     */
    public function testInvalidMenusAreAnInvalidArchive(mixed $data): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Invalid export file.');

        MenuImport::parse($data);
    }

    public function testAssignmentsFollowTheImportedItemsOrTheSiteItemsWithTheSamePath(): void
    {
        $site = new MemoryMenuStore();
        $site->addItem(7, 'mainmenu', 1, 'blog');
        $site->addItem(8, 'mainmenu', 7, 'archive');
        $site->addItem(9, 'other', 1, 'contact', ['language' => 'en-GB']);
        $site->addItem(10, 'other2', 1, 'contact', ['language' => 'fr-FR']);
        $site->addItem(11, 'other3', 1, 'team');
        $site->addItem(12, 'other4', 1, 'team');

        $entries = AssignmentImport::entries([
            'menu' => [
                ['id' => 102, 'menutype' => 'mainmenu', 'path' => 'imported', 'language' => '*'],
                ['id' => 500, 'menutype' => 'mainmenu', 'path' => '/blog/archive/', 'language' => '*'],
                ['id' => 501, 'menutype' => 'mainmenu', 'path' => 'missing', 'language' => '*'],
                ['id' => 502, 'menutype' => 'nomenu', 'path' => 'blog', 'language' => '*'],
                'invalid',
                ['id' => 503, 'menutype' => 'mainmenu'],
            ],
            // Archives of older versions: routes only, found in every menu.
            'page' => [['contact' => 1, 'team' => 1, 'old' => 0, '' => 1]],
        ]);
        self::assertCount(6, $entries);

        $result = (new AssignmentImport())->import(['30' => $entries, '31' => AssignmentImport::entries(['menu' => [['menutype' => 'mainmenu', 'path' => 'blog']]])], [102 => 11], $site);

        self::assertSame([7 => 31, 8 => 30, 9 => 0, 10 => 0, 11 => 30, 12 => 0], array_map(static fn (array $item): int => $item['template_style_id'], $site->items));
        self::assertSame(3, $result['assigned']);
        self::assertSame(4, $result['unmatched']);
        self::assertSame([
            'warning: Assignments: 3 menu item(s) assigned, 4 not found on this site.',
            'warning: Assignment of menu item mainmenu/missing was not imported: the site has no such menu item.',
            'warning: Assignment of menu item nomenu/blog was not imported: the site has no such menu item.',
            'warning: Assignment of menu item contact was not imported: more than one menu item of the site has that path.',
            'warning: Assignment of menu item team was not imported: more than one menu item of the site has that path.',
        ], self::texts($result['messages']));
    }

    public function testAssignmentsWithoutMenuItems(): void
    {
        self::assertSame([], AssignmentImport::entries(null));
        self::assertSame([], AssignmentImport::entries(['menu' => 'x', 'page' => 'y']));
        self::assertSame(['assigned' => 0, 'unmatched' => 0, 'messages' => []], (new AssignmentImport())->import([], [], new MemoryMenuStore()));
    }
}
