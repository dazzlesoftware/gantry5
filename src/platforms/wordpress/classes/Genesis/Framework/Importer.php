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
use Genesis\WordPress\WidgetImporter;
use Genesis\WordPress\Widgets;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * WordPress outline import (ported from Gantry 5, upstream acf718a85): imports an archive of
 * Html\Export that Html\Import extracted. The outlines of the archive replace the custom outlines;
 * from a WordPress archive, the Genesis menu settings and the outline assignments are imported
 * too, and each sidebar of the archive gets the widgets of the archive (WidgetImporter: widgets
 * imported before are updated instead of duplicated, widgets that were not imported are never
 * overwritten; the sidebar's other widgets become inactive widgets). With the option
 * `widget_copies`, the widgets are added as new widgets. Media files are copied, then the CSS is
 * compiled.
 *
 * @package Genesis\Framework
 */
class Importer
{
    protected ?string $folder;
    /** @var array<string, mixed> options of the Import page (widget_copies: import the widgets as new widgets) */
    protected array $options;

    /**
     * @param string|null $folder the extracted archive
     * @param array<string, mixed> $options widget_copies (bool)
     */
    public function __construct(?string $folder = null, array $options = [])
    {
        $this->folder = $folder;
        $this->options = $options;
    }

    /**
     * @return array{platform: string, outlines: string[], menus: string[], files: int, widgets: list<array{sidebar: string, widget: string, type: string, action: string}>}
     *         widgets: what was done with each widget of the archive (WidgetImporter::import())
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

        $widgets = [];
        $result = $archive->import(
            (string) $this->folder,
            $locator,
            'wordpress',
            function (string $source) use ($archive, &$widgets): void {
                $widgets = $this->importPositions($archive->readPositions($source));
            }
        );

        // Particle settings of older formats in the imported layouts and particle defaults.
        $genesis['particle_migrations']->migrateOutlines($result['outlines']);
        OutlineArchive::updateCss($genesis['theme'], $result['outlines']);

        return $result + ['widgets' => $widgets];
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
     * Gives the sidebars of the archive the widgets of the archive (WidgetImporter).
     *
     * @param array $positions [sidebar => [widget data]]
     * @return list<array{sidebar: string, widget: string, type: string, action: string}>
     */
    protected function importPositions(array $positions): array
    {
        if (!$positions) {
            return [];
        }

        return (new WidgetImporter(!empty($this->options['widget_copies'])))->import($positions);
    }
}
