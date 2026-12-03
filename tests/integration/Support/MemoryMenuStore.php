<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Component\Outline\MenuImportStore;

/**
 * The site menus of a Joomla site in memory, with the rules of the Joomla menu item table that the
 * import depends on (Genesis\Joomla\Import\MenuStore on a real site): root item 1, new items get
 * the next id and are the last child of their parent, path = parent path/alias, an alias is
 * unique under its parent (monolingual site: in any language), a first-level alias cannot be
 * "component" or a folder of the site ($folders).
 *
 * The state is public: menus (menutype => [title, description]), items (id => item), components
 * (element => extension id), accessLevels, failAliases (aliases whose store fails).
 */
class MemoryMenuStore implements MenuImportStore
{
    /** @var array<string, array{title: string, description: string}> */
    public array $menus = [];
    /** @var array<int, array{id: int, menutype: string, parent_id: int, path: string, alias: string, language: string, type: string, link: string, title: string, published: int, access: int, component_id: int, params: array<string, mixed>, template_style_id: int, ordering: int}> */
    public array $items = [];
    /** @var array<string, int> */
    public array $components = ['com_content' => 19, 'com_contact' => 8];
    /** @var list<int> */
    public array $accessLevels = [1, 2, 3, 5, 6];
    /** @var list<string> */
    public array $folders = ['images', 'media', 'administrator'];
    /** @var list<string> */
    public array $failAliases = [];
    public int $nextId = 101;
    public int $cacheCleaned = 0;

    public function rootId(): int
    {
        return 1;
    }

    public function menuTypeExists(string $menutype): bool
    {
        return isset($this->menus[$menutype]);
    }

    public function createMenuType(string $menutype, string $title, string $description): void
    {
        $this->menus[$menutype] = ['title' => $title, 'description' => $description];
    }

    public function items(?string $menutype = null): array
    {
        $items = [];
        foreach ($this->items as $item) {
            if ($menutype === null || $item['menutype'] === $menutype) {
                $items[] = array_intersect_key($item, array_flip(['id', 'menutype', 'parent_id', 'path', 'alias', 'language', 'type', 'link']));
            }
        }

        return $items;
    }

    public function aliasTaken(int $parentId, string $alias, string $language): bool
    {
        if ($parentId === 1 && ($alias === 'component' || \in_array($alias, $this->folders, true))) {
            return true;
        }
        foreach ($this->items as $item) {
            if ($item['parent_id'] === $parentId && $item['alias'] === $alias) {
                return true;
            }
        }

        return false;
    }

    public function componentId(string $element): ?int
    {
        return $this->components[$element] ?? null;
    }

    public function accessLevelExists(int $access): bool
    {
        return \in_array($access, $this->accessLevels, true);
    }

    public function createItem(array $data): array
    {
        if (\in_array($data['alias'], $this->failAliases, true) || $this->aliasTaken($data['parent_id'], $data['alias'], $data['language'])) {
            throw new \RuntimeException('the menu item could not be stored (Joomla refused it).', 500);
        }
        if ($data['parent_id'] !== 1 && !isset($this->items[$data['parent_id']])) {
            throw new \RuntimeException('no such parent.', 500);
        }

        $id = $this->nextId++;
        $path = $data['parent_id'] === 1 ? $data['alias'] : $this->items[$data['parent_id']]['path'] . '/' . $data['alias'];
        $this->items[$id] = [
            'id' => $id,
            'menutype' => $data['menutype'],
            'parent_id' => $data['parent_id'],
            'path' => $path,
            'alias' => $data['alias'],
            'language' => $data['language'],
            'type' => $data['type'],
            'link' => $data['link'],
            'title' => $data['title'],
            'published' => $data['published'],
            'access' => $data['access'],
            'component_id' => $data['component_id'],
            'params' => $data['params'],
            'template_style_id' => 0,
            'ordering' => \count(array_filter($this->items, static fn (array $item): bool => $item['parent_id'] === $data['parent_id'])),
        ];

        return ['id' => $id, 'path' => $path];
    }

    public function updateParams(int $id, array $params): void
    {
        $this->items[$id]['params'] = $params;
    }

    public function assignStyle(int $itemId, int $styleId): int
    {
        $before = $this->items[$itemId]['template_style_id'];
        $this->items[$itemId]['template_style_id'] = $styleId;

        return $before;
    }

    public function cleanCache(): void
    {
        $this->cacheCleaned++;
    }

    /**
     * Adds an existing item of the site.
     *
     * @param array<string, mixed> $item
     */
    public function addItem(int $id, string $menutype, int $parentId, string $alias, array $item = []): void
    {
        $this->menus[$menutype] ??= ['title' => $menutype, 'description' => ''];
        $path = $parentId === 1 ? $alias : $this->items[$parentId]['path'] . '/' . $alias;
        $this->items[$id] = $item + [
            'id' => $id, 'menutype' => $menutype, 'parent_id' => $parentId, 'path' => $path, 'alias' => $alias,
            'language' => '*', 'type' => 'component', 'link' => 'index.php?option=com_content&view=featured', 'title' => ucfirst($alias),
            'published' => 1, 'access' => 1, 'component_id' => 19, 'params' => [], 'template_style_id' => 0, 'ordering' => 0,
        ];
        $this->nextId = max($this->nextId, $id + 1);
    }
}
