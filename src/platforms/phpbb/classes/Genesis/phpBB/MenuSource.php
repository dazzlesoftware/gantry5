<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\phpBB;

/**
 * The menu items a phpBB board offers to a Genesis menu (loadable without phpBB).
 *
 * phpBB has no page tree, but every board has the same set of pages a visitor navigates between: the board index
 * with its categories and forums, the FAQ, the search, the member list and the team page. Genesis\Framework\Menu
 * collects them from phpBB (already filtered by the visitor's permissions) and this class turns them into the
 * menu item tree of a Genesis menu:
 *
 *     index                       Board index
 *     index/forum-1               a category or forum at the top of the board
 *     index/forum-1/forum-2       a forum inside it
 *     faq, search, memberlist, team
 *
 * The item ids are paths, as on the other platforms: the Menu Manager keys its overrides (title, icon, ...)
 * and the ordering in the menu YAML by them.
 */
final class MenuSource
{
    /**
     * @param array{title: string, url: string} $index The board index.
     * @param list<array{forum_id: int, parent_id: int, forum_name: string, url: string}> $forums The forums the
     *        visitor may see, in board order (phpBB's left_id).
     * @param array<string, array{title: string, url: string}> $pages Other pages, by item id (faq, search, ...).
     * @param int $levels How many levels of forums below the board index (0: all).
     * @return array<string, array<string, mixed>> Item properties by item id, parents before their children.
     */
    public static function items(array $index, array $forums, array $pages, int $levels = 0): array
    {
        $items = [
            'index' => static::item('index', '', 1, $index['title'], $index['url']),
        ];

        $paths = [];
        foreach ($forums as $forum) {
            $id = (int) $forum['forum_id'];
            $parent = (int) $forum['parent_id'];
            if ($parent === 0) {
                $parentPath = 'index';
            } elseif (isset($paths[$parent])) {
                $parentPath = $paths[$parent];
            } else {
                // The parent is hidden from the visitor (or deeper than the levels shown): so is the forum.
                continue;
            }

            $path = $parentPath . '/forum-' . $id;
            $level = substr_count($path, '/') + 1;
            if ($levels > 0 && $level - 1 > $levels) {
                continue;
            }

            $paths[$id] = $path;
            $items[$path] = static::item($path, $parentPath, $level, (string) $forum['forum_name'], (string) $forum['url']);
        }

        foreach ($pages as $id => $page) {
            $items[$id] = static::item($id, '', 1, $page['title'], $page['url']);
        }

        return $items;
    }

    /**
     * The item of a forum: the deepest item shown on the way from the board index to the forum.
     *
     * @param array<string, array<string, mixed>> $items As returned by items().
     * @param list<array{forum_id: int, parent_id: int}> $forums All forums (not only those shown), in board order.
     * @param int $forumId
     * @return string|null
     */
    public static function forumItem(array $items, array $forums, int $forumId): ?string
    {
        $parents = [];
        foreach ($forums as $forum) {
            $parents[(int) $forum['forum_id']] = (int) $forum['parent_id'];
        }

        // Walk up to the top of the board, then down again to the deepest forum that has an item.
        $chain = [];
        $guard = 0;
        for ($id = $forumId; $id > 0 && isset($parents[$id]) && $guard < 100; $id = $parents[$id], $guard++) {
            array_unshift($chain, $id);
        }
        if (!$chain) {
            return null;
        }

        $found = null;
        $path = 'index';
        foreach ($chain as $id) {
            $path .= '/forum-' . $id;
            if (!isset($items[$path])) {
                break;
            }
            $found = $path;
        }

        return $found ?? 'index';
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(string $path, string $parent, int $level, string $title, string $url): array
    {
        $alias = ($pos = strrpos($path, '/')) === false ? $path : \substr($path, $pos + 1);

        return [
            'id' => $path,
            'parent_id' => $parent,
            'path' => $path,
            'alias' => $alias,
            'type' => 'link',
            'link' => $url,
            'level' => $level,
            'title' => $title,
        ];
    }
}
