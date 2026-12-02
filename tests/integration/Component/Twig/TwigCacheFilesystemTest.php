<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Twig;

use Genesis\Component\Twig\TwigCacheFilesystem;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The Twig template cache in files: compiled templates written into the cache folder, loaded
 * from there by a new environment, and the errors when the folder cannot be written.
 */
final class TwigCacheFilesystemTest extends IntegrationTestCase
{
    private function environment(TwigCacheFilesystem $cache, array $templates): Environment
    {
        return new Environment(new ArrayLoader($templates), ['cache' => $cache, 'auto_reload' => true]);
    }

    public function testKeysAreInTheCacheFolder(): void
    {
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig/');
        $key = $cache->generateKey('index.html.twig', '__TwigTemplate_abc');
        $hash = hash('sha256', '__TwigTemplate_abc-' . PHP_VERSION);

        self::assertSame($this->site . '/cache/twig/' . substr($hash, 0, 2) . '/' . $hash . '.php', $key);
        self::assertSame($key, (new TwigCacheFilesystem($this->site . '/cache/twig\\'))->generateKey('other', '__TwigTemplate_abc'), 'The key depends on the class only.');
        self::assertNotSame($key, $cache->generateKey('index.html.twig', '__TwigTemplate_def'));
    }

    public function testCompiledTemplatesAreWrittenAndLoaded(): void
    {
        $folder = $this->site . '/cache/twig';
        $cache = new TwigCacheFilesystem($folder, TwigCacheFilesystem::FORCE_BYTECODE_INVALIDATION);
        $twig = $this->environment($cache, ['hello' => 'Hello {{ name }}!']);

        self::assertSame('Hello World!', $twig->render('hello', ['name' => 'World']));

        $key = $cache->generateKey('hello', $twig->getTemplateClass('hello'));
        self::assertFileExists($key);
        self::assertStringContainsString('Hello ', (string) file_get_contents($key));
        self::assertSame(filemtime($key), $cache->getTimestamp($key));
        self::assertCount(1, glob($folder . '/*/*.php') ?: [], 'One file, no temporary files left.');

    }

    public function testCachedTemplatesAreNotCompiledAgain(): void
    {
        $folder = $this->site . '/cache/twig';
        $templates = ['cached' => 'Fresh {{ name }} ' . bin2hex(random_bytes(4))];
        $cache = new TwigCacheFilesystem($folder);
        $twig = $this->environment($cache, $templates);

        // A compiled file in the cache (changed: proves that it is used as it is).
        $class = $twig->getTemplateClass('cached');
        $source = $twig->compileSource($twig->getLoader()->getSourceContext('cached'));
        $key = $cache->generateKey('cached', $class);
        $cache->write($key, str_replace('Fresh ', 'Cached ', $source));
        self::assertFalse(class_exists($class, false));

        self::assertStringStartsWith('Cached Twig ', $twig->render('cached', ['name' => 'Twig']));
        self::assertTrue(class_exists($class, false), 'load() included the compiled file.');
    }

    public function testMissingFiles(): void
    {
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig');
        $key = $cache->generateKey('missing', '__TwigTemplate_missing');

        self::assertSame(0, $cache->getTimestamp($key));
        $cache->load($key);
        self::assertFalse(class_exists('__TwigTemplate_missing', false));
    }

    public function testWritingIntoAnExistingFolder(): void
    {
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig');
        $first = $this->site . '/cache/twig/ab/first.php';
        $second = $this->site . '/cache/twig/ab/second.php';

        $cache->write($first, '<?php // first');
        $cache->write($second, '<?php // second');
        $cache->write($first, '<?php // replaced');

        self::assertSame('<?php // replaced', file_get_contents($first));
        self::assertSame('<?php // second', file_get_contents($second));
    }

    public function testTheCacheFolderCannotBeCreated(): void
    {
        // A file where the folder should be.
        $this->siteFile('cache/twig', 'not a folder');
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to create the cache directory.');
        $cache->write($this->site . '/cache/twig/ab/key.php', '<?php');
    }

    public function testTheCacheFileCannotBeWritten(): void
    {
        // A folder where the file should be: it cannot be replaced.
        $key = $this->site . '/cache/twig/ab/key.php';
        mkdir($key, 0777, true);
        $cache = new TwigCacheFilesystem($this->site . '/cache/twig');

        try {
            $cache->write($key, '<?php');
            self::fail('The file cannot be written.');
        } catch (\RuntimeException $e) {
            self::assertSame('Failed to write cache file.', $e->getMessage());
        }
        self::assertDirectoryExists($key);
    }
}
