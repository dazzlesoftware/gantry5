<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Layout\Layout;
use Genesis\Framework\Services\ConfigServiceProvider;
use Genesis\Joomla\Category\Category;
use Genesis\Joomla\Category\CategoryFinder;
use Genesis\Joomla\Contact\ContactFinder;
use Genesis\Joomla\Content\Content;
use Genesis\Joomla\Content\ContentFinder;
use Genesis\Joomla\MenuItem\MenuItemFinder;
use Genesis\Joomla\Module\ModuleFinder;
use Genesis\Joomla\StyleHelper;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * @package Genesis\Framework
 */
class Exporter
{
    protected array $files = [];

    /**
     * @return array
     */
    public function all(): array
    {
        /** @var Theme $theme */
        $theme = Genesis::instance()['theme'];
        $details = $theme->details();

        $export = [
            'export' => [
                'genesis' => [
                    'version' => GENESIS_VERSION !== '@version@' ? GENESIS_VERSION : 'GIT',
                    'format' => 1
                ],
                'platform' => [
                    'name' => 'joomla',
                    'version' => JVERSION
                ],
                'theme' => [
                    'name' => $details->get('name'),
                    'title' => $details->get('details.name'),
                    'version' => $details->get('details.version'),
                    'date' => $details->get('details.date'),
                    'author' => $details->get('details.author'),
                    'copyright' => $details->get('details.copyright'),
                    'license' => $details->get('details.license'),
                    'updates' => $details->get('details.updates.server'),
                ]
            ],
            'outlines' => $this->outlines(),
            'positions' => $this->positions(),
            'menus' => $this->menus(),
            'content' => $this->articles(),
            'categories' => $this->categories(),
            'files' => $this->files
        ];

        $export['joomla']['mysql'] = $this->customSql($export);
        $export['archive']['joomla/mysql/custom.sql'] = $export['joomla']['mysql'];
        // The menus with the identities the import maps them by (Genesis\Component\Outline\MenuImport).
        $export['archive']['joomla/menus.yaml'] = Yaml::dump($this->joomlaMenus(), 10, 2);

        return $export;
    }

    /**
     * @return array
     */
    public function outlines(): array
    {
        $genesis = Genesis::instance();
        $styles = StyleHelper::loadStyles($genesis['theme.name']);

        $list = [
            'default' => ['title' => 'Default'],
            '_error' => ['title' => 'Error'],
            '_offline' => ['title' => 'Offline'],
            '_body_only' => ['title' => 'Body Only'],
        ];
        $inheritance = [];

        foreach ($styles as $style) {
            $name = $base = \strtolower(\trim(\preg_replace('|[^a-z\d_-]+|ui', '_', $style->title), '_'));
            $i = 1;
            while (isset($list[$name])) {
                $i++;
                $name = "{$base}-{$i}";
            };
            $inheritance[$style->id] = $name;
            $list[$name] = [
                'id' => (int) $style->id,
                'title' => $style->title,
                'home' => $style->home,
            ];
            if (!$style->home) {
                unset($list[$name]['home']);
            }
        }

        foreach ($list as $name => &$style) {
            $id = (string) ($style['id'] ?? $name);
            $config = ConfigServiceProvider::load($genesis, $id, false, false);

            // Update layout inheritance.
            $layout = Layout::instance($id);
            $layout->name = $name;
            foreach ($inheritance as $from => $to) {
                $layout->updateInheritance((string) $from, $to);
            }
            $style['preset'] = $layout->preset['name'];
            $config['index'] = $layout->buildIndex();
            $config['layout'] = $layout->export();

            // Update atom inheritance.
            $atoms = $config->get('page.head.atoms');
            if (\is_array($atoms)) {
                $atoms = new Atoms($atoms);
                foreach ($inheritance as $from => $to) {
                    $atoms->updateInheritance((string) $from, $to);
                }
                $config->set('page.head.atoms', $atoms->update()->toArray());
            }

            // Add assignments.
            if (\is_numeric($id)) {
                $assignments = $this->getOutlineAssignments($id);
                if ($assignments) {
                    $config->set('assignments', $assignments);
                }
            }

            $style['config'] = $config->toArray();
        }

        return $list;
    }

    /**
     * @param bool $all
     * @return array
     */
    public function positions(bool $all = true): array
    {
        $genesis = Genesis::instance();

        /** @var Outlines $outlines */
        $outlines = $genesis['outlines'];
        $positions = $outlines->positions();
        $positions['debug'] = 'Debug';

        $finder = new ModuleFinder();
        if (!$all) {
            $finder->particle();
        }
        /** @var array $modules */
        $modules = $finder->limit(0)->find()->export();
        $list = [];
        /** @var array $items */
        foreach ($modules as $position => &$items) {
            if (!isset($positions[$position])) {
                continue;
            }
            foreach ($items as &$item) {
                $method = 'module' . $item['options']['type'];
                if (method_exists($this, $method)) {
                    $item = $this->{$method}($item);
                }
            }
            unset($item);

            $list[$position] = [
                'title' => $positions[$position],
                'items' => $items,
            ];
        }

        return $list;
    }

    /**
     * @return array
     */
    public function menus(): array
    {
        $genesis = Genesis::instance();

        /** @var Menu $menu */
        $menu = $genesis['menu'];

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select('id, menutype, title, description')
            ->from('#__menu_types');
        $db->setQuery($query);

        /** @var array $menuList */
        $menuList = $db->loadObjectList('id');

        $list = [];
        foreach ($menuList as $menuItem) {
            $items = $menu->instance(['menu' => $menuItem->menutype])->items(false);

            array_walk(
                $items,
                static function (array &$item): void {
                    $item['id'] = (int) $item['id'];
                    if (\in_array($item['type'], ['component', 'alias'], true)) {
                        $item['type'] = "joomla.{$item['type']}";
                    }

                    unset($item['alias'], $item['path'], $item['parent_id'], $item['level']);
                }
            );

            $list[$menuItem->menutype] = [
                'id' => (int) $menuItem->id,
                'title' => $menuItem->title,
                'description' => $menuItem->description,
                'items' => $items
            ];
        }

        return $list;
    }

    /**
     * @return array
     */
    public function articles(): array
    {
        $finder = new ContentFinder();

        $articles = $finder->limit(0)->find();

        $list = [];
        /** @var Content $article */
        foreach ($articles as $article) {
            $exported = $article->toArray();

            // Convert images to use streams.
            $exported['introtext'] = $this->urlFilter($exported['introtext']);
            $exported['fulltext'] = $this->urlFilter($exported['fulltext']);

            $list[$article->id . '-' . $article->alias] = $exported;
        }

        return $list;
    }

    /**
     * @return array
     */
    public function categories(): array
    {
        $finder = new CategoryFinder();

        $categories = $finder->limit(0)->find();

        $list = [];
        /** @var Category $category */
        foreach ($categories as $category) {
            $list[$category->id] = $category->toArray();
        }

        return $list;
    }

    /**
     * @param array $details
     * @return string
     */
    public function customSql(array $details): string
    {
        //return str_replace('#__', 'jos_', $this->dumpInstallSql($details));
        return $this->dumpInstallSql($details);
    }

    /**
     * List all the rules available.
     *
     * @param string $configuration
     * @return array
     */
    public function getOutlineAssignments(int|string $configuration): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $style = (int) $configuration;

        // The menu items of the site that use the style, with the identities that the import
        // finds them by on another site (Genesis\Component\Outline\AssignmentImport).
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'menutype', 'path', 'alias', 'language', 'link', 'title']))
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('template_style_id') . ' = :style')
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('parent_id') . ' > 0')
            ->where($db->quoteName('published') . ' >= 0')
            ->order($db->quoteName('lft'))
            ->bind(':style', $style, ParameterType::INTEGER);

        $items = [];
        foreach ($db->setQuery($query)->loadAssocList() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'menutype' => (string) $row['menutype'],
                'path' => (string) $row['path'],
                'alias' => (string) $row['alias'],
                'language' => (string) $row['language'],
                'link' => (string) $row['link'],
                'title' => (string) $row['title'],
            ];
        }

        return $items ? ['menu' => $items] : [];
    }

    /**
     * The site menus and menu items as the Joomla import reads them (joomla/menus.yaml,
     * Genesis\Component\Outline\MenuImport): menu types, then the items (not trashed) in menu
     * order with the id of their parent, the component by name and the parameters decoded.
     *
     * @return array{menus: array<string, array{title: string, description: string}>, items: list<array<string, mixed>>}
     */
    public function joomlaMenus(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select($db->quoteName(['menutype', 'title', 'description']))
            ->from($db->quoteName('#__menu_types'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->order($db->quoteName('id'));

        $menus = [];
        foreach ($db->setQuery($query)->loadAssocList() as $row) {
            $menus[(string) $row['menutype']] = ['title' => (string) $row['title'], 'description' => (string) $row['description']];
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName(['m.id', 'm.menutype', 'm.parent_id', 'm.title', 'm.alias', 'm.path', 'm.type', 'm.link', 'm.language', 'm.published', 'm.access', 'm.browserNav', 'm.home', 'm.img', 'm.note', 'm.params', 'm.level']))
            ->select($db->quoteName('e.element', 'component'))
            ->from($db->quoteName('#__menu', 'm'))
            ->join('LEFT', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('m.component_id'))
            ->where($db->quoteName('m.client_id') . ' = 0')
            ->where($db->quoteName('m.parent_id') . ' > 0')
            ->where($db->quoteName('m.published') . ' >= 0')
            ->order($db->quoteName('m.lft'));

        $items = [];
        $ids = [];
        foreach ($db->setQuery($query)->loadAssocList() as $row) {
            $menutype = (string) $row['menutype'];
            $parent = (int) $row['level'] > 1 ? (int) $row['parent_id'] : 0;
            // Items of menus without a menu type, or below items that are left out.
            if (!isset($menus[$menutype]) || ($parent && !isset($ids[$parent]))) {
                continue;
            }
            $ids[(int) $row['id']] = true;

            $params = json_decode((string) $row['params'], true);
            $items[] = [
                'id' => (int) $row['id'],
                'menutype' => $menutype,
                'parent' => $parent,
                'title' => (string) $row['title'],
                'alias' => (string) $row['alias'],
                'path' => (string) $row['path'],
                'type' => (string) $row['type'],
                'link' => (string) $row['link'],
                'component' => (string) ($row['component'] ?? ''),
                'language' => (string) $row['language'],
                'published' => (int) $row['published'],
                'access' => (int) $row['access'],
                'browserNav' => (int) $row['browserNav'],
                'home' => (int) $row['home'],
                'img' => \trim((string) $row['img']),
                'note' => (string) $row['note'],
                'params' => \is_array($params) ? $params : [],
            ];
        }

        return ['menus' => $menus, 'items' => $items];
    }

    /**
     * Filter stream URLs from HTML.
     *
     * @param  string $html         HTML input to be filtered.
     * @return string               Returns modified HTML.
     */
    public function urlFilter(string $html): string
    {
        // Tokenize all PRE and CODE tags to avoid modifying any src|href|url in them
        $tokens = [];
        $temp = preg_replace_callback('#<(pre|code).*?>.*?</\\1>#is', static function(array $matches) use (&$tokens): string {
            $token = uniqid('__genesis_token', false);
            $tokens['#' . $token . '#'] = $matches[0];

            return $token;
        }, $html);

        $temp = preg_replace_callback('^(\s)(src|href)="(.*?)"^', [$this, 'linkHandler'], $temp);
        $temp = preg_replace_callback('^(\s)url\((.*?)\)^', [$this, 'urlHandler'], $temp);
        $temp = \preg_replace(array_keys($tokens), array_values($tokens), $temp); // restore tokens

        // Fall back to original input if ran into errors.
        return null !== $temp ? $temp : $html;
    }

    /**
     * @param string $url
     * @return string
     */
    public function url(string $url): string
    {
        // Only process local urls.
        if ($url === '' || $url[0] === '/' || $url[0] === '#') {
            return $url;
        }

        /** @var UniformResourceLocator $locator */
        $locator = Genesis::instance()['locator'];

        // Handle URIs.
        if (\strpos($url, '://')) {
            if ($locator->isStream($url)) {
                // File is a stream, include it to files list.
                list ($stream, $path) = explode('://', $url);
                $this->files[$stream][$path] = $url;
            }

            return $url;
        }

        // Try to convert local paths to streams.
        $paths = $locator->getPaths();

        $found = false;
        $stream = $path = '';
        /** @var array $prefixes */
        foreach ($paths as $stream => $prefixes) {
            /** @var array $paths */
            foreach ($prefixes as $prefix => $paths) {
                foreach ($paths as $path) {
                    if (\is_string($path) && \strpos($url, $path) === 0) {
                        $path = ($prefix ? "{$prefix}/" : '') . \substr($url, \strlen($path) + 1);
                        $found = true;
                        break 3;
                    }
                }
            }
        }

        if ($found) {
            $url = "{$stream}://{$path}";
            $this->files[$stream][$path] = $url;
        }

        return $url;
    }

    /**
     * @param array $matches
     * @return string
     * @internal
     */
    public function linkHandler(array $matches): string
    {
        $url = $this->url(\trim($matches[3]));

        return "{$matches[1]}{$matches[2]}=\"{$url}\"";
    }

    /**
     * @param array $matches
     * @return string
     * @internal
     */
    public function urlHandler(array $matches): string
    {
        $url = $this->url(\trim($matches[2], '"\''));

        return "{$matches[1]}url({$url})";
    }

    /**
     * @param array $data
     * @return array
     */
    protected function moduleMod_Custom(array $data): array
    {
        // Convert to particle...
        $data['type'] = 'particle';
        $data['joomla'] = $data['options'];
        $data['options'] = [
            'type' => 'custom',
            'attributes' => [
                'enabled' => $data['joomla']['published'],
                'html' => $this->urlFilter($data['joomla']['content']),
                'filter' => $data['joomla']['params']['prepare_content']
            ]
        ];

        unset($data['joomla']['content'], $data['joomla']['params']['prepare_content']);

        return $data;
    }

    /**
     * @param array $export
     * @return string
     */
    protected function dumpInstallSql(array $export): string
    {
        $theme = $export['export']['theme'];
        $themeName = $theme['name'];
        $themeTitle = $theme['title'];

        # Install Genesis package and theme.
        $out = <<<EOS
SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

# SQL generated for Joomla 3.10 and 4.x

SELECT @theme_name := '{$themeName}';
SELECT @theme_title := '{$themeTitle} Template';
SELECT @theme_server := '{$theme['updates']}';

TRUNCATE `#__menu`;
TRUNCATE `#__menu_types`;
TRUNCATE `#__categories`;
TRUNCATE `#__content`;
TRUNCATE `#__contact_details`;

EOS;

        $out .= $this->installSql;
        if ($theme['updates']) {
            $out .= $this->themeUpdateSql;
        }
        $out .= $this->dumpOutlinesSql($export, $themeTitle);
        $out .= $this->dumpMenusSql($export);
        $out .= $this->dumpModulesSql();
        $out .= $this->dumpContentSql();
        $out .= "\n";

        return $out;
    }

    protected string $installSql = <<<EOS

# Install Genesis package

INSERT INTO `#__extensions` (`package_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `protected`, `manifest_cache`, `params`, `custom_data`) VALUES
(0,'pkg_genesis','package','pkg_genesis','',0,1,1,0,'','{}','');

SELECT @package_id := LAST_INSERT_ID();

# Install Genesis extensions

INSERT INTO `#__extensions` (`package_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `protected`, `manifest_cache`, `params`, `custom_data`) VALUES
(@package_id,'plg_system_genesis','plugin','genesis','system',0,1,1,0,'','{}',''),
(@package_id,'plg_quickicon_genesis','plugin','genesis','quickicon',0,1,1,0,'','{}',''),
(@package_id,'plg_genesis_preset','plugin','preset','genesis',0,1,1,0,'','{\"preset\":\"presets\",\"reset\":\"reset-settings\"}',''),
(@package_id,'mod_genesis_particle','module','mod_genesis_particle','',0,1,0,0,'','{\"cache\":\"1\",\"cache_time\":\"900\",\"cachemode\":\"static\"}',''),
(@package_id,'genesis_core','file','genesis_core','',0,1,0,0,'','{}',''),
(@package_id,'com_genesis','component','com_genesis','',1,1,0,0,'','{}',''),
(@package_id,'Genesis Framework','library','genesis','',0,1,1,0,'','{}','');

# Install Genesis theme

INSERT INTO `#__extensions` (`package_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `protected`, `manifest_cache`, `params`, `custom_data`) VALUES
(0,@theme_name,'template',@theme_name,'',0,1,1,0,'','{}','');

SELECT @theme_id := LAST_INSERT_ID();

# Update sites

INSERT INTO `#__update_sites` (`name`, `type`, `location`, `enabled`,  `extra_query`) VALUES
('Genesis','extension','https://updates.dazzlecms.org/joomla/genesis/pkg_genesis.xml',1,'');
INSERT INTO `#__update_sites_extensions` (`update_site_id`, `extension_id`) VALUES (LAST_INSERT_ID(),@package_id);

INSERT INTO `#__update_sites` (`name`, `type`, `location`, `enabled`, `extra_query`) VALUES
('Genesis','collection','http://updates.dazzlecms.org/joomla/genesis/list.xml',1,'');
INSERT INTO `#__update_sites_extensions` (`update_site_id`, `extension_id`) VALUES (LAST_INSERT_ID(),@package_id);

EOS;

    protected string $themeUpdateSql = <<<EOS
# Update site for theme

INSERT INTO `#__update_sites` (`name`, `type`, `location`, `enabled`, `extra_query`) VALUES
(@theme_title,'extension',@theme_server,1,'');
INSERT INTO `#__update_sites_extensions` (`update_site_id`, `extension_id`) VALUES (LAST_INSERT_ID(),@theme_id);

EOS;

    protected function dumpOutlinesSql(array $export, string $themeTitle): string
    {
        $outlines = [];
        foreach ($export['outlines'] as $outline) {
            $id = isset($outline['id']) ? $outline['id'] : null;
            if (!$id) {
                continue;
            }

            $home = !empty($outline['home']) ? '1' : '0';
            $outlineTitle = $outline['title'];
            $outlinePreset = $outline['preset'];

            $outlines[] = "({$id},@theme_name,0,'{$home}','{$themeTitle} - {$outlineTitle}',0,'','{\"configuration\":\"{$id}\",\"preset\":\"{$outlinePreset}\"}')";
        }

        $out = '';
        if ($outlines) {
            $out .= "\n# Template styles\n\n";
            $out .= 'UPDATE `#__template_styles` SET `home` = 0 WHERE `client_id` = 0;' . "\n";
            $out .= 'INSERT INTO `#__template_styles` (`id`, `template`, `client_id`, `home`, `title`, `inheritable`, `parent`, `params`) VALUES';
            $out .= "\n" . \implode(",\n", $outlines) . ';';
        }

        return $out;
    }

    protected function dumpMenusSql(array $export): string
    {
        $menus = [];
        foreach ($export['menus'] as $menuType => $menu) {
            $id = isset($menu['id']) ? $menu['id'] : null;
            if (!$id) {
                continue;
            }

            $menuTitle = $menu['title'];
            $menuDescription = $menu['description'];

            $menus[] = "({$id},0,'{$menuType}','{$menuTitle}','{$menuDescription}',0)";
        }

        $out = '';
        if ($menus) {
            $out .= "\n\n# Menus\n\n";
            $out .= 'INSERT INTO `#__menu_types` (`id`, `asset_id`, `menutype`, `title`, `description`, `client_id`) VALUES';
            $out .= "\n" . \implode(",\n", $menus) . ';';
            $out .= "\n\n# Menu Items\n\n";

            $finder = new MenuItemFinder();

            $out .= $finder->limit(0)->find()->exportSql();
        }

        return $out;
    }

    protected function dumpModulesSql(): string
    {
        $finder = new ModuleFinder();

        return $finder->limit(0)->find()->exportSql();
    }

    protected function dumpContentSql(): string
    {
        $categories = new CategoryFinder();
        $content = new ContentFinder();
        $contacts = new ContactFinder();

        $out = "\n\n# Categories\n";
        $out .= $categories->limit(0)->find()->exportSql();
        $out .= "\n\n# Articles\n";
        $out .= $content->limit(0)->find()->exportSql();
        $out .= "\n\n# Contacts\n";
        $out .= $contacts->limit(0)->find()->exportSql();

        return $out;
    }
}
