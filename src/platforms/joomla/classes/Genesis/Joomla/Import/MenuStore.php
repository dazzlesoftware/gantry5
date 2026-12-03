<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Import;

use Genesis\Component\Outline\MenuImportStore;
use Genesis\Joomla\CacheHelper;
use Joomla\CMS\Factory;
use Joomla\Filesystem\Folder;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Table\Menu as MenuTable;
use Joomla\CMS\Table\MenuType as MenuTypeTable;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The site menus of Joomla for the outline import (MenuImport, AssignmentImport): menu types and
 * menu items are created with the Joomla Table API (nested set, paths, alias rules, assets of
 * the menu types), as the menu manager creates them.
 *
 * @package Genesis\Joomla\Import
 */
class MenuStore implements MenuImportStore
{
    protected DatabaseInterface $db;
    protected ?int $root = null;

    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    public function rootId(): int
    {
        return $this->root ??= (int) (new MenuTable($this->db))->getRootId();
    }

    public function menuTypeExists(string $menutype): bool
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__menu_types'))
            ->where($this->db->quoteName('menutype') . ' = :menutype')
            ->bind(':menutype', $menutype);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }

    public function createMenuType(string $menutype, string $title, string $description): void
    {
        $table = new MenuTypeTable($this->db);
        $data = ['menutype' => $menutype, 'title' => $title, 'description' => $description, 'client_id' => 0];
        if (!$table->bind($data) || !$table->check() || !$table->store()) {
            throw new \RuntimeException("Unable to create the menu {$menutype}.", 500);
        }
    }

    public function items(?string $menutype = null): array
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['id', 'menutype', 'parent_id', 'path', 'alias', 'language', 'type', 'link']))
            ->from($this->db->quoteName('#__menu'))
            ->where($this->db->quoteName('client_id') . ' = 0')
            ->where($this->db->quoteName('parent_id') . ' > 0')
            ->where($this->db->quoteName('published') . ' >= 0')
            ->order($this->db->quoteName('lft'));
        if ($menutype !== null) {
            $query->where($this->db->quoteName('menutype') . ' = :menutype')->bind(':menutype', $menutype);
        }

        $items = [];
        foreach ($this->db->setQuery($query)->loadAssocList() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'menutype' => (string) $row['menutype'],
                'parent_id' => (int) $row['parent_id'],
                'path' => (string) $row['path'],
                'alias' => (string) $row['alias'],
                'language' => (string) $row['language'],
                'type' => (string) $row['type'],
                'link' => (string) $row['link'],
            ];
        }

        return $items;
    }

    public function aliasTaken(int $parentId, string $alias, string $language): bool
    {
        // The aliases a first-level item cannot have (Table\Menu::store()).
        if ($parentId === $this->rootId() && ($alias === 'component' || \in_array($alias, Folder::folders(JPATH_ROOT), true))) {
            return true;
        }

        // Also trashed items: Table\Menu::store() refuses their aliases too.
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('language'))
            ->from($this->db->quoteName('#__menu'))
            ->where($this->db->quoteName('client_id') . ' = 0')
            ->where($this->db->quoteName('parent_id') . ' = :parent')
            ->where($this->db->quoteName('alias') . ' = :alias')
            ->bind(':parent', $parentId, ParameterType::INTEGER)
            ->bind(':alias', $alias);
        $languages = $this->db->setQuery($query)->loadColumn();

        if (!$languages) {
            return false;
        }
        if (!Multilanguage::isEnabled() || $language === '*') {
            return true;
        }

        return \in_array('*', $languages, true) || \in_array($language, $languages, true);
    }

    public function componentId(string $element): ?int
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('extension_id'))
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))
            ->where($this->db->quoteName('element') . ' = :element')
            ->where($this->db->quoteName('enabled') . ' = 1')
            ->bind(':element', $element);
        $id = (int) $this->db->setQuery($query)->loadResult();

        return $id > 0 ? $id : null;
    }

    public function accessLevelExists(int $access): bool
    {
        $query = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__viewlevels'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $access, ParameterType::INTEGER);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }

    public function createItem(array $data): array
    {
        $table = new MenuTable($this->db);
        $table->setLocation($data['parent_id'], 'last-child');

        $row = [
            'menutype' => $data['menutype'],
            'title' => $data['title'],
            'alias' => $data['alias'],
            'note' => $data['note'],
            'link' => $data['link'],
            'type' => $data['type'],
            'published' => $data['published'],
            'parent_id' => $data['parent_id'],
            'component_id' => $data['component_id'],
            'browserNav' => $data['browserNav'],
            'access' => $data['access'],
            'img' => $data['img'],
            'template_style_id' => 0,
            'params' => json_encode((object) $data['params']),
            'home' => 0,
            'language' => $data['language'],
            'client_id' => 0,
        ];

        if (!$table->bind($row) || !$table->check() || !$table->store()) {
            throw new \RuntimeException('the menu item could not be stored (Joomla refused it).', 500);
        }

        return ['id' => (int) $table->id, 'path' => (string) $table->path];
    }

    public function updateParams(int $id, array $params): void
    {
        $json = (string) json_encode((object) $params);
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName('#__menu'))
            ->set($this->db->quoteName('params') . ' = :params')
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':params', $json)
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    public function assignStyle(int $itemId, int $styleId): int
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('template_style_id'))
            ->from($this->db->quoteName('#__menu'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $itemId, ParameterType::INTEGER);
        $before = (int) $this->db->setQuery($query)->loadResult();

        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName('#__menu'))
            ->set($this->db->quoteName('template_style_id') . ' = :style')
            ->where($this->db->quoteName('id') . ' = :id')
            ->where($this->db->quoteName('client_id') . ' = 0')
            ->bind(':style', $styleId, ParameterType::INTEGER)
            ->bind(':id', $itemId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        return $before;
    }

    /** Cleans the menu and template caches after an import. */
    public function cleanCache(): void
    {
        CacheHelper::cleanMenu();
        CacheHelper::cleanTemplates();
    }
}
