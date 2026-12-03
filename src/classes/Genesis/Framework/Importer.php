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
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * Outline import of the platforms that keep their outlines, menu settings and module positions
 * in files (Grav, phpBB): imports an archive of Html\Export that Html\Import extracted.
 *
 * The outlines of the archive replace the outlines of the site; menu settings, positions and
 * outline assignments are imported from an archive of the same platform only (they refer to the
 * menus and pages of that platform). Media files are copied, then the CSS is compiled again.
 *
 * @package Genesis\Framework
 */
class Importer
{
    protected string $folder;
    /** @var array<string, mixed> options of the Import page (pages: Grav only) */
    protected array $options;

    /**
     * @param string $folder the extracted archive
     * @param array<string, mixed> $options not used by the shared import
     */
    public function __construct(string $folder, array $options = [])
    {
        $this->folder = $folder;
        $this->options = $options;
    }

    /**
     * @return array{platform: string, outlines: string[], menus: string[], files: int}
     */
    public function all(): array
    {
        $genesis = Genesis::instance();
        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];
        $archive = new OutlineArchive();

        $positions = null;
        if ($locator->schemeExists('genesis-positions')) {
            $positions = static function (string $source) use ($archive, $locator): void {
                $target = $locator->findResource('genesis-positions://', true, true);
                if (!is_string($target) || $target === '') {
                    throw new \RuntimeException('Unable to locate the positions folder.', 500);
                }
                $archive->importPositions($source, $target);
            };
        }

        $result = $archive->import($this->folder, $locator, $genesis['platform']->getName(), $positions);

        // Particle settings of older formats in the imported layouts and particle defaults.
        $genesis['particle_migrations']->migrateOutlines($result['outlines']);
        OutlineArchive::updateCss($genesis['theme'], $result['outlines']);

        return $result;
    }
}
