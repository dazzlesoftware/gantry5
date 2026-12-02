<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\phpBB;

/**
 * Finds the Genesis theme of a phpBB style (loadable without phpBB).
 *
 * On phpBB a Genesis theme is a phpBB style: the style package (phpbb-style_<theme>.zip) is installed to
 * <phpBB>/styles/<theme>/ and holds both phpBB's style (style.cfg, template/, theme/) and the Genesis theme
 * (genesis/theme.yaml, layouts/, particles/, ...). Development deployments may keep the Genesis theme in the
 * extension instead (<ext>/themes/<theme>/). A style without genesis/theme.yaml (prosilver, ...) is not a
 * Genesis theme: phpBB renders it alone.
 */
final class ThemeLocator
{
    /**
     * @param string $rootPath Absolute path of the phpBB installation.
     * @param string $extensionPath Absolute path of the Genesis extension.
     * @param string|null $styleName Folder name of the phpBB style (style_path).
     * @return string|null Absolute path of the Genesis theme, or null if the style is not a Genesis theme.
     */
    public static function find(string $rootPath, string $extensionPath, ?string $styleName): ?string
    {
        $styleName = (string) $styleName;
        // A folder name, never a path (style_path comes from the database).
        if ($styleName === '' || $styleName === '.' || $styleName === '..' || !preg_match('/^[A-Za-z0-9._-]+$/', $styleName)) {
            return null;
        }

        $candidates = [
            rtrim($rootPath, '/\\') . '/styles/' . $styleName,
            rtrim($extensionPath, '/\\') . '/themes/' . $styleName,
        ];

        foreach ($candidates as $path) {
            if (is_file($path . '/genesis/theme.yaml')) {
                return $path;
            }
        }

        return null;
    }

    /**
     * The first of the given styles that is a Genesis theme.
     *
     * @param string $rootPath
     * @param string $extensionPath
     * @param array<int, string|null> $styleNames In order of preference.
     * @return array{path: string, name: string}|null
     */
    public static function first(string $rootPath, string $extensionPath, array $styleNames): ?array
    {
        foreach ($styleNames as $styleName) {
            $path = static::find($rootPath, $extensionPath, $styleName);
            if ($path !== null) {
                return ['path' => $path, 'name' => (string) $styleName];
            }
        }

        return null;
    }
}
