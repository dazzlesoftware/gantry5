<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Controller\Html\Import;
use Genesis\Component\Outline\OutlineArchive;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The outline import page ("import", Html\Import) with the shared Framework\Importer (Grav,
 * phpBB): the upload form, the upload errors, the checks of the archive before it is extracted
 * (size, symbolic links) and before anything is written (structure, YAML, media files), and the
 * import of the archives of the Export page (ExportControllerTest): outlines, menu settings,
 * positions and media files are restored. tests/integration/Security/ImportSecurityTest covers
 * the permission and the unsafe archive entries; WordpressImportExportTest the WordPress import.
 */
final class ImportControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;
    use OutlineSite;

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
        self::assertStringNotContainsString('name="pages"', $html, 'The page conversion is a Grav option.');
        foreach (['menus', 'assignments', 'sql'] as $option) {
            self::assertStringNotContainsString("name=\"{$option}\"", $html, 'The menus, assignments and SQL are Joomla options.');
        }
    }

    public function testPlatformsThatConvertPagesOfferTheOption(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            protected array $features = ['outline_import' => true, 'outline_import_pages' => true];
        };

        $html = $this->adminRequest('GET', 'import')->getContent();

        self::assertMatchesRegularExpression('#<input type="checkbox" id="genesis-import-pages" name="pages" value="1"[^>]*>#', $html);
        self::assertStringNotContainsString('id="genesis-import-pages" name="pages" value="1" checked', $html, 'Off unless chosen: it replaces all pages.');
        self::assertStringContainsString('<label for="genesis-import-pages">Convert the Joomla menus and articles to pages</label>', $html);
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

    public function testAValidArchiveIsExtractedAndImported(): void
    {
        $file = $this->archive([
            'export.yaml' => "genesis:\n  version: 1\nplatform:\n  name: test\n",
            'outlines/outlines.yaml' => "blog:\n  title: Blog\n",
            'outlines/blog/index.yaml' => "name: blog\n",
        ]);
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK]];
        // A previous import left files behind: the folder is emptied first.
        $folder = $this->importFolder();
        mkdir($folder, 0777, true);
        file_put_contents("{$folder}/stale.yaml", 'stale');

        $html = $this->import();

        self::assertStringContainsString('alert-success', $html);
        self::assertStringEqualsFile($this->site . '/theme/config/blog/index.yaml', "name: blog\n");
        self::assertDirectoryDoesNotExist($folder, 'The extracted archive is removed after the import.');
    }

    public function testExportAndImportRestoreTheOutlinesMenusPositionsAndFiles(): void
    {
        $files = $this->outlineSite();
        $this->nextRequest();
        $this->positionsStream();
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->exportArchive(), 'error' => UPLOAD_ERR_OK]];

        // Changes after the export: all of them are undone by the import.
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['base' => ['background' => '#000000']]));
        $this->removeSitePath('theme/config/blog');
        $this->siteFile('theme/config/stale/index.yaml', Yaml::dump(['name' => 'stale']));
        $this->siteFile('theme/config/menu/mainmenu.yaml', Yaml::dump(['settings' => ['title' => 'Changed']]));
        $this->removeSitePath('positions/header');
        $this->siteFile('positions/footer.yaml', Yaml::dump(['title' => 'Footer']));
        $this->removeSitePath('media/images/logo.png');

        $this->nextRequest();
        $this->positionsStream();
        $html = $this->import();

        self::assertStringContainsString('alert-success', $html);
        foreach ($files as $path => $data) {
            self::assertFileExists($this->site . '/' . $path);
            $restored = Yaml::parseFile($this->site . '/' . $path);
            self::assertSame($data, $restored, $path);
        }
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/stale', 'The outlines of the archive replace the outlines of the site.');
        self::assertFileDoesNotExist($this->site . '/positions/footer.yaml', 'The positions of the archive replace the positions of the site.');
        self::assertStringEqualsFile($this->site . '/media/images/logo.png', static::png());
        self::assertDirectoryDoesNotExist($this->importFolder());

        // The site uses the imported configuration.
        $this->nextRequest();
        self::assertSame(['blog' => 'Blog'], $this->genesis['outlines']->user()->toArray());
    }

    public function testArchivesOfAnotherPlatformImportTheOutlinesWithoutAssignmentsMenusAndPositions(): void
    {
        $this->outlineSite();
        $this->nextRequest();
        $this->positionsStream();
        $archive = $this->exportArchive();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($archive));
        $zip->addFromString('export.yaml', Yaml::dump(['genesis' => ['version' => '1.0', 'format' => 1], 'platform' => ['name' => 'joomla']]));
        $zip->close();
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $archive, 'error' => UPLOAD_ERR_OK]];
        $this->removeSitePath('theme/config/blog');
        $this->removeSitePath('theme/config/menu');
        $this->removeSitePath('positions');

        $this->nextRequest();
        $this->positionsStream();
        $this->import();

        self::assertFileExists($this->site . '/theme/config/blog/layout.yaml');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml', 'Assignments refer to pages of the other platform.');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/menu', 'Menus of the other platform.');
        self::assertDirectoryDoesNotExist($this->site . '/positions', 'Module positions of the other platform.');
        self::assertFileExists($this->site . '/media/images/logo.png');
    }

    public function testExportsOfEarlierGenesisVersionsAreImported(): void
    {
        // Their manifest had "Genesis" instead of "genesis".
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive([
            'export.yaml' => "Genesis:\n  version: 1\nplatform:\n  name: default\n",
            'outlines/blog/index.yaml' => "name: blog\n",
        ]), 'error' => UPLOAD_ERR_OK]];

        $this->import();

        self::assertFileExists($this->site . '/theme/config/blog/index.yaml');
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function wrongStructures(): array
    {
        $manifest = "genesis:\n  version: 1\nplatform:\n  name: test\n";

        return [
            'no outlines' => [['export.yaml' => $manifest, 'menus/main.yaml' => "config: {}\n"], 'The export file has no outlines.'],
            'outline file outside an outline' => [['export.yaml' => $manifest, 'outlines/index.yaml' => "name: x\n"], 'The export file has no outlines.'],
            'only files of other types' => [['export.yaml' => $manifest, 'outlines/blog/evil.php' => '<?php'], 'The export file has no outlines.'],
            'invalid outline YAML' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "name: [unclosed\n"], 'Invalid export file.'],
            'outline YAML not a map' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "just text\n"], 'Invalid export file.'],
            'invalid menu YAML' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "name: blog\n", 'menus/main.yaml' => "config: [\n"], 'Invalid export file.'],
            'invalid position YAML' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "name: blog\n", 'positions/header/logo.yaml' => "type: [\n"], 'Invalid export file.'],
        ];
    }

    /**
     * @dataProvider wrongStructures
     * @param array<string, string> $entries
     */
    public function testArchivesWithAWrongStructureChangeNothing(array $entries, string $message): void
    {
        $this->siteFile('theme/config/existing/index.yaml', "name: existing\n");
        $this->siteFile('theme/config/menu/main.yaml', "settings: {}\n");
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive($entries), 'error' => UPLOAD_ERR_OK]];

        $this->assertImportError(400, $message);

        self::assertStringEqualsFile($this->site . '/theme/config/existing/index.yaml', "name: existing\n", 'The outlines of the site are kept.');
        self::assertStringEqualsFile($this->site . '/theme/config/menu/main.yaml', "settings: {}\n");
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/blog');
        self::assertDirectoryDoesNotExist($this->importFolder(), 'The extracted archive is removed after a failed import.');
    }

    public function testOnlySafeMediaFilesAreImported(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>';
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive([
            'export.yaml' => "genesis:\n  version: 1\nplatform:\n  name: test\n",
            'outlines/blog/index.yaml' => "name: blog\n",
            'files/genesis-media/images/ok.png' => static::png(),
            'files/genesis-media/images/ok.svg' => $svg,
            'files/genesis-media/images/script.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>',
            'files/genesis-media/images/shell.php' => '<?php',
            'files/genesis-media/images/shell.php.png' => static::png(),
            'files/genesis-media/images/.htaccess' => 'SetHandler php',
            'files/genesis-media/images/page.html' => '<script></script>',
            'files/genesis-theme/images/ok.jpg' => 'jpeg',
            'files/genesis-theme/config/default/index.png' => static::png(),
            'files/genesis-theme/theme.png' => static::png(),
            'files/genesis-config/blog/evil.png' => static::png(),
            'files/other/evil.png' => static::png(),
        ]), 'error' => UPLOAD_ERR_OK]];

        $this->import();

        self::assertStringEqualsFile($this->site . '/media/images/ok.png', static::png());
        self::assertStringEqualsFile($this->site . '/media/images/ok.svg', $svg);
        self::assertStringEqualsFile($this->site . '/theme/images/ok.jpg', 'jpeg');
        foreach (['media/images/script.svg', 'media/images/shell.php', 'media/images/shell.php.png', 'media/images/.htaccess', 'media/images/page.html', 'theme/config/default/index.png', 'theme/theme.png', 'theme/config/blog/evil.png'] as $path) {
            self::assertFileDoesNotExist($this->site . '/' . $path);
        }
    }

    public function testArchivesThatAreTooLargeAreRefusedBeforeExtraction(): void
    {
        $entries = ['export.yaml' => "genesis:\n  version: 1\n"];
        for ($i = 0; $i <= OutlineArchive::MAX_ARCHIVE_ENTRIES; $i++) {
            $entries["outlines/blog/particles/p{$i}.yaml"] = '';
        }
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive($entries), 'error' => UPLOAD_ERR_OK]];

        $this->assertImportError(400, 'The export file is too large.');
        self::assertDirectoryDoesNotExist($this->importFolder());

        // Highly compressible: a small upload that would fill the disk.
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive([
            'export.yaml' => "genesis:\n  version: 1\n",
            'outlines/blog/index.yaml' => str_repeat(' ', OutlineArchive::MAX_ARCHIVE_SIZE),
        ]), 'error' => UPLOAD_ERR_OK]];
        self::assertLessThan(1024 * 1024, filesize($_FILES['file']['tmp_name']));

        $this->assertImportError(400, 'The export file is too large.');
        self::assertDirectoryDoesNotExist($this->importFolder());
    }

    public function testArchivesWithSymbolicLinksAreRefused(): void
    {
        $file = $this->archive(['export.yaml' => "genesis:\n  version: 1\n", 'outlines/blog/index.yaml' => "name: blog
"]);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file));
        // A Unix symbolic link (S_IFLNK | 0777): extracted as a link to its contents on some systems.
        self::assertTrue($zip->setExternalAttributesName('outlines/blog/index.yaml', \ZipArchive::OPSYS_UNIX, (0120777 << 16)));
        self::assertTrue($zip->close());
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK]];

        $this->assertImportError(400, 'Invalid export file.');
        self::assertDirectoryDoesNotExist($this->importFolder());
    }

    public function testPlatformsWithoutAnOutlineImportAnswer403(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            protected array $features = ['outline_export' => true];
        };
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->archive(['export.yaml' => "genesis:\n  version: 1\n", 'outlines/blog/index.yaml' => "name: blog\n"]), 'error' => UPLOAD_ERR_OK]];

        $this->assertAdminError(403, 'GET', 'import', [], 'html', 'Outline import is not available on this platform.');
        $this->assertImportError(403, 'Outline import is not available on this platform.');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/blog');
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
