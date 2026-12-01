<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Security;

use Genesis\Admin\Controller\Json\Filepicker;
use Genesis\Framework\Request;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Admin file picker path containment (ported from the Gantry 5.6.6 security fixes, upstream
 * 10906f2a9): it only lists and serves files of the media, theme images/custom and assets
 * folders, only writes inside the media and theme images/custom folders, and never touches
 * server-side code or configuration files.
 */
final class FilepickerSecurityTest extends IntegrationTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var array<string,mixed> */
    private array $backup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->backup = ['post' => $_POST, 'files' => $_FILES, 'server' => $_SERVER];

        $this->siteFile('media/logo.png', (string) base64_decode(self::PNG));
        $this->siteFile('media/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>');
        $this->siteFile('media/shell.php', '<?php echo "owned";');
        $this->siteFile('media/sub/photo.png', (string) base64_decode(self::PNG));
        $this->siteFile('theme/config/default/secret.yaml', "password: secret\n");
        $this->siteFile('theme/includes/genesis.php', '<?php');
        $this->siteFile('outside/secret.txt', 'secret');
    }

    protected function tearDown(): void
    {
        $_POST = $this->backup['post'];
        $_FILES = $this->backup['files'];
        $_SERVER = $this->backup['server'];

        parent::tearDown();
    }

    /**
     * @param array<string,mixed> $post
     */
    private function picker(array $post = []): TestFilepicker
    {
        $_POST = $post;
        unset($this->genesis['request']);
        $this->genesis['request'] = static fn () => new Request();

        return new TestFilepicker($this->genesis);
    }

    /**
     * Site folder relative to GENESIS_ROOT (the picker's base for non-stream paths).
     */
    private function relative(string $path = ''): string
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);

        return ltrim(substr(str_replace('\\', '/', $this->site), strlen($root)), '/') . ($path !== '' ? '/' . $path : '');
    }

    public function testListingOnlyShowsAllowedFolders(): void
    {
        foreach (['/', 'src', '../', '..\\', '%2e%2e/', 'C:/Windows', '//server/share', 'genesis-config://', 'genesis-engine://', $this->relative(), $this->relative('theme/config')] as $root) {
            $picker = $this->picker(['root' => $root]);
            $picker->execute('POST', [], []);

            $bookmarks = array_keys($picker->context['bookmarks']);
            self::assertSame(['genesis-media://'], $bookmarks, "root '{$root}' must fall back to the media folder");
        }

        // Allowed: media stream, assets stream and a folder inside the media folder.
        $picker = $this->picker(['root' => ['genesis-media://', 'genesis-assets://', $this->relative('media/sub')]]);
        $picker->execute('POST', [], []);
        self::assertEqualsCanonicalizing(['genesis-media://', 'genesis-assets://', $this->relative('media/sub')], array_keys($picker->context['bookmarks']));
    }

    public function testListingHidesServerSideCode(): void
    {
        $picker = $this->picker(['root' => 'genesis-media://']);
        $picker->execute('POST', [], []);

        $names = array_map(static fn ($file) => $file->filename, $picker->context['files']->getArrayCopy());
        sort($names);

        self::assertSame(['icon.svg', 'logo.png'], $names);
    }

    public function testListingIgnoresActiveFolderOutsideTheRoots(): void
    {
        $picker = $this->picker();
        // The active folder comes from the request (value).
        $files = $picker->callListFiles($this->relative('theme/config/default'));
        self::assertCount(0, $files);

        $files = $picker->callListFiles('genesis-config://default');
        self::assertCount(0, $files);

        $files = $picker->callListFiles($this->relative('media/../theme/config/default'));
        self::assertCount(0, $files);

        self::assertCount(1, $picker->callListFiles($this->relative('media/sub')));
    }

    public function testInvalidFilterRegexIsIgnored(): void
    {
        $picker = $this->picker(['root' => 'genesis-media://', 'filter' => '([']);
        $picker->execute('POST', [], []);

        self::assertFalse($picker->context['filter']);
    }

    /**
     * @return array<string,array{string,int}>
     */
    public static function refusedDownloads(): array
    {
        return [
            'php in media' => ['genesis-media://shell.php', 403],
            'theme configuration' => ['genesis-theme://config/default/secret.yaml', 403],
            'config stream' => ['genesis-config://default/secret.yaml', 403],
            'engine stream' => ['genesis-engine://particles/logo.html.twig', 403],
            'site root file' => ['VERSION', 403],
            'php source' => ['src/Loader.php', 403],
            'dot dot' => ['../VERSION', 403],
            'stream dot dot' => ['genesis-media://../theme/config/default/secret.yaml', 403],
            'encoded dot dot' => ['genesis-media://%2e%2e/theme/config/default/secret.yaml', 403],
            'double encoded dot dot' => ['genesis-media://%252e%252e/outside/secret.txt', 403],
            'backslash dot dot' => ['genesis-media://..\\outside\\secret.txt', 403],
            'nul byte' => ["genesis-media://logo.png\0.php", 403],
            'windows drive' => ['C:/Windows/win.ini', 403],
            'unc' => ['\\\\server\\share\\secret.txt', 403],
            'absolute' => ['/etc/passwd', 404],
        ];
    }

    /**
     * @dataProvider refusedDownloads
     */
    public function testDownloadRefusesFilesOutsideTheRoots(string $path, int $code): void
    {
        $this->expectExceptionCode($code);

        $this->picker()->callPrepareDownload($path, true);
    }

    public function testDownloadRefusesSiteFilesOutsideTheRoots(): void
    {
        $picker = $this->picker();

        foreach (['theme/config/default/secret.yaml', 'theme/includes/genesis.php', 'outside/secret.txt', 'media/shell.php'] as $file) {
            try {
                $picker->callPrepareDownload($this->relative($file), true);
                self::fail("Served {$file}");
            } catch (\RuntimeException $e) {
                self::assertSame(403, $e->getCode(), $file);
            }
        }
    }

    public function testDownloadServesMediaAndOnlyRasterImagesInline(): void
    {
        $picker = $this->picker();

        $png = $picker->callPrepareDownload('genesis-media://logo.png', false);
        self::assertSame(realpath($this->site . '/media/logo.png'), $png['path']);
        self::assertTrue($png['inline']);
        self::assertSame('image/png', $png['mime']);

        // SVG could run scripts in the admin origin: always an attachment.
        $svg = $picker->callPrepareDownload('genesis-media://icon.svg', false);
        self::assertFalse($svg['inline']);
        self::assertNull($svg['mime']);

        $relative = $picker->callPrepareDownload($this->relative('media/sub/photo.png'), true);
        self::assertSame(realpath($this->site . '/media/sub/photo.png'), $relative['path']);
        self::assertFalse($relative['inline']);

        // Assets are readable.
        $asset = $picker->callPrepareDownload('genesis-assets://css/whoops.css', true);
        self::assertSame('whoops.css', $asset['name']);
    }

    public function testDownloadRefusesSymbolicLinksLeavingTheRoots(): void
    {
        $link = $this->site . '/media/escape';
        if (!@symlink($this->site . '/outside', $link)) {
            self::markTestSkipped('Symbolic links are not available (Windows without the privilege).');
        }

        try {
            $this->expectExceptionCode(403);
            $this->picker()->callPrepareDownload('genesis-media://escape/secret.txt', true);
        } finally {
            @unlink($link) || @rmdir($link);
        }
    }

    public function testDeleteOnlyInsideWriteRoots(): void
    {
        $refused = [
            'genesis-theme://config/default/secret.yaml' => 'theme/config/default/secret.yaml',
            'genesis-config://default/secret.yaml' => 'theme/config/default/secret.yaml',
            'genesis-media://shell.php' => 'media/shell.php',
            'genesis-media://../theme/config/default/secret.yaml' => 'theme/config/default/secret.yaml',
            $this->relative('theme/includes/genesis.php') => 'theme/includes/genesis.php',
            $this->relative('outside/secret.txt') => 'outside/secret.txt',
            $this->relative('media/../outside/secret.txt') => 'outside/secret.txt',
        ];

        foreach ($refused as $path => $file) {
            try {
                $this->picker()->delete(base64_encode(rawurlencode($path)));
                self::fail("Deleted {$path}");
            } catch (\RuntimeException $e) {
                self::assertContains($e->getCode(), [403, 404], $path);
            }
            self::assertFileExists($this->site . '/' . $file, $path);
        }

        // Assets are read-only: refused for the stream itself, before the file is looked up (a
        // missing file, so that a regression cannot delete a repository file).
        try {
            $this->picker()->delete(base64_encode(rawurlencode('genesis-assets://css/genesis-test-missing.css')));
            self::fail('Delete in the assets accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(403, $e->getCode());
        }

        $response = $this->picker()->delete(base64_encode(rawurlencode('genesis-media://sub/photo.png')));
        self::assertFileDoesNotExist($this->site . '/media/sub/photo.png');
        // No absolute path in the response.
        // (JsonResponse::__toString() would empty PHPUnit's output buffers: read the content.)
        $content = (string) json_encode((new \ReflectionProperty($response, 'content'))->getValue($response));
        self::assertStringContainsString('File deleted: photo.png', $content);
        self::assertStringNotContainsString('media', $content);
    }

    /**
     * @param string $contents
     */
    private function uploadFile(string $name, string $contents): void
    {
        $tmp = $this->siteFile('tmp/' . bin2hex(random_bytes(4)), $contents);
        $_FILES = ['file' => ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($contents)]];
    }

    public function testUploadRefusesCodeAndForeignFolders(): void
    {
        $png = (string) base64_decode(self::PNG);

        $refused = [
            ['genesis-media://evil.php', 'evil.php', '<?php echo 1;', 400],
            ['genesis-media://evil.phtml', 'evil.phtml', '<?php echo 1;', 400],
            ['genesis-media://evil.php.png', 'evil.php.png', $png, 400],
            ['genesis-media://evil.png', 'evil.png', '<?php echo 1;', 400],
            ['genesis-media://.htaccess', '.htaccess', 'SetHandler application/x-httpd-php', 400],
            ['genesis-media://evil.svg', 'evil.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 400],
            ['genesis-media://evil.js', 'evil.js', 'alert(1)', 400],
            ['genesis-config://default/evil.png', 'evil.png', $png, 403],
            ['genesis-assets://evil.png', 'evil.png', $png, 403],
            ['genesis-theme://config/evil.png', 'evil.png', $png, 403],
            ['genesis-media://../evil.png', 'evil.png', $png, 403],
            ['genesis-media://%2e%2e/evil.png', 'evil.png', $png, 403],
            [$this->relative('theme/evil.png'), 'evil.png', $png, 403],
            ['src/evil.png', 'evil.png', $png, 403],
            ['C:/evil.png', 'evil.png', $png, 403],
        ];

        foreach ($refused as [$path, $name, $contents, $code]) {
            $this->uploadFile($name, $contents);
            try {
                $this->picker()->upload(base64_encode(rawurlencode($path)));
                self::fail("Uploaded {$path}");
            } catch (\RuntimeException $e) {
                self::assertSame($code, $e->getCode(), $path . ': ' . $e->getMessage());
            }
        }

        self::assertFileDoesNotExist($this->site . '/media/evil.php');
        self::assertFileDoesNotExist($this->site . '/media/evil.png');
        self::assertFileDoesNotExist($this->site . '/theme/evil.png');
        self::assertFileDoesNotExist($this->site . '/theme/config/evil.png');
        self::assertFileDoesNotExist($this->site . '/evil.png');
        self::assertFileDoesNotExist(GENESIS_ROOT . '/src/evil.png');
        self::assertFileDoesNotExist(GENESIS_ROOT . '/assets/common/evil.png');
    }

    public function testUploadWritesImagesIntoTheMediaFolder(): void
    {
        $this->uploadFile('pixel.png', (string) base64_decode(self::PNG));
        $this->picker()->upload(base64_encode(rawurlencode('genesis-media://new/pixel.png')));
        self::assertFileExists($this->site . '/media/new/pixel.png');

        $this->uploadFile('pixel2.png', (string) base64_decode(self::PNG));
        $this->picker()->upload(base64_encode(rawurlencode($this->relative('media/sub/pixel2.png'))));
        self::assertFileExists($this->site . '/media/sub/pixel2.png');
    }
}

/**
 * Exposes the protected steps and replaces what needs a real HTTP request.
 */
final class TestFilepicker extends Filepicker
{
    /** @var array<string,mixed> */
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

    public function callListFiles(string $folder): \ArrayObject
    {
        $this->base = $this->container['locator']->base;

        return $this->listFiles($folder);
    }
}
