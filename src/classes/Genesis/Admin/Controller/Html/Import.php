<?php
declare(strict_types=1);

// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html;

use Genesis\Component\Admin\HtmlController;
use Genesis\Component\Filesystem\Folder;
use Genesis\Component\Filesystem\PathGuard;
use Genesis\Component\Outline\OutlineArchive;
use Genesis\Framework\Importer;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * Class Import
 * @package Genesis\Admin\Controller\Html
 */
class Import extends HtmlController
{
    protected array $httpVerbs = [
        'GET' => [
            '/'                 => 'index',
        ],
        'POST' => [
            '/'                 => 'import',
        ]
    ];

    /**
     * @return string
     */
    public function index(): string
    {
        $this->assertImportAvailable();

        // Importing writes outlines and files: same permission as the file manager.
        if (!$this->authorize('filemanager.manage')) {
            throw new \RuntimeException('Forbidden', 403);
        }

        return $this->render('@genesis-admin/pages/import/import.html.twig', $this->params);
    }

    /**
     * @return string
     */
    public function import(): string
    {
        $this->assertImportAvailable();

        if (!$this->authorize('filemanager.manage')) {
            throw new \RuntimeException('Forbidden', 403);
        }

        // WordPress nonce; the other platforms' routers check their token for every POST request.
        if (function_exists('check_admin_referer')) {
            \check_admin_referer('genesis-layout-manager');
        }

        // The upload comes from the request object: phpBB disables $_FILES (Framework\Request).
        $upload = $this->request->files['file'] ?? null;
        if (!\is_array($upload) || !isset($upload['error']) || \is_array($upload['error'])) {
            throw new \RuntimeException('No file sent', 400);
        }

        switch ($upload['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                throw new \RuntimeException('No file sent', 400);
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new \RuntimeException('Exceeded filesize limit.', 400);
            default:
                throw new \RuntimeException('Unknown upload error', 400);
        }

        if (empty($upload['tmp_name']) || !is_string($upload['tmp_name'])) {
            throw new \RuntimeException('No file sent', 400);
        }

        $filename = $upload['tmp_name'];

        if (!$this->isUploadedFile($filename)) {
            throw new \RuntimeException('No file sent', 400);
        }

        $zip = new \ZipArchive;
        if ($zip->open($filename) !== true) {
            throw new \RuntimeException('Uploaded file is not Genesis export file', 400);
        }

        $manifest = $zip->getFromName('export.yaml');
        try {
            $export = is_string($manifest) ? Yaml::parse($manifest) : null;
        } catch (\Exception $e) {
            $export = null;
        }
        if (!OutlineArchive::isManifest($export)) {
            $zip->close();
            throw new \RuntimeException('Uploaded file is not Genesis export file', 400);
        }

        // Reject entries that would be extracted outside the import folder (absolute paths,
        // drive letters, '..' segments, NUL bytes), symbolic links and archives that are too
        // large before anything is written.
        try {
            PathGuard::assertSafeArchive($zip);
            OutlineArchive::assertArchiveLimits($zip);
        } catch (\RuntimeException $e) {
            $zip->close();
            throw $e;
        }

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];

        $folder = $locator->findResource('genesis-cache://import', true, true);
        if (!is_string($folder) || $folder === '') {
            throw new \RuntimeException('Unable to create the import cache folder', 500);
        }
        if (is_dir($folder)) Folder::delete($folder);
        $extracted = $zip->extractTo($folder);
        $zip->close();

        try {
            if (!$extracted) {
                throw new \RuntimeException('Invalid export file.', 400);
            }

            // Grav: "pages" converts the menus and articles of a Joomla archive to pages.
            // WordPress: "widget_copies" adds the widgets of the archive as new widgets.
            $importer = new Importer($folder, [
                'pages' => (bool) $this->request->post->get('pages'),
                'widget_copies' => (bool) $this->request->post->get('widget_copies'),
            ]);
            $result = $importer->all();
        } finally {
            // Also after a failed import: nothing of the archive stays in the cache.
            if (is_dir($folder)) Folder::delete($folder);
        }

        $this->params['success'] = true;
        // What was done with the widgets of the archive (WordPress).
        $this->params['widget_report'] = static::widgetReport(is_array($result['widgets'] ?? null) ? $result['widgets'] : []);

        return $this->render('@genesis-admin/pages/import/import.html.twig', $this->params);
    }

    /**
     * The platforms without an outline import (the platform feature outline_import) answer 403
     * with a message; the administration does not link to the page there.
     */
    protected function assertImportAvailable(): void
    {
        if (!$this->container['platform']->has('outline_import') || !method_exists(Importer::class, 'all')) {
            throw new \RuntimeException('Outline import is not available on this platform.', 403);
        }
    }

    /**
     * The number of imported widgets per action (created, updated, unchanged, modified, conflict,
     * copied), for the summary of the Import page.
     *
     * @param array<mixed> $widgets
     * @return array<string, int>
     */
    protected static function widgetReport(array $widgets): array
    {
        $report = [];
        foreach ($widgets as $widget) {
            $action = is_array($widget) && is_string($widget['action'] ?? null) ? $widget['action'] : null;
            if ($action !== null && preg_match('/^[a-z]+$/', $action)) {
                $report[$action] = ($report[$action] ?? 0) + 1;
            }
        }

        return $report;
    }

    /**
     * @param string $filename
     * @return bool
     */
    protected function isUploadedFile(string $filename): bool
    {
        return is_uploaded_file($filename);
    }
}
