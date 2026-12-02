<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Twig;

use Genesis\Component\Twig\TwigCacheFilesystem;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The Twig cache of compiled templates in the site's cache folder (keys per PHP version):
 * writing, loading and the timestamp of a cached template, and the errors of a cache
 * folder that cannot be created or a file that cannot be written.
 */
final class TwigCacheFilesystemBranchesTest extends IntegrationTestCase
{
    public function testWriteLoadAndTimestamp(): void
    {
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig/', TwigCacheFilesystem::FORCE_BYTECODE_INVALIDATION);
        $key = $cache->generateKey('page.html.twig', 'TwigTemplate_cached');
        $hash = hash('sha256', 'TwigTemplate_cached-' . PHP_VERSION);

        self::assertSame($this->site . '/cache/twig/' . substr($hash, 0, 2) . "/{$hash}.php", $key, 'One file per class and PHP version.');
        self::assertNotSame($key, $cache->generateKey('page.html.twig', 'TwigTemplate_other'));
        self::assertSame(0, $cache->getTimestamp($key), 'Not cached yet.');
        $cache->load($key);

        $class = 'TwigCacheFilesystemTest_' . bin2hex(random_bytes(4));
        $cache->write($key, "<?php class {$class} {}");
        self::assertFileExists($key);
        self::assertSame(filemtime($key), $cache->getTimestamp($key));

        // Written again into the existing folder.
        $cache->write($key, "<?php class {$class} {}");
        self::assertFalse(class_exists($class, false));
        $cache->load($key);
        self::assertTrue(class_exists($class, false));
    }

    public function testCacheFolderCannotBeCreated(): void
    {
        // A file where the cache folder should be.
        $this->siteFile('cache/twig', 'file');
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to create the cache directory.');
        $cache->write($cache->generateKey('a', 'b'), '<?php');
    }

    public function testCacheFileCannotBeWritten(): void
    {
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig');
        $key = $cache->generateKey('a', 'b');
        // A folder where the cache file should be: it cannot be replaced.
        mkdir($key, 0777, true);

        try {
            $cache->write($key, '<?php');
            self::fail('Writing over a folder fails.');
        } catch (\RuntimeException $e) {
            self::assertSame('Failed to write cache file.', $e->getMessage());
        } finally {
            foreach (glob(dirname($key) . '/*') ?: [] as $file) {
                is_dir($file) ? rmdir($file) : unlink($file);
            }
        }
    }
}
