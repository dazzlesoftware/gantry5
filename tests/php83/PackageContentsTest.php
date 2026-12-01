<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * The installation packages built by `composer build-dev` / `bin/build` (dist/):
 *
 * - every file listed in a package's MD5SUMS is in the package with that checksum;
 * - the shared administration (platforms/common/templates) and the shared engine
 *   (engines/common/genesis-core particles and templates) are complete;
 * - no development files ship: PHPUnit and its libraries (a web-reachable vendor/phpunit
 *   is a known attack surface), test folders, caches of the test runs, VCS folders.
 *
 * Skipped when no packages were built (dist/ is git-ignored build output).
 */
final class PackageContentsTest extends TestCase
{
    private const PACKAGES = [
        'wordpress' => 'wordpress-pkg_genesis_develop.zip',
        'grav' => 'grav-pkg_genesis_develop.zip',
        'joomla' => 'joomla-pkg_genesis_develop.zip',
        'phpbb' => 'phpbb-ext_dazzlesoftware_genesis_develop.zip',
    ];

    private const DEVELOPMENT = '#(^|/)(vendor/(phpunit|sebastian|phar-io|theseer|myclabs)/|\.phpunit\.result\.cache$|\.git/|node_modules/|tests?/\.sites/)#';

    public static function packages(): iterable
    {
        foreach (self::PACKAGES as $platform => $file) {
            yield $platform => [$platform, $file];
        }
    }

    /**
     * @dataProvider packages
     */
    public function testChecksumsMatch(string $platform, string $file): void
    {
        $checked = 0;
        foreach ($this->archives($file) as $name => $zip) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if (!str_ends_with($entry, 'MD5SUMS')) {
                    continue;
                }
                $base = substr($entry, 0, -strlen('MD5SUMS'));
                $mismatched = [];
                foreach (preg_split('/\R/', (string) $zip->getFromIndex($i), -1, PREG_SPLIT_NO_EMPTY) as $line) {
                    [$path, $md5] = array_pad(explode("\t", $line, 2), 2, '');
                    $contents = $zip->getFromName($base . $path);
                    if ($contents === false || md5($contents) !== trim($md5)) {
                        $mismatched[] = $path;
                    }
                    $checked++;
                }
                self::assertSame([], $mismatched, "{$name}: files missing or changed after MD5SUMS was written.");
            }
        }

        if ($checked === 0) {
            $this->addToAssertionCount(1); // Packages without a checksum list (Joomla outer package).
        }
    }

    /**
     * @dataProvider packages
     */
    public function testNoDevelopmentFilesShip(string $platform, string $file): void
    {
        $found = [];
        foreach ($this->archives($file) as $name => $zip) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if (preg_match(self::DEVELOPMENT, $entry)) {
                    $found[] = "{$name}: " . preg_replace('#^(.*?vendor/[^/]+/[^/]+/).*$#', '$1...', $entry);
                }
            }
        }

        self::assertSame([], array_values(array_unique($found)), 'Build the packages with `composer build-dev` (composer install --no-dev).');
    }

    /**
     * @dataProvider packages
     */
    public function testSharedAdministrationAndEngineAreComplete(string $platform, string $file): void
    {
        $entries = [];
        foreach ($this->archives($file) as $zip) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entries[] = (string) $zip->getNameIndex($i);
            }
        }
        $all = "\n" . implode("\n", $entries) . "\n";
        $root = dirname(__DIR__, 2);

        $missing = [];
        foreach ($this->files($root . '/platforms/common/templates/forms') as $template) {
            if (!str_contains($all, "/templates/forms/{$template}\n")) {
                $missing[] = "admin template forms/{$template}";
            }
        }
        foreach (glob($root . '/engines/common/genesis-core/particles/*.{yaml,twig}', GLOB_BRACE) ?: [] as $particle) {
            if (!str_contains($all, '/particles/' . basename($particle) . "\n")) {
                $missing[] = 'engine particle ' . basename($particle);
            }
        }

        self::assertSame([], $missing);
    }

    /**
     * The package and the packages inside it (Joomla's package holds one zip per extension).
     *
     * @return array<string, \ZipArchive>
     */
    private function archives(string $file): array
    {
        $path = dirname(__DIR__, 2) . '/dist/' . $file;
        if (!is_file($path)) {
            $this->markTestSkipped("No package dist/{$file}: build the packages with `composer build-dev`.");
        }

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path) === true, "{$file} opens.");
        $archives = [$file => $zip];

        $tmp = sys_get_temp_dir() . '/genesis-package-test-' . getmypid();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if (str_ends_with($entry, '.zip')) {
                @mkdir($tmp, 0777, true);
                $inner = $tmp . '/' . basename($entry);
                file_put_contents($inner, $zip->getFromIndex($i));
                $nested = new \ZipArchive();
                if ($nested->open($inner) === true) {
                    $archives[$file . '!' . basename($entry)] = $nested;
                }
            }
        }

        return $archives;
    }

    /**
     * @return list<string> files below the folder, relative to it
     */
    private function files(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $dir)) + 1);
        }

        return $files;
    }
}
