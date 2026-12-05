<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Component\Config\Config;
use Genesis\Component\Content\Document\HtmlDocument;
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
        // ScssCompiler::compile() calls set_time_limit(120): after a test compiled SCSS, the
        // rest of the run had 120 seconds and a full integration run was killed. No limit per test.
        set_time_limit(0);

        // Inside the repository (git-ignored, outside the test folders PHPUnit scans): real platforms give stream paths relative to
        // GENESIS_ROOT, and url() only resolves paths below it.
        $this->site = GENESIS_ROOT . '/tests/.sites/' . bin2hex(random_bytes(6));
        foreach (['cache', 'themes', 'theme/config/default', 'theme/layouts', 'media'] as $folder) {
            mkdir($this->site . '/' . $folder, 0777, true);
        }

        // Theme details of the test theme (admin pages show its title and version).
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test\n  title: Test Theme\n  version: 1.0.0\n");

        Platform::$site = $this->site;
        Platform::$theme = null;
        Platform::$cache = null;
        Platform::$media = null;
        Platform::$testFeatures = [];
        Platform::$deniedActions = [];
        $this->genesis = Genesis::restart();

        // Debug mode: errors that the templates normally turn into a message ({% try %}) are
        // thrown, so tests see them. Development mode: no static particle HTML cache.
        $this->genesis['global'] = static fn () => new Config([
            'debug' => true,
            'production' => false,
            'use_media_folder' => false,
            'asset_timestamps' => false,
            'compile_yaml' => true,
            'compile_twig' => true,
            'offline_message' => '',
        ]);
        $this->genesis['streams']->register();

        // Set by the platform routers at runtime.
        CompiledYamlFile::$defaultCachePath = $this->site . '/cache/compiled/yaml';

        // No "?<mtime>" on asset URLs: it is added to files changed in the last week, so the
        // output depended on file dates (a fresh clone or checkout has only new files).
        // Tests of the timestamps enable it (HtmlDocumentTest).
        HtmlDocument::$timestamp_age = 0;
    }

    protected function tearDown(): void
    {
        HtmlDocument::$timestamp_age = (int) (new \ReflectionProperty(HtmlDocument::class, 'timestamp_age'))->getDefaultValue();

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

        // PHPUnit keeps every finished test object until the end of the run: without this, each
        // test kept its whole container (Twig environment, blueprints, configuration) and a full
        // integration run exhausted the 1 GB memory limit.
        unset($this->genesis);
    }

    public static function tearDownAfterClass(): void
    {
        // Caches of the test helpers, shared by the tests of a class (the same stylesheets at every width).
        CssCascade::clearCache();
        BackgroundImages::clearCache();
        IconFonts::clearCache();

        parent::tearDownAfterClass();
    }

    /**
     * Boots the test theme (theme folder of the temporary site, shared genesis-core
     * engine) with the given outline as the current configuration.
     *
     * @param string|null $theme a real theme to use (e.g. "nectarion"): its particles,
     *                           layouts, blueprints and configuration come from themes/<name>/common
     */
    protected function bootTheme(string $outline = 'default', ?string $theme = null): TestTheme
    {
        if ($theme !== null) {
            Platform::$theme = "themes/{$theme}/common";
            // Compiled blueprints, configuration and Twig templates of a real theme are shared by
            // its tests (Genesis recompiles changed files): compiling them per test takes ~1.5 s.
            Platform::$cache = GENESIS_ROOT . "/tests/.sites/.cache/{$theme}";
            // Streams are built from the platform paths: rebuild the container with the theme.
            $global = $this->genesis['global'];
            $this->genesis = Genesis::restart();
            $this->genesis['global'] = static fn () => $global;
            $this->genesis['streams']->register();
        }

        $theme = new TestTheme($this->site . '/theme', 'test');
        $this->genesis['theme.name'] = 'test';
        $this->genesis['theme.path'] = $this->site . '/theme';
        $this->genesis['theme'] = $theme;
        $this->genesis['configuration'] = $outline;

        return $theme;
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
