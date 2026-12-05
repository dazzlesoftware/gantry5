<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Grav theme blueprints (themes/<theme>/grav/blueprints.yaml, made by bin/generate-grav-themes.php)
 * declare what Grav's package manager checks: the Grav versions the theme runs on and the Genesis
 * plugin version it needs.
 *
 * Regressions: the themes required "genesis >=5.5" (Gantry 5's numbering; Genesis is 1.x), which
 * the plugin never satisfies, and declared no compatibility, so Grav 2 listed them as Grav 1.7-only.
 */
final class GravThemeBlueprintsTest extends TestCase
{
    public function testThemesDeclareGravCompatibilityAndASatisfiableGenesisDependency(): void
    {
        $root = dirname(__DIR__, 2);
        $changelog = (string) fgets(fopen($root . '/CHANGELOG.md', 'rb'));
        self::assertMatchesRegularExpression('/^# (\d+\.\d+\.\d+)/', $changelog);
        preg_match('/^# (\d+\.\d+\.\d+)/', $changelog, $m);
        $genesisVersion = $m[1];

        $files = glob($root . '/themes/*/grav/blueprints.yaml') ?: [];
        self::assertGreaterThan(40, count($files));

        $problems = [];
        foreach ($files as $file) {
            $theme = basename(dirname($file, 2));
            $yaml = (string) file_get_contents($file);
            if (!preg_match("/^compatibility:\n  grav: \['1\.7', '2\.0'\]\n/m", $yaml)) {
                $problems[] = "{$theme}: no Grav 1.7/2.0 compatibility";
            }
            if (!preg_match("/- \{ name: genesis, version: '>=([\d.]+)' \}/", $yaml, $dependency)) {
                $problems[] = "{$theme}: no Genesis dependency";
            } elseif (!version_compare($genesisVersion, $dependency[1], '>=')) {
                $problems[] = "{$theme}: requires Genesis >={$dependency[1]}, the plugin is {$genesisVersion}";
            }
        }

        self::assertSame([], $problems);

        $generator = (string) file_get_contents($root . '/bin/generate-grav-themes.php');
        self::assertStringContainsString("grav: ['1.7', '2.0']", $generator, 'The generator writes the same compatibility.');
        self::assertStringContainsString("name: genesis, version: '>=1.0'", $generator);
    }

    /**
     * The generated adapters (blueprints, theme class, SCSS) are what the generator writes today.
     *
     * Regression: the generator still wrote the former breakpoint mixins and Bourbon after the adapters had moved to
     * Bootstrap's, so running it rewrote the SCSS of 46 themes.
     */
    public function testTheGeneratedGravAdaptersAreUpToDate(): void
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/generate-grav-themes.php') . ' --check';
        exec($command . ' 2>&1', $output, $code);

        self::assertSame(0, $code, "Run php bin/generate-grav-themes.php:
" . implode("
", $output));
    }
}
