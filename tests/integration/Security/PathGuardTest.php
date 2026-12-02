<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Security;

use Genesis\Component\Filesystem\PathGuard;
use PHPUnit\Framework\TestCase;

/**
 * PathGuard (ported from the Gantry 5.6.6 security fixes, upstream 10906f2a9): every path the
 * admin file picker receives must stay inside the allowed folders.
 */
final class PathGuardTest extends TestCase
{
    private string $dir;
    private string $site;
    private string $media;
    private string $assets;
    private PathGuard $guard;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/genesis-pathguard-' . bin2hex(random_bytes(6));
        $this->site = $this->dir . '/site';
        $this->media = $this->site . '/images';
        $this->assets = $this->site . '/assets';
        foreach ([$this->media . '/sub', $this->assets, $this->site . '/images2', $this->dir . '/outside'] as $folder) {
            mkdir($folder, 0777, true);
        }
        file_put_contents($this->media . '/logo.png', 'png');
        file_put_contents($this->media . '/sub/photo.jpg', 'jpg');
        file_put_contents($this->assets . '/style.css', 'css');
        file_put_contents($this->site . '/configuration.php', '<?php $secret = 1;');
        file_put_contents($this->site . '/images2/sibling.png', 'png');
        file_put_contents($this->dir . '/outside/secret.txt', 'secret');

        $this->guard = new PathGuard($this->site, [$this->assets], [$this->media]);
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isLink() || $file->isFile()) {
                @unlink($file->getPathname()) || @rmdir($file->getPathname());
            } else {
                rmdir($file->getPathname());
            }
        }
        rmdir($this->dir);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function traversalPayloads(): array
    {
        return [
            'dot dot' => ['../configuration.php'],
            'nested dot dot' => ['images/../../outside/secret.txt'],
            'backslashes' => ['images\\..\\configuration.php'],
            'trailing dot dot' => ['images/..'],
            'triple dot' => ['images/.../x'],
            'windows dot dot space' => ['images/.. /configuration.php'],
            'url encoded' => ['images/%2e%2e/configuration.php'],
            'url encoded slash' => ['images%2f..%2fconfiguration.php'],
            'double encoded' => ['images/%252e%252e/configuration.php'],
            'triple encoded' => ['images/%25252e%25252e/configuration.php'],
            'encoded backslash' => ['images%5c..%5cconfiguration.php'],
            'nul byte' => ["images/logo.png\0.php"],
            'encoded nul byte' => ['images/logo.png%00.php'],
            'control character' => ["images/\nlogo.png"],
            'windows drive' => ['C:/Windows/win.ini'],
            'windows drive backslash' => ['c:\\Windows\\win.ini'],
            'windows drive relative' => ['C:Windows'],
            'unc share' => ['\\\\server\\share\\file.txt'],
            'unc share slashes' => ['//server/share/file.txt'],
            'stream with dot dot' => ['genesis-media://../configuration.php'],
        ];
    }

    /**
     * @dataProvider traversalPayloads
     */
    public function testCleanInputRejectsTraversal(string $payload): void
    {
        try {
            PathGuard::assertCleanInput($payload);
            self::fail('Accepted: ' . $payload);
        } catch (\RuntimeException $e) {
            self::assertContains($e->getCode(), [400, 403]);
        }
    }

    public function testCleanInputAcceptsNormalPaths(): void
    {
        self::assertSame('images/sub/photo.jpg', PathGuard::assertCleanInput('images/sub/photo.jpg'));
        self::assertSame('images/sub/photo.jpg', PathGuard::assertCleanInput('images\\sub\\photo.jpg'));
        self::assertSame('genesis-media://sub/photo.jpg', PathGuard::assertCleanInput('genesis-media://sub/photo.jpg'));
        self::assertSame('images/my file.png', PathGuard::assertCleanInput('images/my%20file.png'));
        self::assertSame('images/a..b.png', PathGuard::assertCleanInput('images/a..b.png'));
        self::assertSame('/', PathGuard::assertCleanInput('/'));
    }

    public function testCleanInputRejectsNonStrings(): void
    {
        $this->expectException(\RuntimeException::class);

        PathGuard::assertCleanInput(['images']);
    }

    public function testResolveExistingStaysInsideTheRoots(): void
    {
        self::assertSame(realpath($this->media . '/logo.png'), $this->guard->resolveExisting($this->media . '/logo.png'));
        self::assertSame(realpath($this->assets . '/style.css'), $this->guard->resolveExisting($this->assets . '/style.css'));
        self::assertSame(realpath($this->media . '/sub/photo.jpg'), $this->guard->resolveExisting($this->media . '/sub/photo.jpg', true));

        // Read-only roots are not writable.
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->assets . '/style.css', true), 403);

        // The site root itself and its other files are outside every root.
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->site . '/configuration.php'), 403);
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->site), 403);

        // Raw '..' is resolved by realpath() and still checked.
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->media . '/../configuration.php'), 403);
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->media . '/../../outside/secret.txt'), 403);

        // A sibling folder that shares the root's name as a prefix (images2 vs images).
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->site . '/images2/sibling.png'), 403);

        // Absolute paths elsewhere.
        $this->assertDenied(fn () => $this->guard->resolveExisting($this->dir . '/outside/secret.txt'), 403);
        $this->assertDenied(fn () => $this->guard->resolveExisting(__FILE__), 403);

        $this->assertDenied(fn () => $this->guard->resolveExisting($this->media . '/missing.png'), 404);
    }

    public function testSymbolicLinksPointingOutsideAreRefused(): void
    {
        $link = $this->media . '/escape';
        if (!@symlink($this->dir . '/outside', $link)) {
            self::markTestSkipped('Symbolic links are not available (Windows without the privilege).');
        }

        self::assertFileExists($link . '/secret.txt');
        $this->assertDenied(fn () => $this->guard->resolveExisting($link . '/secret.txt'), 403);
        self::assertFalse($this->guard->isUnderRoots($link));
        self::assertFalse($this->guard->canCreateDirectory($link . '/new'));
        $this->assertDenied(fn () => $this->guard->resolveNewFile($link, 'x.png'), 403);
    }

    public function testNewFilesOnlyInWriteRoots(): void
    {
        self::assertSame(realpath($this->media) . DIRECTORY_SEPARATOR . 'new.png', $this->guard->resolveNewFile($this->media, 'new.png'));

        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->assets, 'new.png'), 403);
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->site, 'new.png'), 403);
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->media, '../new.png'), 400);
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->media, '..'), 400);
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->media, 'shell.php'), 400);
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->media, 'C:evil.png'), 400);

        self::assertTrue($this->guard->canCreateDirectory($this->media . '/new/deeper'));
        self::assertFalse($this->guard->canCreateDirectory($this->site . '/new'));
        self::assertFalse($this->guard->canCreateDirectory($this->media . '/../new'));
        self::assertFalse($this->guard->canCreateDirectory($this->assets . '/new'));
    }

    public function testRootsThatDoNotExistAreIgnored(): void
    {
        $guard = new PathGuard($this->site, [$this->site . '/missing', ''], [$this->site . '/missing2']);

        self::assertSame([], $guard->getReadRoots());
        self::assertSame([], $guard->getWriteRoots());
        $this->assertDenied(fn () => $guard->resolveExisting($this->media . '/logo.png'), 403);
    }

    public function testForbiddenFiles(): void
    {
        foreach (['configuration.php', 'wp-config.php', 'config.php', 'shell.php', 'shell.PHP', 'shell.php5', 'shell.phtml',
                     'shell.phar', 'shell.php.jpg', 'x.php.', '.htaccess', '.user.ini', 'web.config', 'php.ini',
                     'cgi.pl', 'run.sh', 'a/b/.env', 'C:\\site\\configuration.php'] as $name) {
            self::assertTrue(PathGuard::isForbiddenFile($name), $name);
        }
        foreach (['logo.png', 'photo.JPG', 'font.woff2', 'movie.mp4', 'doc.pdf', 'php-logo.png'] as $name) {
            self::assertFalse(PathGuard::isForbiddenFile($name), $name);
        }

        self::assertTrue(PathGuard::isImageFile('logo.svg'));
        self::assertFalse(PathGuard::isImageFile('logo.php.png'));
        self::assertFalse(PathGuard::isImageFile('readme.txt'));
    }

    public function testUploadsAreCheckedByContent(): void
    {
        $tmp = $this->dir . '/upload.tmp';

        // A real PNG.
        file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        PathGuard::assertUploadAllowed('pixel.png', $tmp);

        // PHP code with an image extension.
        file_put_contents($tmp, '<?php system($_GET["c"]);');
        $this->assertDenied(static fn () => PathGuard::assertUploadAllowed('pixel.png', $tmp), 400);

        // Executable or unknown extensions.
        foreach (['shell.php', 'shell.phtml', 'shell.php.png', 'script.js', 'page.html', 'noext', '.htaccess'] as $name) {
            $this->assertDenied(static fn () => PathGuard::assertUploadAllowed($name, $tmp), 400);
        }

        // SVG with scripts.
        foreach ([
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)">x</a></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><iframe/></foreignObject></svg>',
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>',
        ] as $svg) {
            file_put_contents($tmp, $svg);
            $this->assertDenied(static fn () => PathGuard::assertUploadAllowed('icon.svg', $tmp), 400);
        }

        file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><rect width="1" height="1"/></svg>');
        PathGuard::assertUploadAllowed('icon.svg', $tmp);

        self::addToAssertionCount(1);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function unsafeArchiveEntries(): array
    {
        return [
            'dot dot' => ['../evil.php'],
            'nested dot dot' => ['outlines/../../evil.php'],
            'backslash dot dot' => ['outlines\\..\\..\\evil.php'],
            'absolute' => ['/tmp/evil.php'],
            'absolute backslash' => ['\\evil.php'],
            'windows drive' => ['C:/evil.php'],
            'windows drive relative' => ['c:evil.php'],
            'unc' => ['\\\\server\\share\\evil.php'],
            'nul' => ["outlines/a.yaml\0.php"],
            'windows dot dot dot' => ['outlines/.. ./evil.php'],
        ];
    }

    /**
     * @dataProvider unsafeArchiveEntries
     */
    public function testUnsafeArchiveEntriesAreRefused(string $entry): void
    {
        $this->assertDenied(static fn () => PathGuard::assertSafeArchiveEntry($entry), 400);
    }

    public function testSafeArchiveEntriesAreAccepted(): void
    {
        foreach (['export.yaml', 'outlines/default/index.yaml', 'files/genesis-theme/images/logo.png', 'a..b/c.yaml'] as $entry) {
            PathGuard::assertSafeArchiveEntry($entry);
        }

        self::addToAssertionCount(1);
    }

    /**
     * Roots: a missing site root is kept as given; non-string, empty, file and duplicate roots
     * are ignored; a write root that is also a read root is listed once.
     */
    public function testRootsAreNormalised(): void
    {
        $guard = new PathGuard(
            $this->dir . '/missing-site',
            [$this->assets, $this->assets . '/', $this->media, 42, $this->assets . '/style.css'],
            [$this->media, $this->media, null, '', $this->media . '/logo.png']
        );

        self::assertSame([realpath($this->media)], $guard->getWriteRoots());
        self::assertSame([realpath($this->assets), realpath($this->media)], $guard->getReadRoots());
        self::assertSame($this->dir . '/missing-site', (new \ReflectionProperty(PathGuard::class, 'siteRoot'))->getValue($guard));
        self::assertSame(realpath($this->site), (new \ReflectionProperty(PathGuard::class, 'siteRoot'))->getValue($this->guard));
    }

    /**
     * isUnderRoots(): missing paths are never inside; write checks use the write roots only.
     */
    public function testIsUnderRoots(): void
    {
        self::assertTrue($this->guard->isUnderRoots($this->media . '/logo.png'));
        self::assertTrue($this->guard->isUnderRoots($this->media, true));
        self::assertTrue($this->guard->isUnderRoots($this->assets . '/style.css'));
        self::assertFalse($this->guard->isUnderRoots($this->assets . '/style.css', true));
        self::assertFalse($this->guard->isUnderRoots($this->media . '/missing.png'));
        self::assertFalse($this->guard->isUnderRoots($this->site . '/configuration.php'));
    }

    /**
     * resolveNewFile() needs an existing folder: a missing folder or a file is "not found".
     */
    public function testNewFilesNeedAnExistingFolder(): void
    {
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->media . '/missing', 'new.png'), 404);
        $this->assertDenied(fn () => $this->guard->resolveNewFile($this->media . '/logo.png', 'new.png'), 404);
    }

    /**
     * canCreateDirectory(): files are not folders, relative paths without any existing parent
     * and paths with '..' segments are refused.
     */
    public function testCanCreateDirectoryEdgeCases(): void
    {
        self::assertFalse($this->guard->canCreateDirectory($this->media . '/logo.png'));
        self::assertFalse($this->guard->canCreateDirectory($this->media . '/logo.png/sub'));
        self::assertFalse($this->guard->canCreateDirectory('genesis-missing-' . bin2hex(random_bytes(4)) . '/a/b'));
        self::assertFalse($this->guard->canCreateDirectory(''));
        self::assertFalse($this->guard->canCreateDirectory($this->media . '/.../x'));
        self::assertTrue($this->guard->canCreateDirectory($this->media));
    }

    /**
     * File names: type, length, separators, dot-only names and control characters.
     */
    public function testUnsafeFilenamesAreRefused(): void
    {
        foreach ([42, null, '', str_repeat('a', 256) . '.png', 'a/b.png', 'a\\b.png', "a\0b.png", 'a:b.png', '.', '...', "a\nb.png", "a\x7fb.png"] as $name) {
            $this->assertDenied(static fn () => PathGuard::assertSafeFilename($name), 400);
        }

        self::assertSame('logo.png', PathGuard::assertSafeFilename('logo.png'));
        self::assertSame(str_repeat('a', 251) . '.png', PathGuard::assertSafeFilename(str_repeat('a', 251) . '.png'));
    }

    /**
     * Forbidden and image file names: double extensions anywhere before the last one, blocked
     * names with trailing dots or spaces, Windows paths, files without an extension.
     */
    public function testForbiddenAndImageFileEdgeCases(): void
    {
        foreach (['a.b.phtml.png', 'a.phar.b.c', 'WP-CONFIG.PHP ', 'configuration.php. ', 'dir\\.hidden', ''] as $name) {
            self::assertTrue(PathGuard::isForbiddenFile($name), var_export($name, true));
        }
        foreach (['a.b.c.png', 'archive.tar.gz', 'noextension', 'config.yaml'] as $name) {
            self::assertFalse(PathGuard::isForbiddenFile($name), $name);
        }

        self::assertTrue(PathGuard::isImageFile('C:\\site\\images\\Photo.JPEG'));
        self::assertFalse(PathGuard::isImageFile('images/noextension'));
        self::assertFalse(PathGuard::isImageFile('images/.hidden.png'));
        self::assertSame(['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico'], PathGuard::imageExtensions());
    }

    /**
     * The extra allowed extensions restrict the upload types, except fonts and SVG; large SVG
     * files and wrong MIME types are refused.
     */
    public function testUploadRestrictionsAndSizes(): void
    {
        $tmp = $this->dir . '/upload.tmp';
        file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        PathGuard::assertUploadAllowed('pixel.PNG', $tmp, ['JPG', 'png']);
        $this->assertDenied(static fn () => PathGuard::assertUploadAllowed('pixel.png', $tmp, ['jpg']), 400);
        // A PNG is not a PDF.
        $this->assertDenied(static fn () => PathGuard::assertUploadAllowed('pixel.pdf', $tmp), 400);

        $font = $this->dir . '/font.tmp';
        // Fixed bytes: random ones are sometimes detected as another type (zlib, DOS executable, ...).
        file_put_contents($font, str_repeat("\x00\xff\x13\x37", 16));
        // Fonts bypass the extra list (the MIME type of these bytes is application/octet-stream).
        PathGuard::assertUploadAllowed('font.woff2', $font, ['jpg']);

        $svg = $this->dir . '/icon.tmp';
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>');
        PathGuard::assertUploadAllowed('icon.svg', $svg, ['jpg']);

        // Larger than 2 MB.
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat('<rect width="1" height="1"/>', 80000) . '</svg>');
        self::assertGreaterThan(2 * 1024 * 1024, filesize($svg));
        $this->assertDenied(static fn () => PathGuard::assertUploadAllowed('icon.svg', $svg), 400);

        // Embedded objects.
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><embed src="x"/></svg>');
        $this->assertDenied(static fn () => PathGuard::assertUploadAllowed('icon.svg', $svg), 400);
    }

    /**
     * assertSafeArchive() checks every entry of a ZIP archive.
     */
    public function testArchivesAreCheckedEntryByEntry(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        $file = $this->dir . '/export.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file, \ZipArchive::CREATE));
        $zip->addFromString('export.yaml', 'a: 1');
        $zip->addFromString('outlines/default/index.yaml', 'b: 2');
        $zip->close();

        self::assertTrue($zip->open($file));
        PathGuard::assertSafeArchive($zip);
        $zip->close();

        // An empty archive has nothing to check.
        $empty = new \ZipArchive();
        self::assertTrue($empty->open($this->dir . '/empty.zip', \ZipArchive::CREATE));
        PathGuard::assertSafeArchive($empty);

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($this->dir . '/evil.zip', \ZipArchive::CREATE));
        $zip->addFromString('export.yaml', 'a: 1');
        $zip->addFromString('../evil.php', '<?php');
        $zip->close();

        self::assertTrue($zip->open($this->dir . '/evil.zip'));
        $this->assertDenied(static fn () => PathGuard::assertSafeArchive($zip), 400);
        $zip->close();
    }

    private function assertDenied(callable $callback, int $code): void
    {
        try {
            $callback();
        } catch (\RuntimeException $e) {
            self::assertSame($code, $e->getCode(), $e->getMessage());

            return;
        }

        self::fail('Expected a RuntimeException with code ' . $code);
    }
}
