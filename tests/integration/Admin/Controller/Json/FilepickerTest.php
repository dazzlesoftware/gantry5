<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Admin\Controller\Json\Filepicker;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The file picker of the image and file fields (Json\Filepicker, "filepicker") driven through
 * the admin router: the picker modal (folders, files, the active folder of the current value,
 * the filter), the subfolder requests, and the errors of uploads, deletes and downloads.
 * tests/integration/Security/FilepickerSecurityTest covers the path containment.
 *
 * Displaying and downloading a file streams it and ends the PHP process (exit): only the
 * refused requests are tested here.
 */
final class FilepickerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var array<string, mixed> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = $_FILES;

        $this->siteFile('media/logo.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/notes.txt', 'notes');
        $this->siteFile('media/.hidden.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/shell.php', '<?php');
        $this->siteFile('media/photos/beach.jpg', 'jpg');
        $this->siteFile('media/photos/summer/sun.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/photos/readme.txt', 'readme');
        $this->siteFile('media/empty/.keep', '');
        $this->nextRequest();
    }

    protected function tearDown(): void
    {
        $_FILES = $this->files;

        parent::tearDown();
    }

    public function testThePickerShowsTheMediaFolder(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://']);

        self::assertTrue($json['success']);
        $html = $json['html'];
        self::assertStringContainsString('logo.png', $html);
        self::assertStringContainsString('notes.txt', $html);
        self::assertStringContainsString('photos', $html, 'The subfolders.');
        self::assertStringNotContainsString('.hidden.png', $html, 'No dot files.');
        self::assertStringNotContainsString('shell.php', $html, 'No server-side code.');
        self::assertStringNotContainsString('beach.jpg', $html, 'Only the files of the active folder.');
    }

    public function testAGetRequestOpensTheMediaFolder(): void
    {
        // Without posted options: the site root is not allowed, the media folder is opened.
        $json = $this->adminJson('GET', 'filepicker');

        self::assertStringContainsString('logo.png', $json['html']);
    }

    public function testTheFolderOfTheValueIsActive(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://', 'value' => 'genesis-media://photos/beach.jpg']);

        self::assertStringContainsString('beach.jpg', $json['html'], 'The files of the folder of the value.');
        self::assertStringContainsString('readme.txt', $json['html']);
        self::assertStringNotContainsString('notes.txt', $json['html']);
    }

    public function testAValueOutsideTheListedFoldersOpensTheFirstFolder(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://', 'value' => 'genesis-media://missing/folder/image.png']);

        self::assertStringContainsString('logo.png', $json['html']);
        self::assertStringNotContainsString('beach.jpg', $json['html']);
    }

    public function testTheFilterSelectsTheFiles(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://', 'filter' => '\.(png|jpg)$']);

        self::assertStringContainsString('logo.png', $json['html']);
        self::assertStringNotContainsString('notes.txt', $json['html']);

        $this->nextRequest();
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://', 'filter' => 'false']);
        self::assertStringContainsString('notes.txt', $json['html'], 'No filter.');
    }

    public function testRootFalseOpensTheMediaFolder(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'false']);

        self::assertStringContainsString('logo.png', $json['html']);
    }

    public function testASubfolderRequestReturnsItsFoldersAndFiles(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://photos', 'subfolder' => '1']);

        self::assertArrayNotHasKey('html', $json);
        self::assertStringContainsString('summer', (string) $json['subfolder']);
        self::assertStringContainsString('beach.jpg', $json['files']);
        self::assertStringNotContainsString('sun.png', $json['files']);

        // A folder without subfolders.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://photos/summer', 'subfolder' => '1']);
        self::assertFalse($json['subfolder']);
        self::assertStringContainsString('sun.png', $json['files']);
    }

    public function testTheSubfolderAction(): void
    {
        self::assertSame(['code' => 200, 'success' => true, 'html' => 'subfolder'], $this->adminJson('POST', 'filepicker/subfolder'));
        $this->nextRequest();
        self::assertSame('subfolder', $this->adminJson('POST', 'filepicker/subfolder/photos')['html']);
    }

    public function testWithoutMediaFolderNothingCanBeOpened(): void
    {
        Platform::$media = 'tests/.sites/missing-media-' . bin2hex(random_bytes(4));
        try {
            $this->nextRequest();
            $this->assertAdminError(404, 'POST', 'filepicker', ['root' => 'genesis-media://'], 'json', 'Requested directory was not found.');
        } finally {
            Platform::$media = null;
        }
    }

    public function testEveryActionNeedsTheFileManagerPermission(): void
    {
        $this->denyFileManager();

        $this->assertAdminError(403, 'POST', 'filepicker', ['root' => 'genesis-media://'], 'json', 'Not authorized.');

        $picker = $this->picker();
        foreach (['displayFile', 'downloadFile', 'upload', 'delete'] as $action) {
            try {
                $picker->{$action}(base64_encode('genesis-media://logo.png'));
                self::fail("{$action} without permission");
            } catch (\RuntimeException $e) {
                self::assertSame(403, $e->getCode(), $action);
                self::assertSame('Not authorized.', $e->getMessage(), $action);
            }
        }
        self::assertFileExists($this->site . '/media/logo.png');
    }

    public function testDisplayAndDownloadNeedAFile(): void
    {
        foreach (['displayFile', 'downloadFile'] as $action) {
            try {
                $this->picker()->{$action}();
                self::fail("{$action} without a file");
            } catch (\RuntimeException $e) {
                self::assertSame(400, $e->getCode(), $action);
                self::assertSame('No file specified', $e->getMessage());
            }
        }

        // Missing files and folders are refused like the files outside the roots.
        $this->assertAdminError(404, 'GET', 'filepicker/display/' . $this->relative('media/missing.png'), [], 'json');
        $this->nextRequest();
        $this->assertAdminError(403, 'GET', 'filepicker/download/' . $this->relative('media/photos'), [], 'json', 'Access denied.');
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'filepicker/display', [], 'json');
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string}>
     */
    public static function uploadErrors(): array
    {
        $png = ['name' => 'pixel.png', 'tmp_name' => 'set by the test', 'size' => 70];

        return [
            'no file' => [null, 'No file sent'],
            'several files' => [['error' => [UPLOAD_ERR_OK]] + $png, 'No file sent'],
            'nothing uploaded' => [['error' => UPLOAD_ERR_NO_FILE] + $png, 'No file sent'],
            'too big for PHP' => [['error' => UPLOAD_ERR_INI_SIZE] + $png, 'Exceeded filesize limit.'],
            'too big for the form' => [['error' => UPLOAD_ERR_FORM_SIZE] + $png, 'Exceeded filesize limit.'],
            'partial upload' => [['error' => UPLOAD_ERR_PARTIAL] + $png, 'Unknown upload error'],
            'bigger than the PHP limits' => [['error' => UPLOAD_ERR_OK, 'size' => PHP_INT_MAX] + $png, 'Exceeded filesize limit.'],
            'no name' => [['error' => UPLOAD_ERR_OK, 'name' => ''] + $png, 'Invalid uploaded file.'],
            'name not a string' => [['error' => UPLOAD_ERR_OK, 'name' => ['pixel.png']] + $png, 'Invalid uploaded file.'],
            'no temporary file' => [['error' => UPLOAD_ERR_OK, 'tmp_name' => ''] + $png, 'Invalid uploaded file.'],
        ];
    }

    /**
     * @dataProvider uploadErrors
     * @param array<string, mixed>|null $file
     */
    public function testUploadErrors(?array $file, string $message): void
    {
        if ($file !== null && $file['tmp_name'] === 'set by the test') {
            $file['tmp_name'] = $this->siteFile('tmp/upload', (string) base64_decode(self::PNG));
        }
        $_FILES = $file === null ? [] : ['file' => $file];

        try {
            $this->picker()->upload(base64_encode(rawurlencode('genesis-media://pixel.png')));
            self::fail('The upload should fail: ' . $message);
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode(), $e->getMessage());
            self::assertSame($message, $e->getMessage());
        }
        self::assertFileDoesNotExist($this->site . '/media/pixel.png');
    }

    public function testOnlyUploadedFilesAreAccepted(): void
    {
        // A file of the server (not uploaded in this request): the real controller.
        $_FILES = ['file' => ['name' => 'pixel.png', 'tmp_name' => $this->site . '/media/logo.png', 'error' => UPLOAD_ERR_OK, 'size' => 70]];

        $this->assertAdminError(400, 'POST', 'filepicker/upload/' . base64_encode(rawurlencode('genesis-media://pixel.png')), [], 'json', 'Invalid uploaded file.');
        self::assertFileDoesNotExist($this->site . '/media/pixel.png');
    }

    public function testUploadIntoTheMediaFolder(): void
    {
        $_FILES = ['file' => ['name' => 'pixel.png', 'tmp_name' => $this->siteFile('tmp/upload', (string) base64_decode(self::PNG)), 'error' => UPLOAD_ERR_OK, 'size' => 70]];

        // A file name without folder: the root of the stream. The path is not encoded either.
        $json = $this->json($this->picker()->upload('genesis-media://pixel.png'));

        self::assertFileExists($this->site . '/media/pixel.png');
        // As the browser receives it: the response's success flag replaces the message.
        self::assertTrue($json['success']);
        self::assertSame('genesis-media://pixel.png', $json['url']);
        self::assertSame('pixel.png', $json['finfo']['filename']);
        self::assertTrue($json['finfo']['isImage']);
    }

    public function testAStreamNameWithoutSchemeSeparatorIsNotAStream(): void
    {
        $_FILES = ['file' => ['name' => 'pixel.png', 'tmp_name' => $this->siteFile('tmp/upload', (string) base64_decode(self::PNG)), 'error' => UPLOAD_ERR_OK, 'size' => 70]];

        try {
            $this->picker()->upload(base64_encode('genesis-media'));
            self::fail('Uploaded outside the media folder');
        } catch (\RuntimeException $e) {
            self::assertSame(403, $e->getCode(), $e->getMessage());
        }
        self::assertFileDoesNotExist(GENESIS_ROOT . '/genesis-media');
        self::assertFileDoesNotExist(GENESIS_ROOT . '/pixel.png');
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function sizes(): array
    {
        return ['bytes' => ['512', 512], 'kilobytes' => ['2K', 2048], 'megabytes' => ['8m', 8388608], 'gigabytes' => ['1G', 1073741824], 'empty' => ['', 0]];
    }

    /**
     * @dataProvider sizes
     */
    public function testUploadLimitsInPhpNotation(string $size, int $bytes): void
    {
        self::assertSame($bytes, $this->picker()->bytes($size));
    }

    public function testDeleteErrors(): void
    {
        try {
            $this->picker()->delete();
            self::fail('Deleted without a file');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('No file specified for delete', $e->getMessage());
        }

        try {
            $this->picker()->delete(base64_encode(rawurlencode('genesis-media://missing.png')));
            self::fail('Deleted a missing file');
        } catch (\RuntimeException $e) {
            self::assertSame(404, $e->getCode());
        }

        try {
            $this->picker()->delete(base64_encode(rawurlencode('genesis-media://photos')));
            self::fail('Deleted a folder');
        } catch (\RuntimeException $e) {
            self::assertSame(403, $e->getCode());
        }
        self::assertDirectoryExists($this->site . '/media/photos');
    }

    public function testDeleteThroughTheRouter(): void
    {
        // The path is not encoded: used as it is.
        $json = $this->adminJson('DELETE', 'filepicker/' . $this->relative('media/photos/readme.txt'));

        self::assertTrue($json['success']);
        self::assertSame(['success', 'File deleted: readme.txt'], $json['data']);
        self::assertFileDoesNotExist($this->site . '/media/photos/readme.txt');
    }

    /**
     * Site folder relative to GENESIS_ROOT (the picker's base for non-stream paths).
     */
    private function relative(string $path): string
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);

        return ltrim(substr(str_replace('\\', '/', $this->site), strlen($root)), '/') . '/' . $path;
    }

    private function picker(): UploadingFilepicker
    {
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('POST');

        return new UploadingFilepicker($this->genesis);
    }

    private function denyFileManager(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== 'filemanager.manage';
            }
        };
    }

    /**
     * @return array<string|int, mixed>
     */
    private function json(\Genesis\Component\Response\JsonResponse $response): array
    {
        return self::jsonContent($response);
    }
}

/**
 * Accepts the test files as uploaded files and exposes the size conversion.
 */
final class UploadingFilepicker extends Filepicker
{
    protected function isUploadedFile(string $tmpName): bool
    {
        return is_file($tmpName);
    }

    public function bytes(string $size): int
    {
        return $this->returnBytes($size);
    }
}
