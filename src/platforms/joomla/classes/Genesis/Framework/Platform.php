<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Admin\ThemeList;
use Genesis\Component\Config\Config;
use Genesis\Component\Content\Provider\ContentCacheInterface;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Filesystem\Folder;
use Genesis\Framework\Base\Platform as BasePlatform;
use Genesis\Joomla\Category\CategoryFinder;
use Genesis\Joomla\Content\Content;
use Genesis\Joomla\Content\ContentFinder;
use Genesis\Joomla\Content\Provider\ArticlesProvider;
use Genesis\Joomla\Content\Provider\GenesisComponentProvider;
use Genesis\Joomla\Content\Provider\JoomlaContentCache;
use Genesis\Joomla\EventDispatcher;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Editor\Editor;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Version;
use DazzleSoftware\Toolbox\DI\Container;

/**
 * The Platform Configuration class contains configuration information.
 *
 * @author Dazzle Software https://dazzlesoftware.org
 * @license MIT
 */

class Platform extends BasePlatform
{
    /** @var bool */
    public bool $no_base_layout = false;
    /** @var string */
    public string $module_wrapper;
    /** @var string */
    public string $component_wrapper;
    /** @var HtmlDocument|null */
    public ?HtmlDocument $document = null;

    /** @var string */
    protected string $name = 'joomla';
    /** @var array */
    protected array $features = ['modules' => true, 'fontawesome' => false, 'outline_export' => true, 'outline_import' => true, 'outline_import_menus' => true, 'outline_import_assignments' => true, 'outline_import_sql' => true];
    /** @var string */
    protected string $settings_key = 'return';
    /** @var array|null */
    protected ?array $modules = null;

    public function __construct(Container $container)
    {
        parent::__construct($container);

        $this->module_wrapper = '<div class="platform-content">%s</div>';

        // Joomla 5-only: always use modern container/component wrapper and enable fontawesome
        $this->features['fontawesome'] = true;
        $this->component_wrapper = '<div class="platform-content container"><div class="row"><div class="col">%s</div></div></div>';
    }

    /**
     * @return string
     */
    public function getVersion(): string
    {
        return JVERSION;
    }

    /**
     * @param string $html
     */
    public function setModuleWrapper(string $html): void
    {
        $this->module_wrapper = $html;
    }

    /**
     * @param string $html
     */
    public function setComponentWrapper(string $html): void
    {
        $this->component_wrapper = $html;
    }

    /**
     * @return BasePlatform
     * @throws \RuntimeException
     */
    public function init(): static
    {
        // Support linked sample data.
        $theme = isset($this->container['theme.name']) ? $this->container['theme.name'] : null;
        if ($theme && is_dir(JPATH_ROOT . "/media/genesis/themes/{$theme}/media-shared")) {
            $custom = JPATH_ROOT . "/media/genesis/themes/{$theme}/custom";
            if (!is_dir($custom)) {
                // First run -- copy configuration into a single location.
                $shared = JPATH_ROOT . "/media/genesis/themes/{$theme}/template-shared";
                $demo = JPATH_ROOT . "/media/genesis/themes/{$theme}/template-demo";

                try {
                    Folder::create($custom);
                } catch (\Exception $e) {
                    throw new \RuntimeException(sprintf("Failed to create folder '%s'.", $custom), 500, $e);
                }

                if (is_dir("{$shared}/custom/config")) {
                    Folder::copy("{$shared}/custom/config", "{$custom}/config");
                }
                if (is_dir("{$demo}/custom/config")) {
                    Folder::copy("{$demo}/custom/config", "{$custom}/config");
                }
            }
            array_unshift($this->items['streams']['genesis-theme']['prefixes'][''], "media/genesis/themes/{$theme}/template-shared");
            array_unshift($this->items['streams']['genesis-theme']['prefixes'][''], "media/genesis/themes/{$theme}/template-demo");
            array_unshift($this->items['streams']['genesis-theme']['prefixes'][''], "media/genesis/themes/{$theme}/custom");
        }

        return parent::init();
    }

    /**
     * @return string
     * @throws \RuntimeException
     */
    public function getCachePath(): string
    {
        $path = Factory::getApplication()->getConfig()->get('cache_path', JPATH_SITE . '/cache');
        if (!is_dir($path)) {
            throw new \RuntimeException('Joomla cache path does not exist!');
        }

        return $path . '/genesis';
    }

    /**
     * @return array
     */
    public function getThemesPaths(): array
    {
        return ['' => ['templates']];
    }

    /**
     * @return array
     */
    public function getMediaPaths(): array
    {
        $paths = ['images'];

        // Support linked sample data.
        $theme = isset($this->container['theme.name']) ? $this->container['theme.name'] : null;
        if ($theme && is_dir(JPATH_ROOT . "/media/genesis/themes/{$theme}/media-shared")) {
            array_unshift($paths, "media/genesis/themes/{$theme}/media-shared");
            array_unshift($paths, "media/genesis/themes/{$theme}/media-demo");
        }

        /** @var Config $global */
        $global = $this->container['global'];

        if ($global->get('use_media_folder', false)) {
            $paths[] = 'genesis-theme://images';
        } else {
            array_unshift($paths, 'genesis-theme://images');
        }

        return ['' => $paths];
    }

    /**
     * @return array
     */
    public function getEnginesPaths(): array
    {
        if (is_link(GENESIS_ROOT . '/media/genesis/engines')) {
            // Development environment.
            return ['' => ["media/genesis/engines/{$this->name}", 'media/genesis/engines/common']];
        }
        return ['' => ['media/genesis/engines']];
    }

    /**
     * @return array
     */
    public function getAssetsPaths(): array
    {
        if (is_link(GENESIS_ROOT . '/media/genesis/assets')) {
            // Development environment.
            return ['' => ['genesis-theme://', "media/genesis/assets/{$this->name}", 'media/genesis/assets/common']];
        }

        return ['' => ['genesis-theme://', 'media/genesis/assets']];
    }

    /**
     * Get preview url for individual theme.
     *
     * @param string $theme
     * @return string
     */
    public function getThemePreviewUrl(string $theme): ?string
    {
        return (string)(int) $theme === (string) $theme ? Uri::root(false) . 'index.php?templateStyle=' . $theme : null;
    }

    /**
     * Get administrator url for individual theme.
     *
     * @param string $theme
     * @return string
     */
    public function getThemeAdminUrl(string $theme): ?string
    {
        /** @var CMSApplication $application */
        $application = Factory::getApplication();
        $session = $application->getSession();
        $token = $session::getFormToken();

        return Route::_("index.php?option=com_genesis&view=configurations/default/layout&theme={$theme}&{$token}=1" , false);
    }

    /**
     * @param string $text
     * @return string
     */
    public function filter(string $text): string
    {
        PluginHelper::importPlugin('content');

        return HTMLHelper::_('content.prepare', $text, '', 'mod_custom.content');
    }

    /**
     * @param string $position
     * @return int
     */
    public function countModules(string $position): int
    {
        /** @var CMSApplication $application */
        $application = Factory::getApplication();
        $document = $application->getDocument();

        return ($document instanceof HtmlDocument) ? $document->countModules($position) : 0;
    }

    /**
     * @param string $position
     * @return array
     */
    public function getModules(string $position): array
    {
        // TODO:
        return [];
    }

    /**
     * @param string|object $id
     * @param array $attribs
     * @return string
     */
    public function displayModule(string|object $id, array $attribs = []): string
    {
        /** @var CMSApplication $application */
        $application = Factory::getApplication();

        $module = is_object($id) ? $id : $this->getModule($id);

        // Make sure that module really exists.
        if (!is_object($module)) {
            return '';
        }

        if (empty($module->contentRendered)) {
            $document = $application->getDocument();
            if (!$document instanceof HtmlDocument) {
                return '';
            }

            $renderer = $document->loadRenderer('module');

            $html = \trim($renderer->render($module, $attribs));
        } else {
            $html = \trim($module->content);
        }

        // Add frontend editing feature as it has only been defined for module positions.
        $user = $application->getIdentity();

        $frontEditing = ($application->isClient('site') && $application->get('frontediting', 1) && $user && !$user->guest);
        $menusEditing = ($application->get('frontediting', 1) == 2) && $user && $user->authorise('core.edit', 'com_menus');

        $isGenesis = \strpos($module->module, 'genesis') !== false;
        if (!$isGenesis && $frontEditing && $html && $user && $user->authorise('module.edit.frontend', 'com_modules.module.' . $module->id)) {
            $displayData = [
                'moduleHtml' => &$html,
                'module' => $module,
                'position' => isset($attribs['position']) ? $attribs['position'] : $module->position,
                'menusediting' => $menusEditing
            ];
            LayoutHelper::render('joomla.edit.frontediting_modules', $displayData);
        }

        if ($html && !$isGenesis) {
            /** @var Theme $theme */
            $theme = $this->container['theme'];
            $theme->joomla(true);
            return sprintf($this->module_wrapper, $html);
        }

        return $html;
    }

    /**
     * @param string $position
     * @param array $attribs
     * @return string
     */
    public function displayModules(string $position, array $attribs = []): string
    {
        /** @var CMSApplication $application */
        $application = Factory::getApplication();
        $document = $application->getDocument();
        if (!$document instanceof HtmlDocument) {
            return '';
        }

        $html = '';
        foreach (ModuleHelper::getModules($position) as $module) {
            $html .= $this->displayModule($module, $attribs);
        }

        return $html;
    }

    /**
     * @param array $params
     * @return string
     */
    public function displaySystemMessages(array $params = []): string
    {
        // We cannot use DocumentHtml renderer here as it fires too early to display any messages.
        return '<jdoc:include type="message" />';
    }

    /**
     * @param string|null $content
     * @param array $params
     * @return string
     */
    public function displayContent(?string $content, array $params = []): string
    {
        /** @var CMSApplication $application */
        $application = Factory::getApplication();
        $document = $application->getDocument();
        if (!$document instanceof HtmlDocument) {
            return $content ?? '';
        }

        $renderer = $document->loadRenderer('component');

        $html = \trim($renderer->render(null, $params, $content ?: $document->getBuffer('component')));

        $isGenesis = \strpos($application->input->getCmd('option'), 'genesis') !== false;

        if ($html && !$isGenesis) {
            /** @var Theme $theme */
            $theme = $this->container['theme'];
            $theme->joomla(true);
            return sprintf($this->component_wrapper, $html);
        }

        return $html;
    }

    /**
     * @param string $id
     * @return mixed|null
     */
    public function getModule(string $id): mixed
    {
        $modules = $this->getModuleList();
        return $id && isset($modules[$id]) ? $modules[$id] : null;
    }

    /**
     * @return array|null
     */
    protected function &getModuleList()
    {
        if ($this->modules === null) {
            $modules = ModuleHelper::getModuleList();

            $this->modules = [];
            foreach ($modules as $module) {
                $this->modules[$module->id] = $module;
            }
        }
        return $this->modules;
    }

    /**
     * @return array|false|null
     */
    public function listModules(): array|false
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true);

        $query->select('a.id, a.title, a.position, a.module, a.published AS enabled')
            ->from('#__modules AS a');

        // Join on the asset groups table.
        $query->select('ag.title AS access')
            ->join('LEFT', '#__viewlevels AS ag ON ag.id = a.access')
            ->where('a.published >= 0')
            ->where('a.client_id = 0')
            ->order('a.position, a.module, a.ordering');

        $db->setQuery($query);

        try {
            $result = $db->loadObjectList();
        } catch (\RuntimeException $e) {
            return false;
        }

        return $result;
    }

    /**
     * @param string $name
     * @param string $content
     * @param string|int|null $width
     * @param string|int|null $height
     * @return string|null
     */
    public function getEditor(string $name, string $content = '', string|int|null $width = null, string|int|null $height = null): mixed
    {
        $config = Factory::getApplication()->getConfig();
        $editor = Editor::getInstance($config->get('editor'));
        if (!$height) {
            $height = 250;
        }

        return $editor->display($name, $content, $width, $height, 50, 8, false, null, null, null, ['html_height' => $height]);
    }

    /**
     * @return array
     */
    public function errorHandlerPaths(): array
    {
        return ['|genesis|'];
    }

    /**
     * @return string
     */
    public function settings(): ?string
    {
        if (!$this->authorize('platform.settings.manage')) {
            return '';
        }

        return Route::_('index.php?option=com_config&view=component&component=com_genesis', false) ?: '';
    }

    /**
     * @return string
     */
    public function update(): string
    {
        return Route::_('index.php?option=com_installer&view=update', false) ?: '';
    }

    /**
     * @return array
     */
    public function updates(): array
    {
        if (!$this->authorize('updates.manage')) {
            return [];
        }

        $styles = ThemeList::getThemes();

        $extension_ids = array_unique(array_map(
            function($item) {
                return (int) $item->extension_id;
            },
            $styles));

        $extension_ids = $extension_ids ? \implode(',', $extension_ids) : '-1';

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true);
        $query
            ->select('*')
            ->from('#__updates')
            ->where("element='pkg_genesis' OR extension_id IN ($extension_ids)");

        $db->setQuery($query);

        $updates = $db->loadObjectList();

        $list = [];
        foreach ($updates as $update) {
            if ($update->element === 'pkg_genesis') {
                // Rename Genesis package.
                $update->name = 'Genesis';
                // Ignore git and CI installs and if the Genesis version is the same or higher than in the updates.
                if (version_compare(GENESIS_VERSION, 0) < 0 || version_compare($update->version, GENESIS_VERSION) <= 0) {
                    continue;
                }
            } else {
                // Check if templates need to be updated.
                $version = isset($styles[$update->element]) ? $styles[$update->element]->get('details.version') : null;
                if (version_compare($version, 0) < 0 || version_compare($update->version, $version) <= 0) {
                    continue;
                }
            }
            $list[] = $update->name . ' ' . $update->version;
        }

        return $list;
    }

    /**
     * @return mixed|null
     */
    public function factory(): mixed
    {
        $args = func_get_args();
        $method = [Factory::class, 'get'. ucfirst((string) array_shift($args))];
        return method_exists($method[0], $method[1]) ? \call_user_func_array($method, $args) : null;
    }

    /**
     * @return mixed|null
     */
    public function instance(): mixed
    {
        $args = func_get_args();
        $class = ucfirst((string) array_shift($args));
        if (!$class) {
            return null;
        }
        if (\class_exists('J'. $class)) {
            $class = 'J'. $class;
        }
        $method = [$class, 'getInstance'];
        return method_exists($method[0], $method[1]) ? \call_user_func_array($method, $args) : null;
    }

    /**
     * @return string
     */
    public function route(): string
    {
        return \call_user_func_array([Route::class, '_'], func_get_args()) ?: '';
    }

    /**
     * @param string $layoutFile
     * @param mixed $displayData
     * @param string $basePath
     * @param mixed $options
     * @return string
     */
    public function layout(string $layoutFile, mixed $displayData = null, string $basePath = '', mixed $options = null): string
    {
        return LayoutHelper::render($layoutFile, $displayData, $basePath, $options);
    }

    /**
     * @return string
     */
    public function html(): string
    {
        $args = func_get_args();
        if (isset($args[0]) && method_exists(HTMLHelper::class, $args[0])) {
            return \call_user_func_array([HTMLHelper::class, array_shift($args)], $args);
        }
        return \call_user_func_array([HTMLHelper::class, '_'], $args);
    }

    /**
     * @param int|array $keys
     * @return Object
     */
    public function article(int|array $keys): object
    {
        return Content::getInstance($keys);
    }

    /**
     * @param string $domain
     * @param array|null $options
     * @return CategoryFinder|ContentFinder|null
     */
    public function finder(string $domain, ?array $options = null): CategoryFinder|ContentFinder|null
    {
        /** @var CMSApplication $app */
        $app = Factory::getApplication();

        $options = (array) $options;
        switch ($domain) {
            case 'article':
            case 'articles':
            case 'content':
                $finder = new ContentFinder($options);

                return $app->isClient('site') ? $finder->authorised() : $finder;
            case 'category':
            case 'categories':
                $finder = (new CategoryFinder($options))->extension('content');

                return $app->isClient('site') ? $finder->authorised() : $finder;
        }

        return null;
    }

    /**
     * @param string $text
     * @param int $length
     * @param bool $html
     * @return string
     */
    public function truncate(string $text, int $length, bool $html = false): string
    {
        return HTMLHelper::_('string.truncate', $text, $length, true, $html);
    }

    /**
     * Detailed error pages: logged-in super users (core.admin) only.
     */
    public function canViewErrorDetails(): bool
    {
        try {
            $user = Factory::getApplication()->getIdentity();

            return $user && !$user->guest && $user->authorise('core.admin');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param $action
     * @param int|string|null $id
     * @return bool
     * @throws \RuntimeException
     */
    public function authorize(string $action, string|int|null $id = null): bool
    {
        /** @var CMSApplication $application */
        $application = Factory::getApplication();
        $user = $application->getIdentity();
        if (!$user) {
            return false;
        }

        switch ($action) {
            case 'platform.settings.manage':
                return $user->authorise('core.admin', 'com_templates') || $user->authorise('core.admin', 'com_genesis');
            case 'filemanager.manage':
                // File manager can read/write/delete arbitrary files under GENESIS_ROOT, so require
                // the same admin-level permission as platform settings.
                return $user->authorise('core.admin', 'com_templates') || $user->authorise('core.admin', 'com_genesis');
            case 'menu.manage':
                /** @var Menu $menus */
                $menus = $this->container['menu'];

                if (null !== $id) {
                    $menu = $menus->instance(['menu' => $id, 'admin' => true]);

                    return $user->authorise('core.manage', 'com_menus.menu.' . $menu->id);
                }

                if ($user->authorise('core.manage', 'com_menus')) {
                    return true;
                }

                $menus = $menus->getMenuIds();
                foreach ($menus as $menuId) {
                    if ($user->authorise('core.manage', 'com_menus.menu.' . $menuId)) {
                        return true;
                    }
                }

                return false;
            case 'menu.edit':
                if ($id) {
                    /** @var Menu $menus */
                    $menus = $this->container['menu'];

                    $menu = $menus->instance(['menu' => $id, 'admin' => true]);
                    if (!$user->authorise('core.edit', 'com_menus.menu.' . $menu->id)) {
                        return false;
                    }

                    $db = Factory::getContainer()->get(DatabaseInterface::class);
                    $userId = $user->id;

                    // Joomla 5: checked_out field is nullable
                    $checked_out_default = 'checked_out IS NOT null';

                    // Verify that no items are checked out.
                    $query = $db->getQuery(true)
                        ->select('id')
                        ->from($db->quoteName('#__menu'))
                        ->where('id=' . $db->quote($menu->id))
                        ->where('checked_out !=' . (int) $userId)
                        ->where($checked_out_default);
                    $db->setQuery($query);

                    if ($db->loadRowList()) {
                        return false;
                    }

                    // Verify that no module for this menu are checked out.
                    $query->clear()
                        ->select('id')
                        ->from($db->quoteName('#__modules'))
                        ->where('module=' . $db->quote('mod_menu'))
                        ->where('params LIKE ' . $db->quote('%"menutype":' . json_encode($id) . '%'))
                        ->where('checked_out !=' . (int) $userId)
                        ->where($checked_out_default);
                    $db->setQuery($query);

                    return !$db->loadRowList();
                }

                return $user->authorise('core.edit', 'com_menus');
            case 'updates.manage':
                return $user->authorise('core.manage', 'com_installer');
            case 'outline.create':
                return $user->authorise('core.create', 'com_templates');
            case 'outline.delete':
                 return $user->authorise('core.delete', 'com_templates');
            case 'outline.rename':
                return $user->authorise('core.edit', 'com_templates');
            case 'outline.assign':
                return $user->authorise('core.edit.state', 'com_templates') && $user->authorise('core.edit', 'com_menu');
            case 'outline.edit':
                return true;
            case 'import.menus':
                // The outline import creates menus and menu items.
                return $user->authorise('core.create', 'com_menus') && $user->authorise('core.edit', 'com_menus');
            case 'import.assignments':
                // The outline import assigns menu items to the imported styles.
                return $user->authorise('core.edit', 'com_menus') && $user->authorise('core.edit.state', 'com_templates');
            case 'import.sql':
                // The SQL of an archive writes to the database: only Super Users (core.admin of the site).
                return (bool) $user->authorise('core.admin');
        }

        return true;
    }
    /**
     * Registers Joomla content providers.
     *
     * Articles are always available. Genesis Academy, Blog and Codex are
     * registered too, but only offered when the component is installed and
     * enabled. Other extensions add providers by handling the
     * "onGenesisContentProviders" event (system or genesis plugin group):
     *
     *   public function onGenesisContentProviders(\Joomla\Event\Event $event): void
     *   {
     *       $event->getArgument('registry')->register(new MyProvider());
     *   }
     */
    public function registerContentProviders(ContentProviderRegistry $registry): void
    {
        $registry->register(new ArticlesProvider());

        foreach (array_keys(GenesisComponentProvider::FAMILIES) as $family) {
            $registry->register(new GenesisComponentProvider($family));
        }

        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        PluginHelper::importPlugin('genesis');
        EventDispatcher::dispatch($app, 'onGenesisContentProviders', ['registry' => $registry]);
    }

    /**
     * The site search: Joomla's search component.
     *
     * @return array{action: string, method: string, field: string, type: string, attributes: array<string, string>, hidden: array<string, string>}
     */
    public function searchForm(): ?array
    {
        return [
            'action' => $this->route('index.php?option=com_search'),
            'method' => 'post',
            'field' => 'searchword',
            'type' => 'text',
            'attributes' => ['size' => '30', 'maxlength' => '200'],
            'hidden' => ['task' => 'search'],
        ];
    }

    public function getContentCache(): ContentCacheInterface
    {
        return new JoomlaContentCache();
    }
}
