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
use Genesis\Component\Position\Module;
use Genesis\Component\Position\Position;
use Genesis\Debugger;
use Genesis\Framework\Base\Platform as BasePlatform;
use Grav\Common\Grav;
use Grav\Common\Plugins;
use Grav\Common\User\Interfaces\UserInterface;
use Grav\Common\Utils;
use DazzleSoftware\Toolbox\DI\Container;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * The Platform Configuration class contains configuration information.
 *
 * @author Dazzle Software https://dazzlesoftware.org
 * @license MIT
 */

class Platform extends BasePlatform
{
    /** @var string */
    protected string $name = 'grav';
    /** @var array */
    protected array $features = ['fontawesome' => false, 'outline_export' => true, 'outline_import' => true, 'outline_import_pages' => true];

    /**
     * Platform constructor.
     * @param Container $container
     */
    public function __construct(Container $container)
    {
        parent::__construct($container);

        // Initialize custom streams for Grav.
        $this->items['streams'] += [
            'genesis-positions' => [
                'type' => 'ReadOnlyStream',
                'prefixes' => [
                    '' => [
                        'user://data/genesis/positions',
                        'user://positions' // TODO: remove
                    ]
                ]
            ]
        ];
    }

    /**
     * @return string
     */
    public function getVersion(): string
    {
        return Grav::instance()->getVersion();
    }

    /**
     * The site search: the SimpleSearch plugin, opened by a script (route/query + separator + keywords).
     * None (null: search particles render no form) when SimpleSearch is not installed or is disabled, as its
     * results page would not exist.
     *
     * @return array{action: string, method: string, field: string, type: string, client: string, separator: string, min_length: mixed}|null
     */
    public function searchForm(): ?array
    {
        $config = Grav::instance()['config'];
        if (!$config->get('plugins.simplesearch.enabled')) {
            return null;
        }
        $route = (string) $config->get('plugins.simplesearch.route');
        $minLength = $config->get('plugins.simplesearch.min_query_length');

        return [
            'action' => Document::siteUrl() . ($route === '@self' || $route === '/' ? '' : $route) . '/query',
            'method' => 'get',
            'field' => 'searchfield',
            'type' => 'text',
            'client' => 'simplesearch',
            'separator' => (string) $config->get('system.param_sep'),
            // Twig default('3'): null, '' and false fall back.
            'min_length' => \in_array($minLength, [null, '', false, []], true) ? '3' : $minLength,
        ];
    }

    /**
     * @return string
     */
    public function getCachePath(): string
    {
        $grav = Grav::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $grav['locator'];

        return $locator->findResource('cache://genesis', true, true);
    }

    /**
     * @return array
     */
    public function getThemesPaths(): array
    {
        $grav = Grav::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $grav['locator'];

        return $locator->getPaths('themes');
    }

    /**
     * @return array
     */
    public function getMediaPaths(): array
    {
        /** @var Config $global */
        $global = $this->container['global'];

        $paths = ['image://'];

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
        $grav = Grav::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $grav['locator'];

        if (is_link($locator('plugin://genesis/engines'))) {
            // Development environment.
            return ['' => ["plugin://genesis/engines/{$this->name}", 'plugin://genesis/engines/common']];
        }
        return ['' => ['plugin://genesis/engines']];
    }

    /**
     * @return array
     */
    public function getAssetsPaths(): array
    {
        $grav = Grav::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $grav['locator'];

        if (is_link($locator('plugin://genesis/assets'))) {
            // Development environment.
            return ['' => ['genesis-theme://', "plugin://genesis/assets/{$this->name}", 'plugin://genesis/assets/common']];
        }

        return ['' => ['genesis-theme://', 'plugin://genesis/assets']];
    }

    /**
     * @param string $position
     * @return int
     */
    public function countModules(string $position): int
    {
        return count($this->getModules($position));
    }

    /**
     * @param string $position
     * @return array
     */
    public function getModules(string $position): array
    {
        return (new Position($position))->listModules();
    }

    /**
     * @param string|array $id
     * @param array $attribs
     * @return string
     */
    public function displayModule(string|array $id, array $attribs = []): string
    {
        $module = is_array($id) ? $id : $this->getModule($id);

        // Make sure that module really exists.
        if (!$module || !is_array($module)) {
            return '';
        }

        if (isset($module['assignments'])) {
            $assignments = $module['assignments'];
            $outline = Genesis::instance()['configuration'];

            if (is_array($assignments) && !\in_array($outline, ['_error', '_offline'])) {
                // TODO: move Assignments to DI to speed it up.
                $matches = (new Assignments())->matches(['test' => $assignments]);
                if (\GENESIS_DEBUGGER) {
                    Debugger::addMessage("Module assignments for '{$module['id']}' (rules, matches):", 'debug');
                    Debugger::addMessage($assignments, 'debug');
                    Debugger::addMessage(isset($matches['test']) ? $matches['test'] : [], 'debug');
                }
                if (!$matches) {
                    return '';
                }
            } elseif ($assignments !== 'all') {
                return '';
            }
        }

        if (\GENESIS_DEBUGGER) {
            Debugger::addMessage("Rendering Genesis module '{$module['id']}'", 'info');
        }

        /** @var Theme $theme */
        $theme = $this->container['theme'];

        if (isset($attribs['ajax']) && is_array($attribs['ajax'])) {
            $attribs['style'] = 'none';
        }

        $html = \trim($theme->render('@genesis-core/partials/module.html.twig', $attribs + ['inContent' => true, 'segment' => $module]));

        return $html;
    }

    /**
     * @param string $position
     * @param array $attribs
     * @return string
     */
    public function displayModules(string $position, array $attribs = []): string
    {
        $html = '';
        foreach ($this->getModules($position) as $module) {
            $html .= $this->displayModule($module, $attribs + ['position' => $position]);
        }

        return $html;
    }

    /**
     * @param array $params
     * @return string
     */
    public function displaySystemMessages(array $params = []): string
    {
        /** @var Theme $theme */
        $theme = Genesis::instance()['theme'];

        return $theme->compile(
            '{% for message in grav.messages.fetch %}<div class="alert-{{ message.scope|e }} alert">{{ message.message|raw }}</div>{% endfor %}'
        );
    }

    /**
     * @param string $id
     * @return array
     */
    protected function getModule(string $id): array
    {
        list($position, $module) = explode('/', $id, 2);

        return (new Module($module, $position))->toArray();
    }

    /**
     * @param string $text
     * @return string
     */
    public function filter(string $text): string
    {
        $shortcode = isset(Grav::instance()['shortcode']) ? Grav::instance()['shortcode'] : null;
        if ($shortcode && method_exists($shortcode, 'processShortcodes')) {
            return $shortcode->processShortcodes($text);
        }

        return $text;
    }

    /**
     * Get preview url for individual theme.
     *
     * @param string $theme
     * @return null
     */
    public function getThemePreviewUrl(string $theme): ?string
    {
        return null;
    }

    /**
     * Get administrator url for individual theme.
     *
     * @param string $theme
     * @return string|null
     */
    public function getThemeAdminUrl(string $theme): ?string
    {
        $grav = Grav::instance();
        $base = $grav['genesis_plugin']->base;

        return "{$base}/themes/{$theme}";
    }

    /**
     * @return string
     */
    public function settings(): ?string
    {
        if (!$this->authorize('platform.settings.manage')) {
            return '';
        }

        return Grav::instance()['genesis_plugin']->adminSettingsUrl();
    }

    /**
     * @param string $text
     * @param int $length
     * @param bool $html
     * @return string
     */
    public function truncate(string $text, int $length, bool $html = false): string
    {
        if ($html) {
            return $length ? Utils::truncateHtml($text, $length) : $text;
        }

        $text = strip_tags($text);

        return $length ? Utils::truncate($text, $length) : $text;
    }

    /**
     * Detailed error pages: logged-in Grav administrators only (Grav 2 with Admin2: api.super / api.login too).
     */
    public function canViewErrorDetails(): bool
    {
        try {
            $grav = Grav::instance();
            if (!isset($grav['user'])) {
                return false;
            }
            /** @var UserInterface $user */
            $user = $grav['user'];
            // The Genesis administration of Admin2 has its own session (Genesis\Grav\Admin2\Standalone).
            if (empty($user->authenticated) && isset($grav['genesis_plugin'])) {
                $user = $grav['genesis_plugin']->adminUser() ?? $user;
            }

            return !empty($user->authenticated)
                && ($user->authorize('admin.super') || $user->authorize('admin.login') || $user->authorize('api.super') || $user->authorize('api.login'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param string $action
     * @param int|string|null $id
     * @return bool
     */
    public function authorize(string $action, string|int|null $id = null): bool
    {
        // TODO: hook everything into ACL
        static $actions = [
            'platform.settings.manage' => 'admin.plugins',
            // File manager can read/write/delete arbitrary files under GENESIS_ROOT, so require
            // the same permission as platform settings.
            'filemanager.manage' => 'admin.plugins',
            'updates.manage' => null,
            'menu.manage' => null,
            'menu.edit' => null,
            'outline.create' => null,
            'outline.rename' => null,
            'outline.delete' => null,
            'outline.assign' => null
        ];

        if (isset($actions[$action])) {
            $action = $actions[$action];

            // The classic Admin's user, the Admin2 Genesis session's user or the site user; with Admin2 the
            // Admin2 equivalents of the permission are accepted too (Genesis\Grav\Admin2\Access).
            return Grav::instance()['genesis_plugin']->authorizeAdmin($action);
        }

        return true;
    }

    /**
     * @param array|string $dependencies
     * @return bool|null
     * @since 5.4.3
     */
    public function checkDependencies(array|string $dependencies): bool
    {
        if (!parent::checkDependencies($dependencies)) {
            return false;
        }

        if (isset($dependencies['platform'][$this->name])) {
            $platform = $dependencies['platform'][$this->name];

            if (isset($platform['plugin']) && is_array($platform['plugin'])) {
                /** @var Plugins $plugins */
                $plugins = Grav::instance()['plugins'];
                $list = $plugins::all();

                foreach ($platform['plugin'] as $name => $condition) {
                    $exists = isset($list[$name]);

                    if ($exists !== (bool) $condition) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
