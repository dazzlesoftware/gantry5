<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Component\File\CompiledYamlFile;
use Genesis\Framework\Genesis;
use Genesis\Framework\Platform;
use PHPUnit\Framework\TestCase;

/**
 * Boots a fresh Genesis container on the test platform for every test, with
 * a temporary site folder:
 *
 *   theme/config/<outline>/...   outline configuration (genesis-config://)
 *   theme/layouts/...            layout presets (genesis-layouts://)
 *   cache/                       compiled files (genesis-cache://)
 */
abstract class IntegrationTestCase extends TestCase
{
    protected string $site;
    protected Genesis $genesis;

    protected function setUp(): void
    {
        $this->site = str_replace('\\', '/', sys_get_temp_dir()) . '/genesis-test-' . bin2hex(random_bytes(6));
        foreach (['cache', 'themes', 'theme/config/default', 'theme/layouts', 'media'] as $folder) {
            mkdir($this->site . '/' . $folder, 0777, true);
        }

        Platform::$site = $this->site;
        $this->genesis = Genesis::restart();
        $this->genesis['streams']->register();

        // Set by the platform routers at runtime.
        CompiledYamlFile::$defaultCachePath = $this->site . '/cache/compiled/yaml';
    }

    protected function tearDown(): void
    {
        if (is_dir($this->site)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->site, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->site);
        }
    }

    /**
     * Writes a file into the temporary site folder.
     */
    protected function siteFile(string $path, string $contents): string
    {
        $file = $this->site . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, $contents);

        return $file;
    }
}
