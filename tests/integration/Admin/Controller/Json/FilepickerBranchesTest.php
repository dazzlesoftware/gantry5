<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Admin\Controller\Json\Filepicker;
use Genesis\Framework\Platform;
use Genesis\Framework\Request;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The file picker of the administration (Json\Filepicker, "filepicker"): the folder listing
 * (bookmarks, active folder from the field value, extension filter, subfolder requests),
 * the upload errors, deleting, and the permission checks. Path containment is covered by
 * tests/integration/Security/FilepickerSecurityTest.
 */
final class FilepickerBranchesTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var array<string, mixed> */
    private array $backup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->backup = ['post' => $_POST, 'files' => $_FILES];

        $this->siteFile('media/logo.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/notes.txt', 'notes');
        $this->siteFile('media/.hidden.png', 'hidden');
        $this->siteFile('media/shell.php', '<?php');
        $this->siteFile('media/sub/photo.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/sub/deeper/deep.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/sub/.git/config', '');
        $this->siteFile('media/empty/readme.txt', 'empty');
        $this->bootTheme();
    }

    protected function tearDown(): void
    {
        $_POST = $this->backup['post'];
        $_FILES = $this->backup['files'];

        parent::tearDown();
    }

    /**
     * Site folder relative to GENESIS_ROOT (the picker's base for non-stream paths).
     */
    private function relative(string $path = ''): string
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);

        return ltrim(substr(str_replace('\\', '/', $this->site), strlen($root)), '/') . ($path !== '' ? '/' . $path : '');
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
     * @param array<string, mixed> $post
     */
    private function probe(array $post = []): FilepickerProbe
    {
        $_POST = $post;
        unset($this->genesis['request']);
        $this->genesis['request'] = static fn () => new Request();

        return new FilepickerProbe($this->genesis);
    }

    private function sendFile(string $name, string $contents, int $error = UPLOAD_ERR_OK, ?int $size = null): void
    {
        $tmp = $this->siteFile('tmp/' . bin2hex(random_bytes(4)), $contents);
        $_FILES = ['file' => ['name' => $name, 'tmp_name' => $tmp, 'error' => $error, 'size' => $size ?? strlen($contents)]];
    }

    public function testTheMediaFolderIsListedByDefault(): void
    {
        $json = $this->adminJson('GET', 'filepicker');

        self::assertTrue($json['success']);
        $html = $json['html'];
        self::assertStringContainsString('logo.png', $html);
        self::assertStringContainsString('notes.txt', $html);
        self::assertStringContainsString('sub', $html, 'Subfolders are listed.');
        self::assertStringNotContainsString('.hidden.png', $html, 'No dot files.');
        self::assertStringNotContainsString('shell.php', $html, 'No server-side code.');

        // root "false" (no root configured on the field) is the site root, refused: the media folder.
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'false', 'filter' => 'false']);
        self::assertStringContainsString('logo.png', $json['html']);
    }

    public function testUnknownOrMissingRootsFallBackToTheMediaFolder(): void
    {
        foreach (['genesis-media://missing', 'unknown://folder', $this->relative('media/missing')] as $root) {
            $picker = $this->probe(['root' => $root]);
            $picker->execute('POST', [], []);
            self::assertSame(['genesis-media://'], array_keys($picker->context['bookmarks']), $root);
        }
    }

    public function testWithoutMediaFolderNothingCanBeListed(): void
    {
        $this->siteFile('media/sub/.git/config', '');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->site . '/media', \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->site . '/media');

        $this->expectExceptionCode(404);
        $this->probe(['root' => 'unknown://folder'])->execute('POST', [], []);
    }

    public function testTheFieldValueOpensItsFolder(): void
    {
        $picker = $this->probe(['root' => 'genesis-media://', 'value' => 'genesis-media://sub/photo.png']);
        $picker->execute('POST', [], []);

        self::assertSame(['genesis-media://sub'], $picker->context['active']);
        self::assertSame('genesis-media://sub/photo.png', $picker->context['value']);
        $names = array_map(static fn ($file) => $file->filename, $picker->context['files']->getArrayCopy());
        self::assertSame(['photo.png'], array_values($names));

        // A value in no listed folder: the first bookmark is active.
        $picker = $this->probe(['root' => 'genesis-media://', 'value' => 'genesis-media://nowhere/x.png']);
        $picker->execute('POST', [], []);
        self::assertSame(['genesis-media://'], $picker->context['active']);
    }

    public function testFolderRootsAndTheExtensionFilter(): void
    {
        // A folder (not a stream) as root, with doubled slashes.
        $root = str_replace('/media', '//media', $this->relative('media'));
        $picker = $this->probe(['root' => [$root], 'filter' => '\.png$']);
        $picker->execute('POST', [], []);

        self::assertSame([$this->relative('media')], array_keys($picker->context['bookmarks']));
        self::assertSame('\.png$', $picker->context['filter']);
        $names = array_map(static fn ($file) => $file->filename, $picker->context['files']->getArrayCopy());
        self::assertSame(['logo.png'], array_values($names), 'Only the files matching the filter.');

        $file = array_values($picker->context['files']->getArrayCopy())[0];
        self::assertTrue($file->isImage);
        self::assertFalse($file->isInCustom, 'Only files of a stream can be in its custom (first) folder.');
        self::assertSame($this->relative('media/logo.png'), $file->pathname);
    }

    public function testFilesOfAStreamAreMarkedAsCustom(): void
    {
        $picker = $this->probe(['root' => 'genesis-media://']);
        $picker->execute('POST', [], []);

        $files = [];
        foreach ($picker->context['files'] as $file) {
            $files[$file->filename] = $file;
        }
        self::assertEqualsCanonicalizing(['logo.png', 'notes.txt'], array_keys($files));
        self::assertSame('genesis-media://logo.png', $files['logo.png']->pathname);
        self::assertFalse($files['notes.txt']->isImage);
        self::assertTrue($files['logo.png']->isInCustom, 'Files of the first (site) media folder can be deleted.');
    }

    public function testSubfolderRequestsReturnTheFolderAndItsFiles(): void
    {
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://sub', 'subfolder' => '1']);
        self::assertStringContainsString('deeper', (string) $json['subfolder'], 'The subfolders of the folder.');
        self::assertStringNotContainsString('.git', (string) $json['subfolder']);
        self::assertStringContainsString('photo.png', $json['files']);
        self::assertArrayNotHasKey('html', $json);

        // A folder without subfolders.
        $json = $this->adminJson('POST', 'filepicker', ['root' => 'genesis-media://empty', 'subfolder' => '1']);
        self::assertFalse($json['subfolder']);
        self::assertStringContainsString('readme.txt', $json['files']);

        // The subfolder action itself only answers.
        self::assertSame(['code' => 200, 'success' => true, 'html' => 'subfolder'], $this->adminJson('POST', 'filepicker/subfolder'));
    }

    public function testEveryActionNeedsTheFileManagerPermission(): void
    {
        $this->denyFileManager();

        $this->assertAdminError(403, 'GET', 'filepicker', [], 'json');
        $this->assertAdminError(403, 'GET', 'filepicker/display/' . 'genesis-media:/logo.png', [], 'json');
        $this->assertAdminError(403, 'GET', 'filepicker/download/' . 'genesis-media:/logo.png', [], 'json');
        $this->assertAdminError(403, 'POST', 'filepicker/upload/' . base64_encode('genesis-media://x.png'), [], 'json');
        $this->assertAdminError(403, 'DELETE', 'filepicker/' . base64_encode('genesis-media://logo.png'), [], 'json');
        self::assertFileExists($this->site . '/media/logo.png');
    }

    public function testDisplayAndDownloadRefuseBadPathsBeforeSendingAnything(): void
    {
        // Sending a file ends the PHP process (exit): only the refusals can be tested.
        $picker = $this->probe();
        foreach (['displayFile', 'downloadFile'] as $action) {
            try {
                $picker->{$action}('genesis-config:', '', 'default', 'index.yaml');
                self::fail("{$action} served a configuration file");
            } catch (\RuntimeException $e) {
                self::assertSame(403, $e->getCode(), $action);
            }
        }

        foreach (['' => 400, 'genesis-media://missing.png' => 404, 'genesis-media://sub' => 403] as $path => $code) {
            try {
                $picker->callPrepareDownload((string) $path, true);
                self::fail("Prepared {$path}");
            } catch (\RuntimeException $e) {
                self::assertSame($code, $e->getCode(), (string) $path);
            }
        }

        $text = $picker->callPrepareDownload('genesis-media://notes.txt', false);
        self::assertFalse($text['inline'], 'Only images are shown inline.');
        self::assertSame('notes.txt', $text['name']);
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string}>
     */
    public static function uploadErrors(): array
    {
        return [
            'nothing sent' => [null, 'No file sent'],
            'several files' => [['name' => ['a.png'], 'tmp_name' => ['x'], 'error' => [0], 'size' => [1]], 'No file sent'],
            'no error value' => [['name' => 'a.png'], 'No file sent'],
            'no file' => [['name' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0], 'No file sent'],
            'ini size' => [['name' => 'a.png', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0], 'Exceeded filesize limit.'],
            'form size' => [['name' => 'a.png', 'tmp_name' => '', 'error' => UPLOAD_ERR_FORM_SIZE, 'size' => 0], 'Exceeded filesize limit.'],
            'partial' => [['name' => 'a.png', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0], 'Unknown upload error'],
            'too big' => [['name' => 'a.png', 'tmp_name' => 'x', 'error' => UPLOAD_ERR_OK, 'size' => PHP_INT_MAX], 'Exceeded filesize limit.'],
            'no name' => [['name' => '', 'tmp_name' => 'x', 'error' => UPLOAD_ERR_OK, 'size' => 1], 'Invalid uploaded file.'],
            'no temporary file' => [['name' => 'a.png', 'error' => UPLOAD_ERR_OK], 'Invalid uploaded file.'],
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
            $this->probe()->upload(base64_encode('genesis-media://a.png'));
            self::fail('Upload accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame($message, $e->getMessage());
        }
    }

    public function testOnlyRealUploadsAreAccepted(): void
    {
        $this->sendFile('pixel.png', (string) base64_decode(self::PNG));
        $_POST = [];
        unset($this->genesis['request']);
        $this->genesis['request'] = static fn () => new Request();

        try {
            // is_uploaded_file(): the file did not come from an HTTP upload.
            (new Filepicker($this->genesis))->upload('genesis-media:', '', 'pixel.png');
            self::fail('Upload of a local file accepted');
        } catch (\RuntimeException $e) {
            self::assertSame('Invalid uploaded file.', $e->getMessage());
        }
        self::assertFileDoesNotExist($this->site . '/media/pixel.png');
    }

    public function testUploadIntoTheMediaFolder(): void
    {
        // Not base64 encoded: the path as given.
        $this->sendFile('pixel.png', (string) base64_decode(self::PNG));
        $json = $this->probe()->upload('genesis-media:', '', 'pixel.png');
        self::assertFileExists($this->site . '/media/pixel.png');

        $content = (new \ReflectionProperty($json, 'content'))->getValue($json);
        self::assertSame('File uploaded successfully', $content['success']);
        self::assertSame('pixel.png', $content['finfo']->filename);
        self::assertTrue($content['finfo']->isImage);
        self::assertSame('genesis-media://pixel.png', $content['url']);
    }

    public function testUploadsOutsideTheWriteFoldersAreRefused(): void
    {
        // A relative path without folder is the site root.
        $this->sendFile('pixel.png', (string) base64_decode(self::PNG));
        try {
            $this->probe()->upload(base64_encode('pixel.png'));
            self::fail('Upload into the site root accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(403, $e->getCode());
        }
        self::assertFileDoesNotExist(GENESIS_ROOT . '/pixel.png');

        // A new folder outside the write roots.
        $this->sendFile('pixel.png', (string) base64_decode(self::PNG));
        try {
            $this->probe()->upload(base64_encode($this->relative('theme/newfolder/pixel.png')));
            self::fail('Upload into a new theme folder accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(403, $e->getCode());
        }
        self::assertDirectoryDoesNotExist($this->site . '/theme/newfolder');
    }

    public function testFailedWritesAreReported(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            public function storeUploadedFile(string $source, string $destination): ?bool
            {
                return false;
            }
        };

        $this->sendFile('pixel.png', (string) base64_decode(self::PNG));
        try {
            $this->probe()->upload(base64_encode('genesis-media://pixel.png'));
            self::fail('Failed write reported as success');
        } catch (\RuntimeException $e) {
            self::assertSame(500, $e->getCode());
        }

        $picker = $this->probe();
        self::assertFalse($picker->call('moveLocalFile', $this->site . '/missing.png', $this->site . '/media/x.png'));
        self::assertFileDoesNotExist($this->site . '/media/x.png');
    }

    public function testUploadFolderAndSizeHelpers(): void
    {
        $picker = $this->probe();

        self::assertSame('genesis-media://', $picker->call('getUploadDirectory', 'genesis-media://a.png'));
        self::assertSame('genesis-media://a/b', $picker->call('getUploadDirectory', 'genesis-media://a/b/c.png'));
        self::assertSame('images/a', $picker->call('getUploadDirectory', 'images/a/c.png'));
        self::assertSame('c.png', $picker->call('getUploadDirectory', 'c.png'));

        self::assertSame(2 * 1048576, $picker->call('returnBytes', '2M'));
        self::assertSame(3 * 1024, $picker->call('returnBytes', '3k'));
        self::assertSame(1073741824, $picker->call('returnBytes', '1G'));
        self::assertSame(512, $picker->call('returnBytes', '512'));

        $locator = $this->genesis['locator'];
        self::assertSame(str_replace('\\', '/', rtrim(GENESIS_ROOT, '/\\')) . '/images', str_replace('\\', '/', $picker->call('getUploadTargetPath', 'images/a.png', $locator)));
        self::assertSame(str_replace('\\', '/', rtrim(GENESIS_ROOT, '/\\')), str_replace('\\', '/', $picker->call('getUploadTargetPath', 'a.png', $locator)));
    }

    public function testGuardRootsWithoutThemePath(): void
    {
        $withTheme = $this->probe()->call('getGuardRoots');
        unset($this->genesis['theme.path']);
        $roots = $this->probe()->call('getGuardRoots');

        // The theme images and custom folders are added again from the theme path when there is one.
        self::assertCount(count($withTheme['write']) - 2, $roots['write']);
        self::assertNotEmpty($roots['write'], 'The media and theme stream folders.');
        self::assertSame($withTheme['read'], $roots['read'], 'The assets folder.');
    }

    public function testDelete(): void
    {
        $picker = $this->probe();

        try {
            $picker->delete();
            self::fail('Delete without path accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
        }

        // Through the router (base64 encoded, as the browser sends it).
        $json = $this->adminJson('DELETE', 'filepicker/' . base64_encode('genesis-media://logo.png'));
        self::assertSame(['code' => 200, 'success' => true, 'data' => ['success', 'File deleted: logo.png']], $json);
        self::assertFileDoesNotExist($this->site . '/media/logo.png');

        // The path as given (not base64 encoded).
        $this->probe()->delete('genesis-media:', '', 'notes.txt');
        self::assertFileDoesNotExist($this->site . '/media/notes.txt');

        try {
            $this->probe()->delete(base64_encode('genesis-media://notes.txt'));
            self::fail('Deleted a missing file');
        } catch (\RuntimeException $e) {
            self::assertSame(404, $e->getCode());
        }
    }
}

/**
 * Records the template context instead of rendering, accepts local files as uploads and
 * exposes the protected helpers.
 */
final class FilepickerProbe extends Filepicker
{
    /** @var array<string, mixed> */
    public array $context = [];

    public function render(string|array $file, array $context = []): string
    {
        $this->context = $context;

        return '';
    }

    protected function isUploadedFile(string $tmpName): bool
    {
        return is_file($tmpName);
    }

    /**
     * @return array{path:string,inline:bool,mime:?string,name:string}
     */
    public function callPrepareDownload(string $path, bool $download): array
    {
        return $this->prepareDownload($path, $download);
    }

    public function call(string $method, mixed ...$arguments): mixed
    {
        return $this->{$method}(...$arguments);
    }
}
