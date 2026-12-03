<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_readfile,WordPress.WP.AlternativeFunctions.unlink_unlink

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html;

use Genesis\Component\Admin\HtmlController;
use Genesis\Framework\Exporter;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * Outline export: sends a zip file with the outlines, menu settings, positions and media files of
 * the site (Genesis\Framework\Exporter of the platform; the archive layout is described in
 * Genesis\Component\Outline\OutlineArchive). Html\Import imports it.
 *
 * @package Genesis\Admin\Controller\Html
 */
class Export extends HtmlController
{
    protected array $httpVerbs = [
        'GET' => [
            '/' => 'index',
        ],
    ];

    /**
     * @return never
     */
    public function index(): never
    {
        $this->authorizeExport();

        $archive = $this->createArchive();

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $archive['name'] . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($archive['file']));

        @ob_end_clean();
        flush();

        readfile($archive['file']);
        unlink($archive['file']);
        if (is_file($archive['reserved'])) {
            unlink($archive['reserved']);
        }

        exit;
    }

    /**
     * The export needs the platform feature (the platforms without an outline export answer 403)
     * and the file manager permission: the archive holds the whole configuration of the site.
     */
    protected function authorizeExport(): void
    {
        if (!$this->container['platform']->has('outline_export') || !method_exists(Exporter::class, 'all')) {
            throw new \RuntimeException('Outline export is not available on this platform.', 403);
        }

        if (!$this->authorize('filemanager.manage')) {
            $this->forbidden();
        }

        if (!\class_exists('ZipArchive')) {
            throw new \RuntimeException('Please enable PHP ZIP extension to use this feature.', 500);
        }
    }

    /**
     * Writes the export archive to a temporary file.
     *
     * @return array{file: string, name: string, reserved: string} the file, the name to download it as
     *         and the empty file that reserved the temporary name (removed with the file)
     */
    protected function createArchive(): array
    {
        $exporter = new Exporter;
        $exported = $exporter->all();

        $theme = \preg_replace('/[^A-Za-z0-9_.-]+/', '-', (string) ($exported['export']['theme']['name'] ?? '')) ?: 'genesis';
        $zipname = $theme . '-export.zip';
        // tempnam() creates the (empty) file: the zip file is written next to it.
        $tmpfile = (string) tempnam(sys_get_temp_dir(), 'zip');
        $tmpname = $tmpfile . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($tmpname, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create the export file.', 500);
        }

        $zip->addFromString("export.yaml", Yaml::dump($exported['export'], 10, 2));
        unset($exported['export']);

        foreach ($exported['positions'] as $key => $position) {
            foreach ($position['items'] as $module => $data) {
                $zip->addFromString("positions/{$key}/{$module}.yaml", Yaml::dump($data, 10, 2));
            }

            $position['ordering'] = array_keys($position['items']);
            unset($position['items']);

            $zip->addFromString("positions/{$key}.yaml", Yaml::dump($position, 10, 2));
        }

        foreach ($exported['outlines'] as $outline => &$data) {
            if (!empty($data['config'])) {
                foreach ($data['config'] as $name => $config) {
                    if (\in_array($name, ['particles', 'page'])) {
                        foreach ($config as $sub => $subconfig) {
                            $zip->addFromString("outlines/{$outline}/{$name}/{$sub}.yaml", Yaml::dump($subconfig, 10, 2));
                        }
                    } else {
                        $zip->addFromString("outlines/{$outline}/{$name}.yaml", Yaml::dump($config, 10, 2));
                    }
                }
            }
            unset($data['config']);
        }
        unset($data);

        $zip->addFromString("outlines/outlines.yaml", Yaml::dump($exported['outlines'], 10, 2));

        foreach ($exported['menus'] as $menu => $data) {
            $zip->addFromString("menus/{$menu}.yaml", Yaml::dump($data, 10, 2));
        }

        foreach ($exported['content'] as $id => $data) {
            $zip->addFromString("content/{$id}.yaml", Yaml::dump($data, 10, 2));
        }

        if (!empty($exported['categories'])) {
            $zip->addFromString("content/categories.yaml", Yaml::dump($exported['categories'], 10, 2));
        }

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];

        foreach ($exported['files'] as $stream => $files) {
            foreach ($files as $path => $uri) {
                $filename = $locator->findResource($uri);

                if (is_string($filename) && is_file($filename)) {
                    $zip->addFile($filename, "files/{$stream}/{$path}");
                }
            }

        }

        // Platform-specific files supplied by the platform exporter
        // (e.g. Joomla's joomla/mysql/custom.sql).
        foreach ((array) ($exported['archive'] ?? []) as $path => $content) {
            if (is_string($content) && $content !== '') {
                $zip->addFromString((string) $path, $content);
            }
        }

        $zip->close();

        return ['file' => $tmpname, 'name' => $zipname, 'reserved' => $tmpfile];
    }
}
