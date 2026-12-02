<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Outline\OutlineArchive;
use Genesis\WordPress\Widgets;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * WordPress outline export (ported from Gantry 5, upstream acf718a85): the outlines and Genesis
 * menu settings of the configuration folders, the widgets of the sidebars and the media files
 * they refer to, in the archive layout of the other platforms (Genesis\Component\Outline\OutlineArchive).
 *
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
        if (\function_exists('current_user_can') && !\current_user_can('manage_options')) {
            throw new \RuntimeException('Forbidden', 403);
        }

        $genesis = Genesis::instance();
        /** @var Theme $theme */
        $theme = $genesis['theme'];
        $details = $theme->details();

        $outlines = $this->outlines();
        $menus = $this->menus();
        $positions = $this->positions();

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];
        $this->files = (new OutlineArchive())->collectFileRefs(
            $outlines,
            $menus,
            static function (string $uri) use ($locator): bool {
                $file = $locator->findResource($uri);

                return is_string($file) && is_file($file);
            },
            $positions
        );

        return [
            'export' => [
                'genesis' => [
                    'version' => GENESIS_VERSION !== '@version@' ? GENESIS_VERSION : 'GIT',
                    'format' => 1,
                ],
                'platform' => [
                    'name' => 'wordpress',
                    'version' => \function_exists('get_bloginfo') ? \get_bloginfo('version') : '',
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
                ],
            ],
            'outlines' => $outlines,
            'positions' => $positions,
            'menus' => $menus,
            'content' => $this->articles(),
            'categories' => $this->categories(),
            'files' => $this->files,
        ];
    }

    /**
     * @return array
     */
    public function outlines(): array
    {
        return (new OutlineArchive())->collectOutlines($this->locator()->findResources('genesis-config://'));
    }

    /**
     * Widgets of the sidebars.
     *
     * @param bool $all false: particle widgets only
     * @return array
     */
    public function positions(bool $all = true): array
    {
        $titles = [];
        foreach ((array) ($GLOBALS['wp_registered_sidebars'] ?? []) as $id => $sidebar) {
            if (is_array($sidebar) && isset($sidebar['name'])) {
                $titles[(string) $id] = (string) $sidebar['name'];
            }
        }

        return (new OutlineArchive())->positionsForExport(Widgets::export(!$all), $titles);
    }

    /**
     * Genesis settings of the WordPress menus (genesis-config://menu), with the menu titles.
     *
     * @return array
     */
    public function menus(): array
    {
        $menus = (new OutlineArchive())->collectMenus($this->locator()->findResources('genesis-config://'));

        foreach ($menus as $name => &$menu) {
            $object = \function_exists('wp_get_nav_menu_object') ? \wp_get_nav_menu_object($name) : null;
            if (\is_object($object) && !empty($object->name)) {
                $menu['title'] = $object->name;
            }
        }
        unset($menu);

        return $menus;
    }

    /**
     * Posts are content of WordPress (its own export tool exports them).
     *
     * @return array
     */
    public function articles(): array
    {
        return [];
    }

    /**
     * @return array
     */
    public function categories(): array
    {
        return [];
    }

    /**
     * Assignments are part of the outline configuration (assignments.yaml) on WordPress.
     *
     * @param string|int $configuration
     * @return array
     */
    public function getOutlineAssignments(string|int $configuration): array
    {
        return [];
    }

    protected function locator(): UniformResourceLocator
    {
        return Genesis::instance()['locator'];
    }
}
