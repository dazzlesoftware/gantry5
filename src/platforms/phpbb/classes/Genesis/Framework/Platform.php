<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Position\Module;
use Genesis\Component\Position\Position;
use Genesis\Debugger;
use Genesis\Framework\Base\Platform as BasePlatform;
use Genesis\phpBB\Runtime;
use DazzleSoftware\Toolbox\DI\Container;

/**
 * The Platform Configuration class contains configuration information.
 *
 * @author Dazzle Software https://dazzlesoftware.org
 * @license MIT
 */
class Platform extends BasePlatform
{
    /** @var string */
    protected string $name = 'phpbb';
    /** @var array */
    protected array $features = ['fontawesome' => false, 'outline_export' => true, 'outline_import' => true];

    /**
     * Platform constructor.
     * @param Container $container
     */
    public function __construct(Container $container)
    {
        parent::__construct($container);

        $this->items['streams'] += [
            'genesis-positions' => [
                'type' => 'ReadOnlyStream',
                'prefixes' => [
                    '' => [$this->getCachePath() . '/positions']
                ]
            ]
        ];
    }

    /**
     * @return string
     */
    public function getVersion(): string
    {
        return \defined('PHPBB_VERSION') ? PHPBB_VERSION : '0.0.0';
    }

    /**
     * @return string
     */
    public function getCachePath(): string
    {
        return \rtrim(Runtime::rootPath(), '/\\') . '/cache/genesis';
    }

    /**
     * @return array
     */
    public function getThemesPaths(): array
    {
        // Genesis themes are phpBB styles (styles/<theme>, installed from phpbb-style_<theme>.zip);
        // development deployments may keep them in the extension (see Genesis\phpBB\ThemeLocator).
        return ['' => ['styles', $this->relativeExtensionPath() . '/themes']];
    }

    /**
     * @return array
     */
    public function getMediaPaths(): array
    {
        return ['' => ['genesis-theme://images']];
    }

    /**
     * @return array
     */
    public function getEnginesPaths(): array
    {
        $extPath = $this->relativeExtensionPath();

        // Development checkouts link engines/common and engines/phpbb; the
        // package merges both into engines/genesis-core (see build-phpbb.xml).
        if (is_dir(GENESIS_ROOT . "/{$extPath}/engines/common")) {
            return ['' => ["{$extPath}/engines/phpbb", "{$extPath}/engines/common"]];
        }

        return ['' => ["{$extPath}/engines"]];
    }

    /**
     * The locator (UniformResourceLocator) is rooted at GENESIS_ROOT (the phpBB installation
     * root), and needs paths relative to it -- not absolute filesystem paths -- for any resource
     * that must resolve to a public URL (engines, themes, assets). Only getCachePath() (which is
     * always resolved with $absolute = true) can safely return an absolute path.
     *
     * @return string
     */
    protected function relativeExtensionPath(): string
    {
        $root = \rtrim(Runtime::rootPath(), '/\\');
        $ext = \rtrim(Runtime::extensionPath(), '/\\');

        if (\strpos($ext, $root) === 0) {
            return \ltrim(\substr($ext, \strlen($root)), '/\\');
        }

        return $ext;
    }

    /**
     * @return array
     */
    public function getAssetsPaths(): array
    {
        return ['' => ['genesis-theme://', $this->relativeExtensionPath() . '/assets']];
    }

    /**
     * @param string $position
     * @return int
     */
    public function countModules(string $position): int
    {
        return \count($this->getModules($position));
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
        $module = \is_array($id) ? $id : $this->getModule($id);

        if (!$module || !\is_array($module)) {
            return '';
        }

        if (isset($module['assignments'])) {
            $assignments = $module['assignments'];
            $outline = Genesis::instance()['configuration'];

            if (\is_array($assignments) && !\in_array($outline, ['_error', '_offline'], true)) {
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

        /** @var Theme $theme */
        $theme = $this->container['theme'];

        if (isset($attribs['ajax']) && \is_array($attribs['ajax'])) {
            $attribs['style'] = 'none';
        }

        return \trim($theme->render('@genesis-core/partials/module.html.twig', $attribs + ['inContent' => true, 'segment' => $module]));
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
     * @param string $id
     * @return array
     */
    protected function getModule(string $id): array
    {
        [$position, $module] = explode('/', $id, 2);

        return (new Module($module, $position))->toArray();
    }

    /**
     * Get preview url for individual theme.
     *
     * @param string $theme
     * @return string|null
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
        return $this->settings();
    }

    /**
     * @return string
     */
    public function settings(): ?string
    {
        if (!$this->authorize('platform.settings.manage')) {
            return '';
        }

        /** @var \phpbb\path_helper $pathHelper */
        $pathHelper = Runtime::service('path_helper');

        return $pathHelper->get_web_root_path() . 'adm/index.' . Runtime::phpExt() . '?i=genesis&mode=main';
    }

    /**
     * Detailed error pages: logged-in board administrators only.
     */
    public function canViewErrorDetails(): bool
    {
        try {
            /** @var \phpbb\user $user */
            $user = Runtime::service('user');
            /** @var \phpbb\auth\auth $auth */
            $auth = Runtime::service('auth');

            return !empty($user->data['is_registered']) && (bool) $auth->acl_get('a_');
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
        static $actions = [
            'platform.settings.manage' => 'a_board',
            'filemanager.manage' => 'a_board',
            'updates.manage' => 'a_board',
            'menu.manage' => 'a_board',
            'menu.edit' => 'a_board',
            'outline.create' => 'a_board',
            'outline.rename' => 'a_board',
            'outline.delete' => 'a_board',
            'outline.assign' => 'a_board',
        ];

        if (isset($actions[$action])) {
            /** @var \phpbb\auth\auth $auth */
            $auth = Runtime::service('auth');

            return (bool) $auth->acl_get($actions[$action]);
        }

        return true;
    }
}
