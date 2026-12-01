<?php

declare(strict_types=1);

namespace Genesis\Framework;

use Genesis\Component\Config\Config;
use Genesis\Component\Menu\AbstractMenu;
use Genesis\Component\Menu\Item;

/**
 * Test platform menu: one menu ("mainmenu") with fixed pages, built like the
 * Grav platform menu (route => page), so menu particles render real items.
 *
 *   home          Home (default page)
 *   about         About
 *   about/team    Team (child of About)
 *   contact       Contact
 */
class Menu extends AbstractMenu
{
    /** @var array<string, string> route => title */
    public const PAGES = [
        'home' => 'Home',
        'about' => 'About',
        'about/team' => 'Team',
        'contact' => 'Contact',
    ];

    public function __construct()
    {
        $this->default = 'home';
        $this->active = 'home';
    }

    public function getMenus(): array
    {
        return ['mainmenu'];
    }

    public function getMenuOptions(): array
    {
        return ['mainmenu' => 'Main Menu'];
    }

    protected function getItemsFromPlatform(mixed $levels): ?array
    {
        $levels = (int) $levels;
        $pages = [];
        foreach (self::PAGES as $route => $title) {
            if ($levels < 0 || substr_count($route, '/') < max(1, $levels)) {
                $pages[$route] = $title;
            }
        }

        return $pages;
    }

    protected function calcBase(mixed $path): mixed
    {
        $path = trim((string) $path, '/');

        return $path !== '' && isset(self::PAGES[$path]) ? $path : $this->active;
    }

    public function getList(array $params, array $items): void
    {
        $start = (int) $params['startLevel'];
        $max = (int) $params['maxLevels'];
        $end = $max ? $start + $max - 1 : 0;

        $this->pathMap = new Config([]);
        $this->base = $this->calcBase($params['base'] ?? '');

        foreach ($this->getItemsFromPlatform($start <= $end ? $end : -1) as $route => $title) {
            $level = substr_count($route, '/') + 1;
            if (($start && $start > $level) || ($end && $level > $end)) {
                continue;
            }

            $parent = \dirname($route);
            $item = new Item($this, array_replace([
                'id' => $route,
                'path' => $route,
                'parent_id' => $parent !== '.' ? $parent : '',
                'alias' => basename($route),
                'type' => 'link',
                'link' => '/' . $route,
                'visible' => true,
                'level' => $level,
                'title' => $title,
            ], $items[$route] ?? []));
            $item->url($item->link);
            $this->pathMap->set(str_replace('/', '/children/', $route) . '/id', $route, '/');

            $this->add($item);
        }

        if ($items) {
            $this->addCustom($params, $items);
        }
    }
}
