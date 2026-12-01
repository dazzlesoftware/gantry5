<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Loads every shared class, interface and trait (src/classes) on the running
 * PHP version. Incompatible signatures, missing interface methods and
 * compile-time deprecations (e.g. implicitly nullable parameters in PHP 8.4)
 * only show up when a class is actually loaded.
 */
final class SharedClassesLoadTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function classes(): iterable
    {
        $root = GENESIS_ROOT . '/src/classes/';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php' || !self::declaresClass($file->getPathname())) {
                continue; // e.g. the icon lists, which are data files
            }
            $class = str_replace(['/', '\\'], '\\', substr(str_replace('\\', '/', $file->getPathname()), strlen($root), -4));
            yield $class => [$class];
        }
    }

    /**
     * @dataProvider classes
     */
    public function testClassLoads(string $class): void
    {
        try {
            $loaded = class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);
        } catch (\Exception $e) {
            // A deprecation raised inside a third-party library is reported, not failed:
            // it has to be fixed by updating the library.
            if (str_contains(str_replace('\\', '/', $e->getFile()), '/vendor/')) {
                self::markTestIncomplete("{$class}: library deprecation on PHP " . PHP_VERSION . ': ' . $e->getMessage() . ' (' . $e->getFile() . ')');
            }
            throw $e;
        }

        self::assertTrue($loaded, "{$class} does not load.");
    }

    private static function declaresClass(string $file): bool
    {
        $tokens = token_get_all((string) file_get_contents($file));
        foreach ($tokens as $index => $token) {
            if (is_array($token) && in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                // Not "Foo::class" or "new class".
                $previous = $tokens[$index - 1][0] ?? null;
                if ($previous !== T_DOUBLE_COLON && $previous !== T_NEW) {
                    return true;
                }
            }
        }

        return false;
    }
}
