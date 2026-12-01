<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Stylesheets and scripts referenced by stream URL in theme configuration, particle
 * blueprints and templates exist. Regression: the default outlines of 28 themes loaded
 * `genesis-assets://css/animate.css` (a file the themes ship in their own css folder,
 * not in the shared assets), and two error outlines a `demo.css` that does not exist:
 * every page requested them and got a 404.
 *
 *   genesis-assets://   assets/common
 *   genesis-theme://    themes/<theme>/common or a platform folder of the theme
 *   genesis-engine://   engines/<platform>/genesis-core
 */
final class AssetReferencesTest extends TestCase
{
    public function testReferencedAssetsExist(): void
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 2));
        $missing = [];
        $checked = 0;

        foreach (['themes', 'engines'] as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $file): bool => !$file->isDir() || !in_array($file->getFilename(), ['node_modules', 'vendor'], true)
            ));
            foreach ($iterator as $file) {
                if (!in_array($file->getExtension(), ['yaml', 'twig'], true)) {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                $relative = substr($path, strlen($root) + 1);
                preg_match_all('#genesis-(assets|theme|engine)://([\w./-]+\.(?:css|js))\b#', (string) file_get_contents($path), $matches, PREG_SET_ORDER);
                foreach ($matches as [$url, $stream, $file]) {
                    $checked++;
                    if (!$this->exists($root, $relative, $stream, $file)) {
                        $missing[] = "{$relative}: {$url}";
                    }
                }
            }
        }

        self::assertGreaterThan(100, $checked, 'Asset references were found.');
        self::assertSame([], array_values(array_unique($missing)));
    }

    private function exists(string $root, string $relative, string $stream, string $file): bool
    {
        $parts = explode('/', $relative);
        switch ($stream) {
            case 'assets':
                return is_file("{$root}/assets/common/{$file}");
            case 'engine':
                return (bool) glob("{$root}/engines/*/genesis-core/{$file}");
            case 'theme':
                if ($parts[0] !== 'themes') {
                    return true; // Engine templates refer to whatever theme is active.
                }

                return (bool) glob("{$root}/themes/{$parts[1]}/*/{$file}");
        }

        return false;
    }
}
