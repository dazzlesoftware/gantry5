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
 * WordPress outline import (ported from Gantry 5, upstream acf718a85): imports an archive of
 * Html\Export that Html\Import extracted. The outlines of the archive replace the custom outlines;
 * from a WordPress archive, the Genesis menu settings and the outline assignments are imported
 * too, and the widgets of each sidebar of the archive replace the widgets of that sidebar (the
 * replaced widgets become inactive widgets). Media files are copied, then the CSS is compiled.
 *
 * @package Genesis\Framework
 */
class Importer
{
    protected ?string $folder;
    /** @var array<string, mixed> options of the Import page (pages: Grav only) */
    protected array $options;

    /**
     * @param string|null $folder the extracted archive
     * @param array<string, mixed> $options not used on WordPress
     */
    public function __construct(?string $folder = null, array $options = [])
    {
        $this->folder = $folder;
        $this->options = $options;
    }

    /**
     * @return array{platform: string, outlines: string[], menus: string[], files: int}
     */
    public function all(): array
    {
        if (\function_exists('current_user_can') && !\current_user_can('manage_options')) {
            throw new \RuntimeException('Forbidden', 403);
        }

        $genesis = Genesis::instance();
        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];
        $archive = new OutlineArchive();

        $result = $archive->import(
            (string) $this->folder,
            $locator,
            'wordpress',
            function (string $source) use ($archive): void {
                $this->importPositions($archive->readPositions($source));
            }
        );

        OutlineArchive::updateCss($genesis['theme'], $result['outlines']);

        return $result;
    }

    /**
     * Adds widgets to the sidebars.
     *
     * @param array $data [sidebar => [widget data]]
     */
    public function positions(array $data): void
    {
        Widgets::import($data);
    }

    /**
     * Replaces the widgets of the sidebars of the archive: their current widgets become inactive.
     *
     * @param array $positions [sidebar => [widget data]]
     */
    protected function importPositions(array $positions): void
    {
        if (!$positions) {
            return;
        }

        $sidebars = (array) \get_option('sidebars_widgets');

        foreach (array_keys($positions) as $sidebarId) {
            if (!isset($sidebars[$sidebarId]) || !\is_array($sidebars[$sidebarId])) {
                continue;
            }

            if (!isset($sidebars['wp_inactive_widgets']) || !\is_array($sidebars['wp_inactive_widgets'])) {
                $sidebars['wp_inactive_widgets'] = [];
            }

            foreach ($sidebars[$sidebarId] as $widgetId) {
                $sidebars['wp_inactive_widgets'][] = $widgetId;
            }

            $sidebars[$sidebarId] = [];
        }

        \update_option('sidebars_widgets', $sidebars);

        $this->positions($positions);
    }
}
