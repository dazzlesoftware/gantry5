<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\phpBB;

use Genesis\phpBB\MenuSource;
use PHPUnit\Framework\TestCase;

require_once GENESIS_ROOT . '/src/platforms/phpbb/classes/Genesis/phpBB/MenuSource.php';

/**
 * phpBB: the menu items a board offers to a Genesis menu (src/platforms/phpbb, loadable without phpBB).
 *
 * Argon's phpBB layout had no Genesis menu and no offcanvas: phpBB has no page tree, and the phpBB Menu class
 * offered no items at all (a menu showed one placeholder "Home" link). The board's own pages are the items now.
 */
final class MenuSourceTest extends TestCase
{
    private const INDEX = ['title' => 'Board index', 'url' => '/index.php'];

    /** @return list<array{forum_id: int, parent_id: int, forum_name: string, url: string}> */
    private function forums(): array
    {
        // Board order (left_id): category 1 with forums 2 (and its subforum 3) and 4; category 5 with forum 6.
        return [
            ['forum_id' => 1, 'parent_id' => 0, 'forum_name' => 'Category &amp; news', 'url' => '/viewforum.php?f=1'],
            ['forum_id' => 2, 'parent_id' => 1, 'forum_name' => 'General', 'url' => '/viewforum.php?f=2'],
            ['forum_id' => 3, 'parent_id' => 2, 'forum_name' => 'Sub', 'url' => '/viewforum.php?f=3'],
            ['forum_id' => 4, 'parent_id' => 1, 'forum_name' => 'Help', 'url' => '/viewforum.php?f=4'],
            ['forum_id' => 5, 'parent_id' => 0, 'forum_name' => 'Staff', 'url' => '/viewforum.php?f=5'],
            ['forum_id' => 6, 'parent_id' => 5, 'forum_name' => 'Private', 'url' => '/viewforum.php?f=6'],
        ];
    }

    public function testTheBoardIndexHoldsTheForumTreeAndThePagesFollowIt(): void
    {
        $pages = [
            'faq' => ['title' => 'FAQ', 'url' => '/app.php/help/faq'],
            'search' => ['title' => 'Search', 'url' => '/search.php'],
        ];
        $items = MenuSource::items(self::INDEX, $this->forums(), $pages);

        self::assertSame(
            ['index', 'index/forum-1', 'index/forum-1/forum-2', 'index/forum-1/forum-2/forum-3', 'index/forum-1/forum-4', 'index/forum-5', 'index/forum-5/forum-6', 'faq', 'search'],
            array_keys($items),
            'parents come before their children, in board order, then the pages'
        );

        self::assertSame(['id' => 'index', 'parent_id' => '', 'path' => 'index', 'alias' => 'index', 'type' => 'link', 'link' => '/index.php', 'level' => 1, 'title' => 'Board index'], $items['index']);
        self::assertSame('index/forum-1', $items['index/forum-1/forum-2']['parent_id']);
        self::assertSame('forum-2', $items['index/forum-1/forum-2']['alias']);
        self::assertSame(3, $items['index/forum-1/forum-2']['level']);
        self::assertSame(4, $items['index/forum-1/forum-2/forum-3']['level']);
        // Forum names are kept as phpBB stores and prints them (HTML-escaped).
        self::assertSame('Category &amp; news', $items['index/forum-1']['title']);
        self::assertSame(['id' => 'faq', 'parent_id' => '', 'path' => 'faq', 'alias' => 'faq', 'type' => 'link', 'link' => '/app.php/help/faq', 'level' => 1, 'title' => 'FAQ'], $items['faq']);
    }

    public function testForumsBelowAHiddenForumAreHidden(): void
    {
        // The visitor may not see category 5: Genesis\Framework\Menu passes only the forums with f_list.
        $visible = array_values(array_filter($this->forums(), static fn (array $forum): bool => $forum['forum_id'] !== 5));
        $items = MenuSource::items(self::INDEX, $visible, []);

        self::assertArrayNotHasKey('index/forum-5', $items);
        self::assertArrayNotHasKey('index/forum-5/forum-6', $items);
        self::assertCount(5, $items);
    }

    public function testTheLevelsLimitHowDeepTheForumsGo(): void
    {
        $one = MenuSource::items(self::INDEX, $this->forums(), [], 1);
        self::assertSame(['index', 'index/forum-1', 'index/forum-5'], array_keys($one));

        $two = MenuSource::items(self::INDEX, $this->forums(), [], 2);
        self::assertArrayHasKey('index/forum-1/forum-2', $two);
        self::assertArrayNotHasKey('index/forum-1/forum-2/forum-3', $two);
    }

    public function testTheItemOfAForumIsTheDeepestItemOnItsWay(): void
    {
        $forums = $this->forums();

        $all = MenuSource::items(self::INDEX, $forums, []);
        self::assertSame('index/forum-1/forum-2/forum-3', MenuSource::forumItem($all, $forums, 3));
        self::assertSame('index/forum-5/forum-6', MenuSource::forumItem($all, $forums, 6));

        // Only categories shown: a topic of the subforum highlights its category.
        $one = MenuSource::items(self::INDEX, $forums, [], 1);
        self::assertSame('index/forum-1', MenuSource::forumItem($one, $forums, 3));

        // A forum the menu does not show at all: the board index.
        $hidden = MenuSource::items(self::INDEX, [], []);
        self::assertSame('index', MenuSource::forumItem($hidden, $forums, 6));

        // An unknown forum: no item.
        self::assertNull(MenuSource::forumItem($all, $forums, 99));
    }
}
