<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Exporter;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The outline export ("export", Html\Export) with the shared Framework\Exporter (Grav, phpBB):
 * the export manifest (Genesis version, platform and theme details), the outlines, menu settings,
 * positions and media files of the site, and the zip file the page sends.
 *
 * The page streams the zip file and ends the PHP process (exit), so it runs in its own process
 * (fixtures/export-request.php) and its zip file is read from the output; the contents of the
 * archive are checked in this process (OutlineSite::exportArchive()). ImportControllerTest
 * imports the archives again.
 */
final class ExportControllerTest extends IntegrationTestCase
{
    use DrivesAdmin;
    use OutlineSite;
    use RendersAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => [
            'name' => 'Test Theme', 'version' => '1.2.3', 'date' => 'December 1, 2026',
            'author' => ['name' => 'Someone'], 'copyright' => '(C) 2026', 'license' => 'GPLv3',
        ]], 10));
        $this->bootTheme();
    }

    public function testTheExportManifest(): void
    {
        $exported = (new Exporter())->all();

        self::assertSame([
            'genesis' => ['version' => GENESIS_VERSION, 'format' => 1],
            'platform' => ['name' => 'test', 'version' => '1.0.0'],
            'theme' => [
                'name' => 'test', 'title' => 'Test Theme', 'version' => '1.2.3', 'date' => 'December 1, 2026',
                'author' => ['name' => 'Someone'], 'copyright' => '(C) 2026', 'license' => 'GPLv3', 'updates' => null,
            ],
        ], $exported['export']);

        // Nothing else on an empty site (its base outline has no configuration files).
        unset($exported['export']);
        self::assertSame(['outlines' => [], 'positions' => [], 'menus' => [], 'content' => [], 'categories' => [], 'files' => []], $exported);
    }

    public function testTheSharedExporterHasNoOutlineAssignments(): void
    {
        $exporter = new Exporter();

        self::assertSame([], $exporter->getOutlineAssignments('default'));
        self::assertSame([], $exporter->getOutlineAssignments(46));
        self::assertSame([], $exporter->positions(false));
    }

    public function testTheExportPageSendsAZipFile(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        $zip = $this->export();

        $archive = new \ZipArchive();
        self::assertTrue($archive->open($zip));
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = $archive->getNameIndex($i);
        }
        self::assertSame(['export.yaml', 'outlines/outlines.yaml'], $names);

        $manifest = Yaml::parse((string) $archive->getFromName('export.yaml'));
        self::assertSame(['genesis', 'platform', 'theme'], array_keys($manifest));
        self::assertSame('test', $manifest['theme']['name']);
        self::assertSame('1.2.3', $manifest['theme']['version']);
        self::assertSame([], Yaml::parse((string) $archive->getFromName('outlines/outlines.yaml')));
        $archive->close();
    }

    /**
     * Regression: the empty file tempnam() created for the zip file was never removed (the zip
     * file was written next to it, with ".zip" added): every export left a file in the
     * temporary folder.
     */
    public function testTheExportLeavesNoTemporaryFiles(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        $this->export();

        self::assertSame([], array_values(array_diff((array) scandir($this->site . '/tmp'), ['.', '..'])));
    }

    public function testTheArchiveHasTheOutlinesMenusPositionsAndMediaFiles(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        $files = $this->outlineSite();
        $this->bootTheme();
        $this->positionsStream();

        $entries = self::zipEntries($this->exportArchive());

        self::assertSame([
            'export.yaml',
            'files/genesis-media/images/logo.png',
            'files/genesis-theme/images/bg.jpg',
            'menus/mainmenu.yaml',
            'outlines/blog/assignments.yaml',
            'outlines/blog/index.yaml',
            'outlines/blog/layout.yaml',
            'outlines/blog/particles/menu.yaml',
            'outlines/default/page/head.yaml',
            'outlines/default/particles/logo.yaml',
            'outlines/default/styles.yaml',
            'outlines/outlines.yaml',
            'positions/header.yaml',
            'positions/header/logo.yaml',
        ], array_keys($entries), 'Referenced media files only: not missing, outside the streams, executable or other files.');

        foreach ($files as $path => $data) {
            if (str_starts_with($path, 'theme/config/menu/')) {
                self::assertSame(['config' => $data], Yaml::parse($entries['menus/' . basename($path)]), $path);
            } elseif (str_starts_with($path, 'theme/config/')) {
                self::assertSame($data, Yaml::parse($entries['outlines/' . substr($path, strlen('theme/config/'))]), $path);
            }
        }
        self::assertSame(
            ['default' => ['title' => 'Default', 'preset' => null], 'blog' => ['title' => 'Blog', 'preset' => 'default']],
            Yaml::parse($entries['outlines/outlines.yaml'])
        );
        self::assertSame(['title' => 'Header', 'ordering' => ['logo']], Yaml::parse($entries['positions/header.yaml']));
        self::assertSame(Yaml::parseFile($this->site . '/positions/header/logo.yaml'), Yaml::parse($entries['positions/header/logo.yaml']));
        self::assertSame(static::png(), $entries['files/genesis-media/images/logo.png']);
        self::assertSame('test', Yaml::parse($entries['export.yaml'])['platform']['name']);
    }

    public function testTheExportOfARealThemeHasItsOutlinesWithTheSiteOverrides(): void
    {
        $this->bootTheme('default', 'nectarion');
        // The site's configuration overrides the theme's (genesis-config://: the site, then the theme).
        $this->siteFile('theme/config/default/particles/logo.yaml', Yaml::dump(['text' => 'Site logo']));

        $exported = (new Exporter())->all();

        self::assertSame(['text' => 'Site logo'], $exported['outlines']['default']['config']['particles/logo']);
        $theme = Yaml::parseFile(GENESIS_ROOT . '/themes/nectarion/common/config/default/particles/copyright.yaml') ?? [];
        self::assertSame($theme, $exported['outlines']['default']['config']['particles/copyright'], 'The theme configuration that the site does not override.');
    }

    public function testParticlePositionsOnly(): void
    {
        $this->outlineSite();
        $this->siteFile('positions/header/custom.yaml', Yaml::dump(['title' => 'Custom', 'type' => 'custom']));
        $this->bootTheme();
        $this->positionsStream();

        $exporter = new Exporter();

        self::assertSame(['logo', 'custom'], array_keys($exporter->positions()['header']['items']), 'The ordering, then the other modules.');
        self::assertSame(['logo'], array_keys($exporter->positions(false)['header']['items']));
    }

    public function testTheExportNeedsTheFileManagerPermission(): void
    {
        // A real theme gives the layout presets of the outlines page.
        $this->nextRequest('default', 'nectarion');
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== 'filemanager.manage';
            }
        };

        $this->assertAdminError(403, 'GET', 'export', [], 'html', 'Forbidden');
        self::assertStringNotContainsString('data-genesis-outline-export', $this->adminRequest('GET', 'configurations')->getContent(), 'No export button.');
    }

    public function testPlatformsWithoutAnOutlineExportAnswer403(): void
    {
        // A real theme gives the layout presets of the outlines page.
        $this->nextRequest('default', 'nectarion');
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            protected array $features = ['outline_import' => true];
        };

        $this->assertAdminError(403, 'GET', 'export', [], 'html', 'Outline export is not available on this platform.');

        $outlines = $this->adminRequest('GET', 'configurations')->getContent();
        self::assertStringNotContainsString('data-genesis-outline-export', $outlines, 'No export button.');
        self::assertStringContainsString('data-genesis-outline-import', $outlines);
    }

    public function testTheOutlinesPageLinksToTheExportAndImport(): void
    {
        // A real theme gives the layout presets of the outlines page.
        $this->nextRequest('default', 'nectarion');

        $html = $this->adminRequest('GET', 'configurations')->getContent();

        self::assertMatchesRegularExpression('#<a class="button" href="[^"]*export[^"]*" data-genesis-outline-export download>#', $html);
        self::assertMatchesRegularExpression('#<a class="button" href="[^"]*import[^"]*" data-genesis-outline-import>#', $html);
    }

    /**
     * Runs the Export page in its own PHP process.
     *
     * @return string the zip file it sent
     */
    private function export(): string
    {
        // The temporary folder of the process (sys_get_temp_dir()): TMP on Windows, TMPDIR elsewhere.
        $tmp = $this->site . '/tmp';
        if (!is_dir($tmp)) {
            mkdir($tmp);
        }
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/fixtures/export-request.php', $this->site],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['TMP' => $tmp, 'TEMP' => $tmp, 'TMPDIR' => $tmp] + getenv()
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        self::assertSame(0, $status, "The Export page ends the process normally.\n{$errors}");
        self::assertSame('', $errors);
        self::assertStringStartsWith("PK\x03\x04", $output, 'A zip file.');

        return $this->siteFile('export.zip', $output);
    }
}
