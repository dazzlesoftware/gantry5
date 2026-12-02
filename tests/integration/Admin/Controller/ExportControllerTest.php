<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Exporter;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The outline export ("export", Html\Export) with the shared Framework\Exporter: the export
 * manifest (Genesis version, platform and theme details) and the zip file the page sends.
 *
 * The shared Exporter exports no outlines, positions, menus or content (each CMS has its own
 * Exporter); the page streams the zip file and ends the PHP process (exit), so it runs in its
 * own process (fixtures/export-request.php) and its zip file is read from the output.
 */
final class ExportControllerTest extends IntegrationTestCase
{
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
            'Genesis' => ['version' => GENESIS_VERSION, 'format' => 1],
            'platform' => ['name' => 'default', 'version' => '0.0'],
            'theme' => [
                'name' => 'test', 'title' => 'Test Theme', 'version' => '1.2.3', 'date' => 'December 1, 2026',
                'author' => ['name' => 'Someone'], 'copyright' => '(C) 2026', 'license' => 'GPLv3',
            ],
        ], $exported['export']);

        // Nothing else on the shared platform.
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
        self::assertSame(['Genesis', 'platform', 'theme'], array_keys($manifest));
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
