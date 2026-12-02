<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Controller\Html\Import;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The import page and the upload checks of the import (Html\Import) before the archive is
 * extracted.
 */
final class ImportExportBranchCoverageTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    /** @var array<string, mixed> */
    private array $backup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->backup = ['files' => $_FILES];
        $this->bootTheme();
    }

    protected function tearDown(): void
    {
        $_FILES = $this->backup['files'];

        parent::tearDown();
    }

    public function testTheImportPage(): void
    {
        $html = $this->adminRequest('GET', 'import')->getContent();

        self::assertStringContainsString('type="file"', $html, 'The upload form.');
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string}>
     */
    public static function uploadErrors(): array
    {
        return [
            'nothing sent' => [null, 'No file sent'],
            'several files' => [['name' => ['a.zip'], 'tmp_name' => ['x'], 'error' => [0]], 'No file sent'],
            'no error value' => [['name' => 'a.zip'], 'No file sent'],
            'no file' => [['tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE], 'No file sent'],
            'ini size' => [['tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE], 'Exceeded filesize limit.'],
            'form size' => [['tmp_name' => '', 'error' => UPLOAD_ERR_FORM_SIZE], 'Exceeded filesize limit.'],
            'partial' => [['tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL], 'Unknown upload error'],
            'no temporary file' => [['tmp_name' => '', 'error' => UPLOAD_ERR_OK], 'No file sent'],
            'temporary file list' => [['tmp_name' => ['x'], 'error' => UPLOAD_ERR_OK], 'No file sent'],
        ];
    }

    /**
     * @dataProvider uploadErrors
     * @param array<string, mixed>|null $file
     */
    public function testUploadErrors(?array $file, string $message): void
    {
        $_FILES = $file === null ? [] : ['file' => $file];

        try {
            (new LocalImport($this->genesis))->import();
            self::fail('Import accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame($message, $e->getMessage());
        }
    }

    public function testOnlyRealUploadsAreImported(): void
    {
        $_FILES = ['file' => ['tmp_name' => $this->archive(['export.yaml' => "genesis:\n  version: 1\n"]), 'error' => UPLOAD_ERR_OK]];

        // is_uploaded_file(): the file did not come from an HTTP upload.
        $this->expectExceptionMessage('No file sent');
        (new Import($this->genesis))->import();
    }

    /**
     * @return array<string, array{string|null, array<string, string>}>
     */
    public static function notExports(): array
    {
        return [
            'not a zip file' => ['plain text', []],
            'no manifest' => [null, ['readme.txt' => 'x']],
            'invalid manifest' => [null, ['export.yaml' => "genesis: [unclosed\n"]],
            'manifest of something else' => [null, ['export.yaml' => "other:\n  version: 1\n"]],
        ];
    }

    /**
     * @dataProvider notExports
     * @param array<string, string> $entries
     */
    public function testFilesThatAreNotExportsAreRefused(?string $contents, array $entries): void
    {
        $file = $contents !== null ? $this->siteFile('upload.zip', $contents) : $this->archive($entries);
        $_FILES = ['file' => ['tmp_name' => $file, 'error' => UPLOAD_ERR_OK]];

        try {
            (new LocalImport($this->genesis))->import();
            self::fail('Import accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('Uploaded file is not Genesis export file', $e->getMessage());
        }
        self::assertDirectoryDoesNotExist($this->site . '/cache/import');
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
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $file;
    }
}

/**
 * Accepts local files as uploads.
 */
final class LocalImport extends Import
{
    protected function isUploadedFile(string $filename): bool
    {
        return is_file($filename);
    }
}
