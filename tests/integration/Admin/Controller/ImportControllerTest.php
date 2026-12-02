<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Controller\Html\Import;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The outline import page ("import", Html\Import): the upload form, the upload errors and the
 * checks of the archive before it is extracted. tests/integration/Security/ImportSecurityTest
 * covers the permission and the unsafe archive entries.
 *
 * The import itself needs the platform's Genesis\Framework\Importer: the shared code and Joomla
 * have none, so the import cannot complete there (docs/testing/KNOWN_ISSUES.md, "Outline import
 * and export"). The test platform shows how far a valid archive gets.
 */
final class ImportControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    /** @var array<string, mixed> */
    private array $files = [];

    protected function setUp(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        parent::setUp();
        $this->files = $_FILES;
        $this->nextRequest();
    }

    protected function tearDown(): void
    {
        $_FILES = $this->files;

        parent::tearDown();
    }

    public function testTheImportPageShowsTheUploadForm(): void
    {
        $html = $this->adminRequest('GET', 'import')->getContent();

        self::assertStringContainsString('<div id="import">', $html);
        self::assertStringContainsString('enctype="multipart/form-data"', $html);
        self::assertStringContainsString('name="file"', $html);
        self::assertStringContainsString('accept=".zip"', $html);
        self::assertStringNotContainsString('alert-success', $html);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function uploadErrors(): array
    {
        return [
            'no file' => [null, 'No file sent'],
            'not an array' => ['file.zip', 'No file sent'],
            'no error value' => [['name' => 'x.zip', 'tmp_name' => 'x'], 'No file sent'],
            'several files' => [['name' => ['x.zip'], 'tmp_name' => ['x'], 'error' => [UPLOAD_ERR_OK]], 'No file sent'],
            'nothing uploaded' => [['error' => UPLOAD_ERR_NO_FILE], 'No file sent'],
            'too big for PHP' => [['error' => UPLOAD_ERR_INI_SIZE], 'Exceeded filesize limit.'],
            'too big for the form' => [['error' => UPLOAD_ERR_FORM_SIZE], 'Exceeded filesize limit.'],
            'partial upload' => [['error' => UPLOAD_ERR_PARTIAL], 'Unknown upload error'],
            'no temporary file' => [['error' => UPLOAD_ERR_OK, 'tmp_name' => ''], 'No file sent'],
            'temporary file name not a string' => [['error' => UPLOAD_ERR_OK, 'tmp_name' => 5], 'No file sent'],
        ];
    }

    /**
     * @dataProvider uploadErrors
     */
    public function testUploadErrors(mixed $file, string $message): void
    {
        $_FILES = $file === null ? [] : ['file' => $file];

        $this->assertImportError(400, $message);
    }

    public function testOnlyUploadedFilesAreImported(): void
    {
        // A file of the server (not uploaded in this request) is never read: the real controller.
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive(['export.yaml' => "genesis:\n  version: 1\n"]), 'error' => UPLOAD_ERR_OK]];

        $this->assertAdminError(400, 'POST', 'import', [], 'html', 'No file sent');
    }

    /**
     * @return array<string, array{array<string, string>|string}>
     */
    public static function notExports(): array
    {
        return [
            'not a zip file' => ['not a zip file'],
            'no manifest' => [['readme.txt' => 'x']],
            'invalid manifest' => [['export.yaml' => "genesis: [unclosed\n"]],
            'manifest without genesis' => [['export.yaml' => "gantry:\n  version: 5\n"]],
            'manifest not a map' => [['export.yaml' => 'genesis']],
        ];
    }

    /**
     * @dataProvider notExports
     * @param array<string, string>|string $contents
     */
    public function testFilesThatAreNotGenesisExportsAreRefused(array|string $contents): void
    {
        $file = is_array($contents) ? $this->archive($contents) : $this->siteFile('upload.zip', $contents);
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK]];

        $this->assertImportError(400, 'Uploaded file is not Genesis export file');
        self::assertDirectoryDoesNotExist($this->importFolder(), 'Nothing was extracted.');
    }

    public function testAValidArchiveIsExtractedForThePlatformImporter(): void
    {
        $file = $this->archive(['export.yaml' => "genesis:\n  version: 1\n", 'outlines/outlines.yaml' => "blog:\n  title: Blog\n"]);
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK]];
        // A previous import left files behind: the folder is emptied first.
        $folder = $this->importFolder();
        mkdir($folder, 0777, true);
        file_put_contents("{$folder}/stale.yaml", 'stale');

        if (class_exists('Genesis\Framework\Importer')) {
            self::markTestSkipped('This platform has an Importer: the e2e suite covers the import.');
        }

        // Known issue: no Importer on this platform, the import stops after the extraction.
        try {
            $this->import();
            self::fail('The import needs the platform Importer.');
        } catch (\Error $e) {
            self::assertStringContainsString('Genesis\Framework\Importer', $e->getMessage());
        }

        self::assertFileDoesNotExist("{$folder}/stale.yaml");
        self::assertStringEqualsFile("{$folder}/outlines/outlines.yaml", "blog:\n  title: Blog\n");
    }

    /**
     * The folder the archives are extracted to (genesis-cache://import).
     */
    private function importFolder(): string
    {
        $folder = $this->genesis['locator']->findResource('genesis-cache://import', true, true);
        self::assertIsString($folder);
        self::assertStringStartsWith(str_replace('\\', '/', $this->site), str_replace('\\', '/', $folder));

        return $folder;
    }

    /**
     * @param array<string, string> $entries
     */
    private function archive(array $entries): string
    {
        $file = $this->site . '/upload-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file, \ZipArchive::CREATE));
        foreach ($entries as $name => $contents) {
            self::assertTrue($zip->addFromString($name, $contents), $name);
        }
        self::assertTrue($zip->close());

        return $file;
    }

    /**
     * POST import with the test files accepted as uploaded files.
     */
    private function import(): string
    {
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('POST');

        $controller = new UploadedImport($this->genesis);

        return (string) $controller->execute('POST', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);
    }

    private function assertImportError(int $code, string $message): void
    {
        try {
            $this->import();
            self::fail("The import should fail with {$code}: {$message}");
        } catch (\RuntimeException $e) {
            self::assertSame($code, $e->getCode(), $e->getMessage());
            self::assertSame($message, $e->getMessage());
        }
    }
}

/**
 * Accepts the test archives as uploaded files.
 */
final class UploadedImport extends Import
{
    protected function isUploadedFile(string $filename): bool
    {
        return is_file($filename);
    }
}
