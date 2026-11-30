<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Guards the Genesis Core architecture: the former Nucleus engine is gone,
 * Bootstrap's $grid-breakpoints is the single breakpoint definition, and the
 * breakpoint-dependent Bootstrap output is compiled per theme.
 */
final class GenesisCoreArchitectureTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testFormerNucleusEngineIsFullyRemoved(): void
    {
        foreach (['common', 'grav', 'joomla', 'phpbb', 'wordpress'] as $platform) {
            self::assertDirectoryDoesNotExist($this->root . "/engines/{$platform}/nucleus");
            self::assertDirectoryExists($this->root . "/engines/{$platform}/genesis-core");
        }

        self::assertDirectoryDoesNotExist($this->root . '/platforms/joomla/genesis_nucleus');
        self::assertFileExists($this->root . '/platforms/joomla/genesis_core/genesis_core.xml');

        $offenders = [];
        foreach ($this->sourceFiles(['php', 'twig', 'yaml', 'scss', 'xml', 'js', 'json', 'bat', 'sh', 'ps1', 'ini']) as $file) {
            if (preg_match('/nucleus/i', (string) file_get_contents($file))) {
                $offenders[] = substr($file, strlen($this->root) + 1);
            }
        }

        self::assertSame([], $offenders, 'Source files still reference the former Nucleus engine.');
    }

    public function testEngineNameAndTwigNamespaceAreGenesisCore(): void
    {
        $platform = $this->read('src/classes/Genesis/Framework/Base/Platform.php');
        $theme = $this->read('src/classes/Genesis/Component/Theme/AbstractTheme.php');
        $blueprint = $this->read('platforms/common/blueprints/genesis/theme/configuration.yaml');

        self::assertStringContainsString("getEnginePaths(string \$name = 'genesis-core')", $platform);
        self::assertStringContainsString("findResources('genesis-engine://templates'), 'genesis-core')", $theme);
        self::assertStringContainsString('default: genesis-core', $blueprint);
    }

    public function testBootstrapBreakpointsAreTheOnlyBreakpointSystem(): void
    {
        $offenders = [];
        foreach ($this->sourceFiles(['scss']) as $file) {
            if (str_contains($file, '/vendor/')) {
                continue;
            }

            if (preg_match('/@include\s+breakpoint\s*\(|@mixin\s+breakpoint\s*\(/', (string) file_get_contents($file))) {
                $offenders[] = substr($file, strlen($this->root) + 1);
            }
        }

        self::assertSame([], $offenders, 'The retired breakpoint() mixin is still used.');

        $breakpoints = $this->read('engines/common/genesis-core/scss/configuration/genesis-core/_breakpoints.scss');
        self::assertMatchesRegularExpression('/\$grid-breakpoints:\s*\(\s*xs:\s*0,\s*sm:\s*\$breakpoints-large-mobile-container,\s*md:\s*\$breakpoints-tablet-container,\s*lg:\s*\$breakpoints-desktop-container,\s*xl:\s*\$breakpoints-large-desktop-container\s*\)/', $breakpoints);

        $mixins = $this->read('engines/common/genesis-core/scss/genesis-core/mixins/_breakpoints.scss');
        self::assertStringContainsString('vendor/bootstrap5/mixins/breakpoints', $mixins);

        $layout = $this->read('engines/common/genesis-core/scss/configuration/genesis-core/_layout.scss');
        self::assertStringContainsString('$container-max-widths', $layout);
        self::assertStringContainsString('$grid-gutter-width:             0', $layout);
    }

    public function testResponsiveBootstrapOutputIsCompiledPerTheme(): void
    {
        $bootstrap = $this->read('engines/common/genesis-core/scss/genesis-core/_bootstrap.scss');
        self::assertStringContainsString('make-grid-columns($breakpoints: (xs: 0))', $bootstrap);
        self::assertStringNotContainsString('vendor/bootstrap5/grid"', $bootstrap);
        self::assertStringNotContainsString('vendor/bootstrap5/containers"', $bootstrap);

        $themeLayer = $this->read('engines/common/genesis-core/scss/genesis-core/theme/breakpoints/_base.scss');
        self::assertStringContainsString('@import "../../responsive";', $themeLayer);

        $responsive = $this->read('engines/common/genesis-core/scss/genesis-core/_responsive.scss');
        self::assertStringNotContainsString('vendor/bootstrap5/variables', $responsive, 'Bootstrap variables must not leak into theme compiles.');

        foreach (glob($this->root . '/themes/*/common/scss/*.scss') ?: [] as $entry) {
            $theme = basename(dirname($entry, 3));
            if (basename($entry, '.scss') !== $theme) {
                continue;
            }

            self::assertStringContainsString('@import "genesis-core/theme/breakpoints/base";', (string) file_get_contents($entry), $entry);
        }

        $compiled = $this->read('engines/common/genesis-core/css-compiled/genesis-core.css');
        foreach (['.col-md-', '.col-lg-', '.d-md-', '.offset-sm-', 'max-width: 1140px'] as $breakpointDependent) {
            self::assertStringNotContainsString($breakpointDependent, $compiled);
        }
        self::assertStringContainsString('.col-6', $compiled);
        self::assertStringContainsString('.d-none', $compiled);
    }

    public function testNoSecondBootstrapStylesheetIsBuilt(): void
    {
        self::assertFileDoesNotExist($this->root . '/engines/joomla/genesis-core/scss/bootstrap5.scss');
        self::assertFileDoesNotExist($this->root . '/engines/joomla/genesis-core/css-compiled/bootstrap5.css');
        self::assertStringNotContainsString('bootstrap5.scss', $this->read('gulpfile.js'));
    }

    public function testRetiredUtilityAliasesAreGone(): void
    {
        $utilities = $this->read('engines/common/genesis-core/scss/genesis-core/_utilities.scss');
        foreach (['.float-left', '.float-right', '.hide ', '.full-height', '.visible-print', '.hidden-print'] as $alias) {
            self::assertStringNotContainsString($alias, $utilities);
        }

        foreach (['.nomarginall', '.nopaddingall', '.equal-height', '.g-flushed', '.hidden'] as $layoutClass) {
            self::assertStringContainsString($layoutClass, $utilities);
        }
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($this->root . '/' . $path);
        self::assertIsString($contents, $path);

        return $contents;
    }

    /**
     * @param list<string> $extensions
     * @return list<string>
     */
    private function sourceFiles(array $extensions): array
    {
        $files = [];
        $roots = ['src', 'engines', 'platforms', 'themes', 'bin', 'assets/common/application', 'tests'];
        $skip = '#[\\\\/](vendor|node_modules|dist|css-compiled|js)[\\\\/]|\.min\.|GenesisCoreArchitectureTest\.php$#';

        foreach ($roots as $root) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->root . '/' . $root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (!$file->isFile() || !in_array($file->getExtension(), $extensions, true) || preg_match($skip, $path)) {
                    continue;
                }

                $files[] = $path;
            }
        }

        return $files;
    }
}
