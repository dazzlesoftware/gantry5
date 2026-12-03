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
 * The menus of the site that MenuImport and AssignmentImport read and write (on Joomla:
 * Genesis\Joomla\Import\MenuStore, through the Joomla Table API). Only site menus (client 0).
 *
 * @package Genesis\Component\Outline
 */
interface MenuImportStore
{
    /** The id of the root menu item (the parent of the first-level items). */
    public function rootId(): int;

    public function menuTypeExists(string $menutype): bool;

    public function createMenuType(string $menutype, string $title, string $description): void;

    /**
     * The menu items of a menu, or of every site menu (null), not trashed, parents first.
     *
     * @return list<array{id: int, menutype: string, parent_id: int, path: string, alias: string, language: string, type: string, link: string}>
     */
    public function items(?string $menutype = null): array;

    /**
     * Whether a new item with this alias under this parent would not be unique (the rules of the
     * menu item table; also the aliases a first-level item cannot have).
     */
    public function aliasTaken(int $parentId, string $alias, string $language): bool;

    /** The extension id of an installed and enabled component, or null. */
    public function componentId(string $element): ?int;

    /** Whether the viewing access level exists. */
    public function accessLevelExists(int $access): bool;

    /**
     * Creates a menu item as the last child of its parent.
     *
     * @param array{menutype: string, parent_id: int, title: string, alias: string, type: string, link: string, component_id: int, language: string, published: int, access: int, browserNav: int, img: string, note: string, params: array<string, mixed>} $data
     * @return array{id: int, path: string}
     * @throws \RuntimeException when the item cannot be stored
     */
    public function createItem(array $data): array;

    /**
     * Replaces the parameters of a menu item.
     *
     * @param array<string, mixed> $params
     */
    public function updateParams(int $id, array $params): void;

    /**
     * Assigns a menu item to a template style.
     *
     * @return int the style the item was assigned to before (0: the default style)
     */
    public function assignStyle(int $itemId, int $styleId): int;
}
