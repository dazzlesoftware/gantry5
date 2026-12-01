<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Security;

use Genesis\Admin\Controller\Html\Import;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Outline import hardening (ported from the Gantry 5.6.6 security fixes, upstream 10906f2a9 and
 * acf718a85): only file managers may import, and archives with entries that would be extracted
 * outside the import folder are refused before anything is written.
 */
final class ImportSecurityTest extends IntegrationTestCase
{
    /** @var array<string,mixed> */
    private array $backup = [];

    protected function setUp(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        parent::setUp();

        $this->backup = ['files' => $_FILES];
    }

    protected function tearDown(): void
    {
        $_FILES = $this->backup['files'];

        parent::tearDown();
    }

    /**
     * @param array<string,string> $entries
     */
    private function upload(array $entries): string
    {
        $file = $this->site . '/upload-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file, \ZipArchive::CREATE));
        foreach ($entries as $name => $contents) {
            self::assertTrue($zip->addFromString($name, $contents), $name);
        }
        $zip->close();

        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)]];

        return $file;
    }

    /**
     * @return array<string,array{string}>
     */
    public static function unsafeEntries(): array
    {
        return [
            'dot dot' => ['../evil.php'],
            'nested dot dot' => ['outlines/../../evil.php'],
            'absolute' => ['/evil.php'],
            'windows drive' => ['C:/evil.php'],
            'backslash dot dot' => ['outlines\\..\\..\\evil.php'],
        ];
    }

    /**
     * @dataProvider unsafeEntries
     */
    public function testArchivesWithUnsafeEntriesAreRefusedBeforeExtraction(string $entry): void
    {
        $this->upload(['export.yaml' => "genesis:\n  version: 1\n", $entry => '<?php echo "owned";']);

        $import = new TestImport($this->genesis);
        try {
            $import->import();
            self::fail('Imported an archive with ' . $entry);
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('Invalid export file.', $e->getMessage());
        }

        // Nothing was extracted.
        $folder = $this->genesis['locator']->findResource('genesis-cache://import', true, true);
        self::assertDirectoryDoesNotExist($folder);
        self::assertFileDoesNotExist($this->site . '/cache/evil.php');
        self::assertFileDoesNotExist($this->site . '/evil.php');
    }

    public function testArchivesWithoutExportManifestAreRefused(): void
    {
        $this->upload(['readme.txt' => 'not an export']);

        $this->expectExceptionCode(400);
        (new TestImport($this->genesis))->import();
    }

    public function testImportNeedsTheFileManagerPermission(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== 'filemanager.manage';
            }
        };

        $this->upload(['export.yaml' => "genesis:\n  version: 1\n", '../evil.php' => '<?php']);

        foreach (['index', 'import'] as $action) {
            try {
                (new TestImport($this->genesis))->{$action}();
                self::fail("{$action} without permission");
            } catch (\RuntimeException $e) {
                self::assertSame(403, $e->getCode(), $action);
            }
        }
    }
}

/**
 * Accepts the test archive as an uploaded file.
 */
final class TestImport extends Import
{
    protected function isUploadedFile(string $filename): bool
    {
        return is_file($filename);
    }
}
