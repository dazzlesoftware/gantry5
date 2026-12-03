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
 * Imports the Joomla menus of an archive (joomla/menus.yaml, written by the Joomla Exporter):
 *
 *   menus:  {<menutype>: {title, description}}
 *   items:  [{id, menutype, parent (id of the parent item, 0: first level), title, alias, path,
 *             type, link, component, language, published, access, browserNav, home, img, note,
 *             params}, ...]   parents before their children, in menu order
 *
 * - Missing menu types are created; existing ones are kept as they are.
 * - An item that the site already has is used as it is (not changed): the item of the same menu
 *   with the same path and language, else the item of the same menu under the same parent with
 *   the same language and alias (or the alias with "-<n>" that an earlier import gave it, with
 *   the same type and link). Importing the same archive again creates nothing.
 * - Other items are created as the last child of their (imported or matched) parent, so the
 *   order of the archive is kept. The ids of the archive are never used: every item gets a new
 *   id, and the result maps archive ids to site ids. An alias that the site already uses under
 *   the same parent gets "-2", "-3", ...; an alias item ("Menu Item Alias") points to the site id
 *   of its target.
 * - Items of a component that the site does not have, and the children of items that are not
 *   imported, are left out and reported. Items are never the home page of the site (Joomla has
 *   one per language); an access level that the site does not have becomes Public (1).
 *
 * The links of component items keep the ids of the archive (articles, categories, ...): they
 * are reported, as the site may have other content with those ids.
 *
 * @package Genesis\Component\Outline
 */
class MenuImport
{
    public const TYPES = ['component', 'url', 'alias', 'separator', 'heading'];

    /** Most report lines about single items. */
    public const MAX_MESSAGES = 100;

    /** @var list<array{type: string, text: string}> */
    protected array $messages = [];
    protected int $itemMessages = 0;

    /**
     * Checks and normalizes the parsed joomla/menus.yaml of an archive (nothing is written):
     * a 400 error for anything that is not a list of menus and menu items.
     *
     * @return array{menus: array<string, array{title: string, description: string}>, items: list<array{id: int, menutype: string, parent: int, title: string, alias: string, path: string, type: string, link: string, component: string, language: string, published: int, access: int, browserNav: int, home: int, img: string, note: string, params: array<string, mixed>}>}
     */
    public static function parse(mixed $data): array
    {
        $invalid = static fn (): \RuntimeException => new \RuntimeException('Invalid export file.', 400);
        if ($data === null) {
            return ['menus' => [], 'items' => []];
        }
        if (!\is_array($data) || !\is_array($data['menus'] ?? []) || !\is_array($data['items'] ?? [])) {
            throw $invalid();
        }

        $menus = [];
        foreach ($data['menus'] ?? [] as $menutype => $menu) {
            $menutype = (string) $menutype;
            if (!static::isMenuType($menutype) || !\is_array($menu)) {
                throw $invalid();
            }
            $menus[$menutype] = [
                'title' => static::text($menu['title'] ?? null, $menutype, 48),
                'description' => static::text($menu['description'] ?? null, '', 255),
            ];
        }

        $items = [];
        $ids = [];
        foreach (array_values($data['items'] ?? []) as $item) {
            if (!\is_array($item)) {
                throw $invalid();
            }
            $id = $item['id'] ?? null;
            $parent = $item['parent'] ?? 0;
            $menutype = $item['menutype'] ?? null;
            $type = $item['type'] ?? null;
            $alias = $item['alias'] ?? null;
            if (!\is_int($id) || $id <= 0 || isset($ids[$id]) || !\is_int($parent) || $parent < 0
                || !\is_string($menutype) || !isset($menus[$menutype])
                || !\in_array($type, static::TYPES, true)
                || !\is_string($alias) || !\preg_match('/^[^\/\x00-\x1f\\\\]{1,400}$/uD', $alias)
                || ($parent !== 0 && !isset($ids[$parent]))
                || !\is_array($item['params'] ?? [])
            ) {
                // Parents come before their children: an unknown parent is an invalid file.
                throw $invalid();
            }
            $ids[$id] = true;

            $items[] = [
                'id' => $id,
                'menutype' => $menutype,
                'parent' => $parent,
                'title' => static::text($item['title'] ?? null, $alias, 255),
                'alias' => $alias,
                'path' => \is_string($item['path'] ?? null) ? $item['path'] : $alias,
                'type' => $type,
                'link' => static::text($item['link'] ?? null, '', 1024),
                'component' => \is_string($item['component'] ?? null) && \preg_match('/^com_[a-z0-9_]+$/D', $item['component']) ? $item['component'] : '',
                'language' => \is_string($item['language'] ?? null) && \preg_match('/^(\*|[a-z]{2,3}-[A-Z]{2})$/D', $item['language']) ? $item['language'] : '*',
                'published' => (int) \in_array($item['published'] ?? 1, [1, '1', true], true),
                'access' => \max(1, (int) ($item['access'] ?? 1)),
                'browserNav' => \in_array((int) ($item['browserNav'] ?? 0), [0, 1, 2], true) ? (int) ($item['browserNav'] ?? 0) : 0,
                'home' => (int) !empty($item['home']),
                'img' => static::text($item['img'] ?? null, '', 255),
                'note' => static::text($item['note'] ?? null, '', 255),
                'params' => (array) ($item['params'] ?? []),
            ];
        }

        return ['menus' => $menus, 'items' => $items];
    }

    /**
     * Imports parsed menus (parse()).
     *
     * @param array{menus: array<string, array{title: string, description: string}>, items: list<array<string, mixed>>} $data
     * @return array{ids: array<int, int>, menus_created: list<string>, created: int, matched: int, skipped: int, messages: list<array{type: string, text: string}>}
     *         ids: archive item id => site item id (created and matched items)
     */
    public function import(array $data, MenuImportStore $store): array
    {
        $this->messages = [];
        $this->itemMessages = 0;

        $menusCreated = [];
        foreach ($data['menus'] as $menutype => $menu) {
            if (!$store->menuTypeExists((string) $menutype)) {
                $store->createMenuType((string) $menutype, $menu['title'], $menu['description']);
                $menusCreated[] = (string) $menutype;
            }
        }

        $root = $store->rootId();
        /** @var array<int, int> $ids archive id => site id */
        $ids = [];
        /** @var array<int, string> $paths site id => path */
        $paths = [];
        $existing = [];
        $created = $matched = $skipped = 0;
        $aliasItems = [];
        $componentIds = [];

        foreach ($data['items'] as $item) {
            $menutype = $item['menutype'];
            $label = "{$menutype}/{$item['path']}";

            if ($item['parent'] !== 0 && !isset($ids[$item['parent']])) {
                $skipped++;
                $this->itemMessage('warning', "Menu item {$label} was not imported: its parent item was not imported.");
                continue;
            }
            $parentId = $item['parent'] === 0 ? $root : $ids[$item['parent']];

            $existing[$menutype] ??= $store->items($menutype);
            $match = $this->match($item, $parentId, $existing[$menutype]);
            if ($match !== null) {
                $ids[$item['id']] = $match['id'];
                $paths[$match['id']] = $match['path'];
                $matched++;
                continue;
            }

            $componentId = 0;
            if ($item['type'] === 'component') {
                $component = $item['component'] !== '' ? $item['component'] : static::linkOption($item['link']);
                $componentId = $component !== '' ? ($componentIds[$component] ??= $store->componentId($component)) : null;
                if (!$componentId) {
                    $skipped++;
                    $this->itemMessage('warning', "Menu item {$label} was not imported: the site does not have the component " . ($component !== '' ? $component : '(none)') . '.');
                    continue;
                }
            }

            $alias = $item['alias'];
            for ($n = 2; $store->aliasTaken($parentId, $alias, $item['language']); $n++) {
                $alias = "{$item['alias']}-{$n}";
            }
            if ($alias !== $item['alias']) {
                $this->itemMessage('info', "Menu item {$label}: the alias {$item['alias']} is already used at that level, the item was imported as {$alias}.");
            }

            $access = $item['access'];
            if (!$store->accessLevelExists($access)) {
                $this->itemMessage('info', "Menu item {$label}: the site does not have the access level {$access}, the item is Public.");
                $access = 1;
            }
            if ($item['home']) {
                $this->itemMessage('info', "Menu item {$label} was the home page of the exported site; it is imported as a normal item.");
            }

            try {
                $stored = $store->createItem([
                    'menutype' => $menutype,
                    'parent_id' => $parentId,
                    'title' => $item['title'],
                    'alias' => $alias,
                    'type' => $item['type'],
                    'link' => $item['link'],
                    'component_id' => (int) $componentId,
                    'language' => $item['language'],
                    'published' => $item['published'],
                    'access' => $access,
                    'browserNav' => $item['browserNav'],
                    'img' => $item['img'],
                    'note' => $item['note'],
                    'params' => $item['params'],
                ]);
            } catch (\RuntimeException $e) {
                $skipped++;
                $this->itemMessage('warning', "Menu item {$label} was not imported: " . $e->getMessage());
                continue;
            }

            $ids[$item['id']] = $stored['id'];
            $paths[$stored['id']] = $stored['path'];
            $existing[$menutype][] = ['id' => $stored['id'], 'menutype' => $menutype, 'parent_id' => $parentId, 'path' => $stored['path'], 'alias' => $alias, 'language' => $item['language'], 'type' => $item['type'], 'link' => $item['link']];
            $created++;

            if ($item['type'] === 'alias') {
                $aliasItems[$stored['id']] = $item;
            }
            if ($item['type'] === 'component' && \preg_match('/[?&]id=\d/', $item['link'])) {
                $this->itemMessage('info', "Menu item {$label} links to {$item['link']}: the id is the one of the exported site.");
            }
        }

        // Alias items point to the site id of their target.
        foreach ($aliasItems as $siteId => $item) {
            $params = $item['params'];
            $target = (int) ($params['aliasoptions'] ?? 0);
            if ($target > 0 && isset($ids[$target])) {
                $params['aliasoptions'] = (string) $ids[$target];
            } else {
                $params['aliasoptions'] = '';
                $this->itemMessage('warning', "Menu item {$item['menutype']}/{$item['path']} is an alias of an item that was not imported: choose its target in the menu manager.");
            }
            $store->updateParams($siteId, $params);
        }

        $summary = sprintf('Menus: %d menu item(s) created, %d already on the site, %d not imported.', $created, $matched, $skipped);
        if ($menusCreated) {
            $summary .= ' New menus: ' . \implode(', ', $menusCreated) . '.';
        }
        array_unshift($this->messages, ['type' => $skipped ? 'warning' : 'info', 'text' => $summary]);

        return [
            'ids' => $ids,
            'menus_created' => $menusCreated,
            'created' => $created,
            'matched' => $matched,
            'skipped' => $skipped,
            'messages' => $this->messages,
        ];
    }

    /**
     * The site item of an archive item (see the class description), or null.
     *
     * @param array<string, mixed> $item
     * @param list<array{id: int, menutype: string, parent_id: int, path: string, alias: string, language: string, type: string, link: string}> $siteItems
     * @return array{id: int, menutype: string, parent_id: int, path: string, alias: string, language: string, type: string, link: string}|null
     */
    protected function match(array $item, int $parentId, array $siteItems): ?array
    {
        foreach ($siteItems as $site) {
            if ($site['path'] === $item['path'] && $site['language'] === $item['language'] && $site['parent_id'] === $parentId) {
                return $site;
            }
        }

        $pattern = '/^' . preg_quote((string) $item['alias'], '/') . '(-\d+)?$/D';
        foreach ($siteItems as $site) {
            if ($site['parent_id'] !== $parentId || $site['language'] !== $item['language']) {
                continue;
            }
            if ($site['alias'] === $item['alias']
                || (\preg_match($pattern, $site['alias']) && $site['type'] === $item['type'] && $site['link'] === $item['link'])
            ) {
                return $site;
            }
        }

        return null;
    }

    protected function itemMessage(string $type, string $text): void
    {
        if (++$this->itemMessages <= static::MAX_MESSAGES) {
            $this->messages[] = ['type' => $type, 'text' => $text];
        } elseif ($this->itemMessages === static::MAX_MESSAGES + 1) {
            $this->messages[] = ['type' => 'info', 'text' => 'More menu items have messages; only the first ' . static::MAX_MESSAGES . ' are listed.'];
        }
    }

    /** The component of an index.php?option=com_... link. */
    protected static function linkOption(string $link): string
    {
        return \preg_match('/[?&]option=(com_[a-z0-9_]+)/', $link, $m) ? $m[1] : '';
    }

    /** Joomla menu types: at most 24 characters, no quotes, spaces or other special characters. */
    public static function isMenuType(string $menutype): bool
    {
        return (bool) \preg_match('/^[A-Za-z0-9_-]{1,24}$/D', $menutype);
    }

    protected static function text(mixed $value, string $default, int $max): string
    {
        $text = \is_string($value) || \is_int($value) ? \trim((string) \preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', (string) $value)) : '';
        if ($text === '') {
            $text = $default;
        }

        return \function_exists('mb_substr') ? mb_substr($text, 0, $max) : \substr($text, 0, $max);
    }
}
