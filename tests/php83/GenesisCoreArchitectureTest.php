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

        // The responsive layer is its own per-outline stylesheet, linked right
        // after the static core so theme compiles stay as fast as before.
        $head = $this->read('engines/common/genesis-core/templates/page_head.html.twig');
        $static = strpos($head, 'css-compiled/genesis-core.css');
        $perOutline = strpos($head, 'href="genesis-core-responsive.scss"');
        $themeFiles = strpos($head, '{{ scss }}.scss');
        self::assertIsInt($static);
        self::assertIsInt($perOutline);
        self::assertIsInt($themeFiles);
        self::assertTrue($static < $perOutline && $perOutline < $themeFiles, 'Load order must be static core, responsive layer, theme.');

        $entry = $this->read('engines/common/genesis-core/scss/genesis-core-responsive.scss');
        foreach (['configuration/genesis-core/base', 'genesis-core/responsive', 'genesis-core/theme/breakpoints/containers', 'genesis-core/theme/breakpoints/utilities'] as $import) {
            self::assertStringContainsString('@import "' . $import . '";', $entry);
        }

        $responsive = $this->read('engines/common/genesis-core/scss/genesis-core/_responsive.scss');
        self::assertStringNotContainsString('vendor/bootstrap5/variables', $responsive, 'Bootstrap variables must not leak into theme compiles.');

        self::assertFileDoesNotExist($this->root . '/engines/common/genesis-core/scss/genesis-core/theme/breakpoints/_base.scss');
        foreach (glob($this->root . '/themes/*/common/scss/*.scss') ?: [] as $themeEntry) {
            self::assertStringNotContainsString('genesis-core/theme/breakpoints/base', (string) file_get_contents($themeEntry), $themeEntry);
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

    public function testBootstrapIsVendoredUnmodifiedAtVersion53(): void
    {
        $package = json_decode($this->read('assets/common/package.json'), true);
        self::assertMatchesRegularExpression('/^\^?5\.3\.\d+$/', (string) ($package['dependencies']['bootstrap'] ?? $package['devDependencies']['bootstrap'] ?? ''));

        $vendorButtons = $this->read('engines/common/genesis-core/scss/vendor/bootstrap5/_buttons.scss');
        self::assertStringContainsString('btn-variant-loops', $vendorButtons, 'The vendor tree must stay an unmodified Bootstrap copy.');
        self::assertFileExists($this->root . '/engines/common/genesis-core/scss/vendor/bootstrap5/_maps.scss');

        $genesisButtons = $this->read('engines/common/genesis-core/scss/genesis-core/bootstrap/_buttons.scss');
        self::assertStringNotContainsString('.btn-#{$color}', $genesisButtons);

        $bootstrap = $this->read('engines/common/genesis-core/scss/genesis-core/_bootstrap.scss');
        self::assertStringContainsString('@import "bootstrap/buttons";', $bootstrap);
        self::assertStringNotContainsString('vendor/bootstrap5/buttons"', $bootstrap);

        $compiled = $this->read('engines/common/genesis-core/css-compiled/genesis-core.css');
        self::assertDoesNotMatchRegularExpression('/^\.btn-primary\s*\{/m', $compiled);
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

        // The administration still uses .hide (e.g. the "Inheriting from"
        // overlay of particle forms), so the admin stylesheet defines it.
        self::assertMatchesRegularExpression('/\[data-genesis-container\] \.hide \{\s*display: none !important;/', $this->read('platforms/common/css-compiled/g-admin.css'));
        self::assertStringContainsString("' hide'", $this->read('platforms/common/templates/forms/fields/genesis/inherit.html.twig'));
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
            // Pruned while walking: temporary test sites (tests/.sites) appear and disappear
            // while other test runs are going, end-to-end test output (tests/e2e/artifacts) is replaced
            // by every end-to-end run, and dependency folders are large.
            $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($this->root . '/' . $root, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $file): bool => !$file->isDir() || !in_array($file->getFilename(), ['.sites', 'node_modules', 'vendor', '.git', 'artifacts'], true)
            ));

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
