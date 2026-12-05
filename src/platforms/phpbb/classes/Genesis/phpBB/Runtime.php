<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\phpBB;

use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Static registry giving the Genesis Framework adapter classes access to the phpBB services
 * they need, without requiring every adapter class to be constructed through phpBB's DI
 * container.
 *
 * Populated once per request by the Genesis extension's event listener
 * (platforms/phpbb/genesis/event/listener.php) before Genesis::instance() is ever called.
 */
abstract class Runtime
{
    /** @var ContainerInterface|null */
    protected static ?ContainerInterface $container = null;

    /** @var string|null */
    protected static ?string $rootPath = null;

    /** @var string|null */
    protected static ?string $phpExt = null;

    /** @var string|null */
    protected static ?string $extensionPath = null;

    /**
     * @param ContainerInterface $container
     * @param string $rootPath Absolute path to the phpBB installation, with trailing slash.
     * @param string $phpExt
     * @param string $extensionPath Absolute path to this extension's directory, with trailing slash.
     */
    public static function boot(ContainerInterface $container, string $rootPath, string $phpExt, string $extensionPath): void
    {
        static::$container = $container;
        static::$rootPath = $rootPath;
        static::$phpExt = $phpExt;
        static::$extensionPath = $extensionPath;
    }

    /**
     * @return bool
     */
    public static function isBooted(): bool
    {
        return null !== static::$container;
    }

    /**
     * @return ContainerInterface
     */
    public static function container(): ContainerInterface
    {
        if (null === static::$container) {
            throw new \RuntimeException('Genesis: phpBB runtime has not been booted yet');
        }

        return static::$container;
    }

    /**
     * @param string $id
     * @return mixed
     */
    public static function service(string $id): mixed
    {
        return static::container()->get($id);
    }

    /**
     * @return string
     */
    public static function rootPath(): string
    {
        return static::$rootPath ?? throw new \RuntimeException('Genesis: phpBB runtime has not been booted yet');
    }

    /**
     * @return string
     */
    public static function phpExt(): string
    {
        return static::$phpExt ?? throw new \RuntimeException('Genesis: phpBB runtime has not been booted yet');
    }

    /**
     * @return string
     */
    public static function extensionPath(): string
    {
        return static::$extensionPath ?? throw new \RuntimeException('Genesis: phpBB runtime has not been booted yet');
    }

    /**
     * The Genesis theme of the phpBB style shown to the current user (the board's default style, or the user's
     * own when users may choose), or null when that style is not a Genesis theme (phpBB then renders alone).
     *
     * @return array{path: string, name: string}|null
     */
    public static function frontendTheme(): ?array
    {
        /** @var \phpbb\user $user */
        $user = static::service('user');

        return ThemeLocator::first(static::rootPath(), static::extensionPath(), [$user->style['style_path'] ?? null]);
    }

    /**
     * The Genesis theme administered in the ACP: that of the board's default style, else that of the
     * administrator's own style, else the first installed Genesis style.
     *
     * @return array{path: string, name: string}|null
     */
    public static function adminTheme(): ?array
    {
        /** @var \phpbb\config\config $config */
        $config = static::service('config');
        /** @var \phpbb\db\driver\driver_interface $db */
        $db = static::service('dbal.conn');
        /** @var \phpbb\user $user */
        $user = static::service('user');

        $table = (string) static::container()->getParameter('core.table_prefix') . 'styles';
        $result = $db->sql_query(
            'SELECT style_id, style_path FROM ' . $table . ' WHERE style_active = 1 ORDER BY style_id'
        );
        $styles = [];
        while ($row = $db->sql_fetchrow($result)) {
            $styles[(int) $row['style_id']] = (string) $row['style_path'];
        }
        $db->sql_freeresult($result);

        $names = [
            $styles[(int) $config['default_style']] ?? null,
            $user->style['style_path'] ?? null,
            ...array_values($styles),
        ];
        $names = array_values(array_unique(array_filter($names)));

        return ThemeLocator::first(static::rootPath(), static::extensionPath(), $names);
    }

    /**
     * Registers the theme found by frontendTheme() / adminTheme() as the Genesis theme of this request
     * (once; later calls return the registered theme).
     *
     * A style may define its own theme class, as the themes of the other platforms do: its
     * includes/theme.php (if any) is loaded first and sets `$genesis['theme']` to a subclass of
     * \Genesis\Framework\Theme. Otherwise the theme is \Genesis\Framework\Theme itself.
     *
     * @param \Genesis\Framework\Genesis $genesis
     * @param array{path: string, name: string} $theme
     * @return \Genesis\Framework\Theme
     */
    public static function registerTheme(\Genesis\Framework\Genesis $genesis, array $theme): \Genesis\Framework\Theme
    {
        if (!isset($genesis['theme'])) {
            $genesis['theme.path'] = $theme['path'];
            $genesis['theme.name'] = $theme['name'];

            $file = $theme['path'] . '/includes/theme.php';
            if (is_file($file)) {
                (static function (\Genesis\Framework\Genesis $genesis, string $file): void {
                    require_once $file;
                })($genesis, $file);
            }

            if (!isset($genesis['theme'])) {
                $genesis['theme'] = static function ($c): \Genesis\Framework\Theme {
                    return new \Genesis\Framework\Theme($c['theme.path'], $c['theme.name']);
                };
            }

            /** @var \Genesis\Framework\Theme $instance */
            $instance = $genesis['theme'];
            $instance->registerStream();
        }

        return $genesis['theme'];
    }

    /**
     * The absolute, web-facing root URL prefix (e.g. "/phpBB3", or "" if phpBB is installed at
     * the domain root), computed once from the current request's own script path rather than
     * `\phpbb\path_helper::get_web_root_path()` -- that method returns a path relative to
     * *whichever script is currently running*, meant for embedding directly in that page's own
     * links. It gives a subtly wrong answer (with a stray "/adm" segment) when called from
     * inside an ACP module for anything other than that same page's own immediate links, which
     * silently breaks any asset URL built from it and reused later (e.g. by client-side
     * JavaScript after a history.pushState makes the visible URL diverge from the request that
     * actually generated the page).
     *
     * @return string
     */
    public static function webRoot(): string
    {
        static $webRoot = null;

        if ($webRoot === null) {
            /** @var \phpbb\request\request $request */
            $request = static::service('request');
            $scriptName = (string) $request->server('SCRIPT_NAME', '');

            foreach (['/adm/index.' . static::phpExt(), '/index.' . static::phpExt()] as $suffix) {
                if ($suffix !== '/' && \substr($scriptName, -\strlen($suffix)) === $suffix) {
                    $webRoot = \substr($scriptName, 0, -\strlen($suffix));
                    break;
                }
            }

            if ($webRoot === null) {
                $webRoot = \rtrim(\dirname($scriptName), '/');
                if ($webRoot === '.' || $webRoot === '\\') {
                    $webRoot = '';
                }
            }
        }

        return $webRoot;
    }
}
