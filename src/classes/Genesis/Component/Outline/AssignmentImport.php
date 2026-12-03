<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Outline;

/**
 * Imports the Joomla assignments of an archive: the menu items that use the template style of an
 * outline (outlines/<outline>/assignments.yaml of the Joomla Exporter):
 *
 *   menu:
 *     - {id: 101, menutype: mainmenu, path: blog, alias: blog, language: '*', link: 'index.php?...', title: Blog}
 *
 * The archives of older versions have the routes only (page: [{<route>: 1}]): those are found by
 * path in every menu.
 *
 * A menu item of the archive is the site item that the menu import mapped its id to, else the
 * item of the same menu with the same path and language (or the only item of that menu with that
 * path), else (no menu given) the only item of the site with that path. Menu items that cannot
 * be found, or that match more than one item, are reported and left out; the import never fails
 * because of them.
 *
 * @package Genesis\Component\Outline
 */
class AssignmentImport
{
    public const MAX_MESSAGES = 100;

    /**
     * The menu items of an assignments.yaml (parsed), as portable references.
     *
     * @return list<array{id: int, menutype: string, path: string, language: string}>
     */
    public static function entries(mixed $assignments): array
    {
        if (!\is_array($assignments)) {
            return [];
        }

        $entries = [];
        foreach ((array) ($assignments['menu'] ?? []) as $item) {
            if (!\is_array($item) || !\is_string($item['path'] ?? null) || $item['path'] === '') {
                continue;
            }
            $entries[] = [
                'id' => \is_int($item['id'] ?? null) ? $item['id'] : 0,
                'menutype' => \is_string($item['menutype'] ?? null) ? $item['menutype'] : '',
                'path' => \trim($item['path'], '/'),
                'language' => \is_string($item['language'] ?? null) ? $item['language'] : '',
            ];
        }

        // Older archives: page: [{route: 1}, ...].
        foreach ((array) ($assignments['page'] ?? []) as $group) {
            foreach ((array) $group as $route => $enabled) {
                if (\is_string($route) && \trim($route, '/') !== '' && $enabled) {
                    $entries[] = ['id' => 0, 'menutype' => '', 'path' => \trim($route, '/'), 'language' => ''];
                }
            }
        }

        return $entries;
    }

    /**
     * Assigns the menu items of each imported style.
     *
     * @param array<string, list<array{id: int, menutype: string, path: string, language: string}>> $assignments style id => entries()
     * @param array<int, int> $ids archive menu item id => site id (MenuImport)
     * @return array{assigned: int, unmatched: int, messages: list<array{type: string, text: string}>}
     */
    public function import(array $assignments, array $ids, MenuImportStore $store): array
    {
        $messages = [];
        $assigned = $unmatched = $listed = 0;
        $items = [];

        foreach ($assignments as $styleId => $entries) {
            foreach ($entries as $entry) {
                $label = ($entry['menutype'] !== '' ? $entry['menutype'] . '/' : '') . $entry['path'];
                $menutype = $entry['menutype'] !== '' ? $entry['menutype'] : null;
                $items[$menutype ?? ''] ??= $store->items($menutype);

                $site = $entry['id'] && isset($ids[$entry['id']]) ? $ids[$entry['id']] : $this->find($entry, $items[$menutype ?? '']);
                if (\is_string($site)) {
                    $unmatched++;
                    if (++$listed <= static::MAX_MESSAGES) {
                        $messages[] = ['type' => 'warning', 'text' => "Assignment of menu item {$label} was not imported: {$site}"];
                    }
                    continue;
                }

                $store->assignStyle($site, (int) $styleId);
                $assigned++;
            }
        }

        if ($listed > static::MAX_MESSAGES) {
            $messages[] = ['type' => 'info', 'text' => 'More assignments were not imported; only the first ' . static::MAX_MESSAGES . ' are listed.'];
        }

        if ($assigned || $unmatched) {
            array_unshift($messages, ['type' => $unmatched ? 'warning' : 'info', 'text' => sprintf('Assignments: %d menu item(s) assigned, %d not found on this site.', $assigned, $unmatched)]);
        }

        return ['assigned' => $assigned, 'unmatched' => $unmatched, 'messages' => $messages];
    }

    /**
     * The site id of an entry, or why there is none.
     *
     * @param array{id: int, menutype: string, path: string, language: string} $entry
     * @param list<array{id: int, menutype: string, parent_id: int, path: string, alias: string, language: string, type: string, link: string}> $items
     */
    protected function find(array $entry, array $items): int|string
    {
        $candidates = array_values(array_filter($items, static fn (array $item): bool => $item['path'] === $entry['path']));
        if ($entry['language'] !== '' && \count($candidates) > 1) {
            $candidates = array_values(array_filter($candidates, static fn (array $item): bool => $item['language'] === $entry['language']));
        }

        if (!$candidates) {
            return 'the site has no such menu item.';
        }
        if (\count($candidates) > 1) {
            return 'more than one menu item of the site has that path.';
        }

        return $candidates[0]['id'];
    }
}
