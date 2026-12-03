<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Config\Config;
use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Component\Genesis\GenesisTrait;
use Genesis\Component\Menu\AbstractMenu;
use Genesis\Component\Menu\Item;
use Genesis\phpBB\MenuSource;
use Genesis\phpBB\Runtime;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * Class Menu
 * @package Genesis\Framework
 *
 * The Genesis menus of a phpBB board. phpBB has no page tree or menu API, so the menu items come from the board
 * itself (Genesis\phpBB\MenuSource): the board index with the categories and forums the visitor may see, the
 * FAQ, the search, the member list and the team page, each only when phpBB itself would link it for the
 * visitor. The Menu Manager overrides their titles, icons, ordering, ... in the menu YAML like on the other
 * platforms, and adds particles; a menu of type "custom" has only the items built in the Menu Manager.
 *
 * The account links (login, registration, user control panel, notifications, private messages) and the quick
 * links stay in phpBB's own navigation bar (navbar_header.html of the style): they depend on the session and
 * on phpBB's JavaScript.
 */
class Menu extends AbstractMenu
{
    use GenesisTrait;

    /** @var array<string, array<string, mixed>>|null Items of the board (MenuSource::items()), once per request. */
    protected ?array $boardItems = null;

    /** @var list<array{forum_id: int, parent_id: int, forum_name: string, forum_type: int}>|null */
    protected ?array $forums = null;

    public function __construct()
    {
        $this->default = 'index';
        $this->active = null;
    }

    /**
     * @return array
     */
    public function getMenus(): array
    {
        static $list;

        if ($list === null) {
            $genesis = static::genesis();

            /** @var UniformResourceLocator $locator */
            $locator = $genesis['locator'];

            $finder = new ConfigFileFinder;

            $list = $finder->getFiles($locator->findResources('genesis-config://menu', false));

            // Always have main menu.
            $list += ['mainmenu' => 1];

            $list = array_keys($list);
            sort($list);
        }

        return $list;
    }

    /**
     * @return array
     */
    public function getMenuOptions(): array
    {
        $list = [];
        foreach ($this->getMenus() as $val) {
            $list[$val] = ucwords($val);
        }
        sort($list);

        return $list;
    }

    /**
     * @return string
     */
    public function getDefaultMenuName(): ?string
    {
        return 'mainmenu';
    }

    /**
     * @return bool
     */
    public function hasDefaultMenu(): bool
    {
        return true;
    }

    /**
     * @return string
     */
    public function getActiveMenuName(): ?string
    {
        return 'mainmenu';
    }

    /**
     * @return bool
     */
    public function hasActiveMenu(): bool
    {
        return true;
    }

    /**
     * The items depend on the visitor's permissions and on the page shown: never cached.
     *
     * @return string|null
     */
    public function getCacheId(): ?string
    {
        return null;
    }

    /**
     * The pages of the board the visitor may see (MenuSource::items()).
     *
     * @param int $levels Levels of forums below the board index (0: all, -1: none).
     * @return array<string, array<string, mixed>>
     */
    protected function getItemsFromPlatform(mixed $levels): array
    {
        if ($this->boardItems !== null) {
            return $this->boardItems;
        }

        /** @var \phpbb\language\language $language */
        $language = Runtime::service('language');
        /** @var \phpbb\auth\auth $auth */
        $auth = Runtime::service('auth');
        /** @var \phpbb\config\config $config */
        $config = Runtime::service('config');

        $forums = [];
        if ((int) $levels !== -1) {
            $visible = (array) $auth->acl_getf('f_list', true);
            foreach ($this->forums() as $forum) {
                if (isset($visible[$forum['forum_id']])) {
                    $forum['url'] = $this->link('viewforum', ['f' => $forum['forum_id']]);
                    $forums[] = $forum;
                }
            }
        }

        $pages = [];
        /** @var \phpbb\controller\helper $helper */
        $helper = Runtime::service('controller.helper');
        $pages['faq'] = ['title' => $language->lang('FAQ'), 'url' => $helper->route('phpbb_help_faq_controller')];
        // The conditions of S_DISPLAY_SEARCH, S_DISPLAY_MEMBERLIST and U_TEAM in phpBB's page_header().
        if ($config['load_search'] && $auth->acl_get('u_search') && $auth->acl_getf_global('f_search')) {
            $pages['search'] = ['title' => $language->lang('SEARCH'), 'url' => $this->link('search')];
        }
        if ($auth->acl_get('u_viewprofile')) {
            $pages['memberlist'] = ['title' => $language->lang('MEMBERLIST'), 'url' => $this->link('memberlist')];
            $pages['team'] = ['title' => $language->lang('THE_TEAM'), 'url' => $this->link('memberlist', ['mode' => 'team'])];
        }

        // L_INDEX of phpBB's page_header(): the board's own name for its index, else "Board index".
        $indexTitle = (string) ($config['board_index_text'] ?? '') !== '' ? (string) $config['board_index_text'] : $language->lang('FORUM_INDEX');
        $index = ['title' => $indexTitle, 'url' => $this->link('index')];

        return $this->boardItems = MenuSource::items($index, $forums, $pages, \max(0, (int) $levels));
    }

    /**
     * All forums of the board in board order (also those the visitor may not see: to find a forum's parents).
     *
     * @return list<array{forum_id: int, parent_id: int, forum_name: string, forum_type: int}>
     */
    protected function forums(): array
    {
        if ($this->forums === null) {
            /** @var \phpbb\db\driver\driver_interface $db */
            $db = Runtime::service('dbal.conn');
            $table = (string) Runtime::container()->getParameter('core.table_prefix') . 'forums';

            $this->forums = [];
            $result = $db->sql_query('SELECT forum_id, parent_id, forum_name, forum_type FROM ' . $table . ' ORDER BY left_id');
            while ($row = $db->sql_fetchrow($result)) {
                $this->forums[] = [
                    'forum_id' => (int) $row['forum_id'],
                    'parent_id' => (int) $row['parent_id'],
                    // Stored HTML-escaped, and printed as stored by phpBB and its Twig environment (no autoescape).
                    'forum_name' => (string) $row['forum_name'],
                    'forum_type' => (int) $row['forum_type'],
                ];
            }
            $db->sql_freeresult($result);
        }

        return $this->forums;
    }

    /**
     * URL of a page of the board, from the web root (the same from every page, also from app.php routes and the
     * ACP), with the session id when phpBB needs it in URLs.
     *
     * @param string $script
     * @param array<string, int|string> $params
     * @return string
     */
    protected function link(string $script, array $params = []): string
    {
        $url = Runtime::webRoot() . '/' . $script . '.' . Runtime::phpExt();

        return \function_exists('append_sid')
            ? (string) append_sid($url, $params ?: false)
            : $url . ($params ? '?' . http_build_query($params, '', '&amp;') : '');
    }

    /**
     * The item of the page shown (null: none, e.g. a user control panel page or the ACP).
     *
     * @param array<string, array<string, mixed>> $items
     * @return string|null
     */
    protected function activeItem(array $items): ?string
    {
        if (static::genesis()->admin()) {
            return null;
        }

        /** @var \phpbb\user $user */
        $user = Runtime::service('user');
        $page = (string) ($user->page['page_name'] ?? '');
        $query = (string) ($user->page['query_string'] ?? '');
        $script = \preg_replace('/\.' . preg_quote(Runtime::phpExt(), '/') . '$/', '', $page);

        switch ($script) {
            case 'index':
                return 'index';
            case 'viewforum':
            case 'viewtopic':
                // viewforum and viewtopic both set FORUM_ID (viewtopic.php?t=... has no f in the URL).
                /** @var \phpbb\template\template $template */
                $template = Runtime::service('template');
                $forumId = (int) $template->retrieve_var('FORUM_ID');

                return $forumId ? MenuSource::forumItem($items, $this->forums(), $forumId) : 'index';
            case 'search':
                return 'search';
            case 'memberlist':
                parse_str(html_entity_decode($query), $vars);

                return ($vars['mode'] ?? '') === 'team' ? 'team' : 'memberlist';
        }

        return \str_starts_with($page, 'app.' . Runtime::phpExt() . '/help/') ? 'faq' : null;
    }

    /**
     * @param string $path
     * @param array $menuItems
     * @return string
     */
    protected function calcBase(mixed $path, array $menuItems = []): string|int|null
    {
        $path = \trim((string) $path, '/');
        if ($path === '' || !isset($menuItems[$path])) {
            return $this->active ?: $this->default;
        }

        return $path;
    }

    /**
     * @param array $params
     * @param array $items Items of the menu YAML (overrides of the board items, particles).
     */
    public function getList(array $params, array $items): void
    {
        $start = (int) $params['startLevel'];
        $max = (int) $params['maxLevels'];
        $end = $max ? $start + $max - 1 : 0;

        // Forum levels below the board index (level 1), down to the last level shown (-1: none, 0: all).
        $board = $this->getItemsFromPlatform($end ? (($end - 1) ?: -1) : 0);
        $menuItems = $this->createMenuItems($board, $items);

        $this->active = $this->activeItem($board);
        $this->base = $this->calcBase($params['base'], $menuItems);
        if ($start > 1 && $this->base !== null) {
            $parts = explode('/', (string) $this->base);
            $this->root = \implode('/', \array_slice($parts, 0, $start - 1));
        }

        foreach ($menuItems as $name => $item) {
            $level = $item->level;
            if ($name === $this->root) {
                $this->add($item);
                continue;
            }
            if (($start && $start > $level)
                || ($end && $level > $end)
                || ($start > 1 && !\str_starts_with((string) $name, $this->root . '/'))
            ) {
                continue;
            }

            $this->add($item);
        }

        if ($items) {
            $this->addCustom($params, $items);
        }
    }

    /**
     * Menu items of the board items, with their overrides from the menu YAML, and of the particles of the menu
     * YAML (the same as Grav's Menu::createMenuItems()).
     *
     * @param array<string, array<string, mixed>> $board
     * @param array<string, array<string, mixed>> $items
     * @return array<string, Item>
     */
    protected function createMenuItems(array $board, array $items): array
    {
        $this->pathMap = new Config([]);

        $list = [];
        foreach ($board as $name => $properties) {
            if (isset($items[$name]) && \is_array($items[$name])) {
                $properties = array_replace($properties, $items[$name]);
                unset($items[$name]);
            }
            $list[$name] = $this->createMenuItem($properties);
        }

        foreach ($items as $name => $data) {
            // Only particles and modules exist in the menu YAML alone.
            if (!\is_array($data) || !isset($data['type']) || !\in_array($data['type'], ['module', 'particle'], true)) {
                continue;
            }

            $tree = explode('/', (string) $name);
            $data['id'] = (string) $name;
            $data['path'] = $data['path'] ?? (string) $name;
            $data['alias'] = end($tree);
            $data['level'] = \count($tree);
            array_pop($tree);
            $data['parent_id'] = \implode('/', $tree);
            $data['enabled'] = !isset($data['options']['particle']['enabled']) || !empty($data['options']['particle']['enabled']);

            $list[(string) $name] = $this->createMenuItem($data);
        }

        foreach ($list as $name => $item) {
            $this->pathMap->set(\preg_replace('|/|u', '/children/', (string) $name) . '/id', $item->id, '/');
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $properties
     * @return Item
     */
    protected function createMenuItem(array $properties): Item
    {
        if (\in_array($properties['type'] ?? 'link', ['module', 'particle', 'separator', 'heading'], true)) {
            $properties['link'] = null;
        }

        $item = new Item($this, $properties);
        $item->url($item->link);

        return $item;
    }
}
