<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * A platform class with the same name as a shared class replaces it on that platform
 * (src/platforms/<platform>/classes/Genesis/X.php replaces src/classes/Genesis/X.php). Shared code
 * calls the shared class's API, so the replacement must offer every public method of the shared
 * class, its own or inherited.
 *
 * Found by the end-to-end tests: Genesis::restart() called ThemeList::reset(), which the Joomla
 * ThemeList did not have (500 on every admin page that restarts Genesis); the WordPress
 * ThemeInstaller had no loadExtension() (admin Install page) and the WordPress Exporter no all()
 * (admin Export page).
 */
final class PlatformClassReplacementTest extends TestCase
{
    /**
     * Methods a replacement does not need, with the reason. May only shrink.
     *
     * @var array<string, string>
     */
    private const KNOWN = [
        'grav/Genesis/Framework/Assignments.php::page' => 'Not called by shared code (each platform lists its own assignment types).',
        'joomla/Genesis/Framework/Assignments.php::page' => 'Not called by shared code (each platform lists its own assignment types).',
        'phpbb/Genesis/Framework/Assignments.php::page' => 'Not called by shared code (each platform lists its own assignment types).',
        'wordpress/Genesis/Framework/Assignments.php::page' => 'Not called by shared code (each platform lists its own assignment types).',
        'grav/Genesis/Framework/Services/ErrorServiceProvider.php::__construct' => 'The shared constructor has no required arguments; callers use `new ErrorServiceProvider()`.',
        'grav/Genesis/Framework/Services/ErrorServiceProvider.php::hideSensitiveData' => 'Internal helper of the shared error page; Grav uses its own error handling.',
        'wordpress/Genesis/Framework/Exporter.php::all' => 'WordPress exports widget positions only; the Export page answers 403 without all().',
        'wordpress/Genesis/Framework/Exporter.php::outlines' => 'WordPress exports widget positions only.',
        'wordpress/Genesis/Framework/Exporter.php::menus' => 'WordPress exports widget positions only.',
        'wordpress/Genesis/Framework/Exporter.php::articles' => 'WordPress exports widget positions only.',
        'wordpress/Genesis/Framework/Exporter.php::categories' => 'WordPress exports widget positions only.',
        'wordpress/Genesis/Framework/Exporter.php::getOutlineAssignments' => 'WordPress exports widget positions only.',
    ];

    private string $root;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', dirname(__DIR__, 2));
    }

    public function testReplacementsOfferThePublicMethodsOfTheSharedClass(): void
    {
        $missing = [];
        $pairs = 0;
        foreach (glob($this->root . '/src/platforms/*/classes') ?: [] as $base) {
            $platform = basename(dirname($base));
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $relative = substr($path, strlen($base) + 1);
                $shared = "{$this->root}/src/classes/{$relative}";
                if (!str_ends_with($path, '.php') || !is_file($shared)) {
                    continue;
                }
                $pairs++;
                $available = $this->publicMethods($path, $platform);
                foreach (array_diff($this->publicMethods($shared, null), $available) as $method) {
                    $missing[] = "{$platform}/{$relative}::{$method}";
                }
            }
        }

        self::assertGreaterThan(20, $pairs, 'Replacement classes found.');
        sort($missing);
        $known = array_keys(self::KNOWN);
        sort($known);
        self::assertSame($known, $missing, 'Public methods of a shared class missing from its platform replacement (KNOWN lists the accepted ones, with the reason).');
    }

    /**
     * Public methods declared in the file or inherited from the classes it extends (resolved in the
     * platform's classes first, then the shared classes).
     *
     * @return string[]
     */
    private function publicMethods(string $file, ?string $platform, int $depth = 0): array
    {
        $source = (string) file_get_contents($file);
        preg_match_all('/^\s*(?:(?:final|abstract)\s+)*public\s+(?:static\s+)?function\s+&?(\w+)/m', $source, $matches);
        $methods = $matches[1];

        if ($depth < 10 && preg_match('/^\s*(?:(?:final|abstract)\s+)*class\s+\w+\s+extends\s+([\\\\\w]+)/m', $source, $extends)) {
            $parent = $this->resolveClass($extends[1], $source);
            $parentFile = $this->classFile($parent, $platform);
            if ($parentFile !== null && $parentFile !== $file) {
                $methods = array_merge($methods, $this->publicMethods($parentFile, $platform, $depth + 1));
            }
        }

        return array_values(array_unique($methods));
    }

    private function resolveClass(string $name, string $source): string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }
        $first = explode('\\', $name)[0];
        if (preg_match_all('/^use\s+([\\\\\w]+)(?:\s+as\s+(\w+))?\s*;/m', $source, $uses, PREG_SET_ORDER)) {
            foreach ($uses as $use) {
                $alias = $use[2] ?? '';
                $alias = $alias !== '' ? $alias : substr(strrchr('\\' . $use[1], '\\'), 1);
                if ($alias === $first) {
                    return $use[1] . substr($name, strlen($first));
                }
            }
        }
        $namespace = preg_match('/^namespace\s+([\\\\\w]+)\s*;/m', $source, $ns) ? $ns[1] . '\\' : '';

        return $namespace . $name;
    }

    private function classFile(string $class, ?string $platform): ?string
    {
        $relative = str_replace('\\', '/', $class) . '.php';
        $candidates = $platform !== null ? ["{$this->root}/src/platforms/{$platform}/classes/{$relative}"] : [];
        $candidates[] = "{$this->root}/src/classes/{$relative}";
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
