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
 * Outline export of the platforms that keep their outlines, menu settings and module positions
 * in files (Grav, phpBB): the outlines and menu settings of genesis-config://, the positions of
 * genesis-positions:// and the media files they refer to. Html\Export writes the archive.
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
        $genesis = Genesis::instance();
        /** @var Theme $theme */
        $theme = $genesis['theme'];
        $details = $theme->details();
        /** @var Base\Platform $platform */
        $platform = $genesis['platform'];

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
                    'format' => 1
                ],
                'platform' => [
                    'name' => $platform->getName(),
                    'version' => $platform->getVersion()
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
                ]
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
     * Module positions stored in files (genesis-positions://), if the platform has them.
     *
     * @param bool $all false: particle modules only
     * @return array
     */
    public function positions(bool $all = true): array
    {
        $locator = $this->locator();
        if (!$locator->schemeExists('genesis-positions')) {
            return [];
        }

        $positions = (new OutlineArchive())->collectPositions($locator->findResources('genesis-positions://'));
        if (!$all) {
            foreach ($positions as &$position) {
                $position['items'] = array_filter($position['items'], static fn ($item): bool => is_array($item) && ($item['type'] ?? null) === 'particle');
            }
            unset($position);
        }

        return $positions;
    }

    /**
     * Menu settings (genesis-config://menu).
     *
     * @return array
     */
    public function menus(): array
    {
        return (new OutlineArchive())->collectMenus($this->locator()->findResources('genesis-config://'));
    }

    /**
     * Articles are content of the CMS: not exported (Joomla's Exporter exports them).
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
     * Assignments are part of the outline configuration (assignments.yaml) here.
     *
     * @param string $configuration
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
