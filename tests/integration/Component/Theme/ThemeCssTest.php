<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The theme stylesheets (ThemeTrait::css(), updateCss()) and the theme stream.
 */
final class ThemeCssTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        FakeCssCompiler::$outlineWarnings = [];
        FakeCssCompiler::$compiled = [];
        FakeCssCompiler::$variablesUsed = [];

        parent::tearDown();
    }

    public function testCssIsCompiledOnceWhenNeeded(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test\nconfiguration:\n  css:\n    target: genesis-theme://css-compiled\n    paths: [genesis-theme://scss]\n    files: [main]\n");
        $this->siteFile('theme/scss/main.scss', "\$accent: red !default;\nbody { color: \$accent; }\n");
        $this->siteFile('theme/config/default/styles.yaml', "accent: '#123456'\n");
        $theme = $this->bootTheme();

        $url = $theme->css('main');
        self::assertSame('genesis-theme://css-compiled/main.css', $url);
        $file = $this->site . '/theme/css-compiled/main.css';
        self::assertFileExists($file);
        self::assertStringContainsString('#123456', (string) file_get_contents($file));

        // Cached per request.
        unlink($file);
        self::assertSame($url, $theme->css('main'));
        self::assertFileDoesNotExist($file);
    }

    public function testUpdateCssReportsEachWarningOnce(): void
    {
        $this->fakeCompiler();
        $this->siteFile('theme/config/other/styles.yaml', "base:\n  color: '#fff'\n");
        $this->siteFile('theme/config/third/styles.yaml', '');
        FakeCssCompiler::$outlineWarnings = [
            'default' => ['main' => ['one', 'two'], '__TITLE__' => ['Theme']],
            'other' => ['main' => ['one'], 'extra' => ['three']],
            'third' => ['main' => ['two']],
        ];
        $theme = $this->bootTheme();

        $warnings = $theme->updateCss(['default' => 'Default', 'other' => 'Other', 'third' => 'Third']);

        self::assertSame(['default', 'other', 'third'], FakeCssCompiler::$compiled);
        // The style settings of the outline.
        $variables = array_keys(FakeCssCompiler::$variablesUsed[1]);
        $particleStyles = array_filter($variables, static fn (string $name): bool => str_starts_with($name, 'particle-'));
        self::assertSame(['base-color'], array_values(array_diff($variables, $particleStyles)));
        // And the defaults of the Particle Styles of the engine (genesis-core/blueprints/styles).
        self::assertContains('particle-button-background', $particleStyles);
        self::assertSame([
            'default' => ['main' => ['one', 'two']],
            'other' => ['extra' => ['three']],
            // The title of the warnings (a compiler may give one).
            '__TITLE__' => ['Theme'],
        ], $warnings);
    }

    public function testUpdateCssOfEveryOutlineRemovesTheOldFiles(): void
    {
        $this->fakeCompiler();
        $this->siteFile('theme/css-compiled/old.css', 'old');
        $theme = $this->bootTheme();

        self::assertSame([], $theme->updateCss());

        self::assertFileDoesNotExist($this->site . '/theme/css-compiled/old.css');
        self::assertDirectoryExists($this->site . '/theme/css-compiled');
        // Every outline of the theme, the system outlines too.
        self::assertSame(['default', '_body_only', '_error', '_offline'], FakeCssCompiler::$compiled);
    }

    public function testRegisterStream(): void
    {
        $theme = $this->bootTheme();
        $this->siteFile('themes/test/common/from-theme.txt', 'theme');
        $this->siteFile('save/saved.txt', 'saved');

        $theme->registerStream($this->site . '/save');

        $locator = $this->genesis['locator'];
        self::assertTrue($locator->schemeExists('genesis-themes-test'));
        self::assertSame('theme', file_get_contents((string) $locator->findResource('genesis-theme://from-theme.txt')));
        self::assertSame('saved', file_get_contents((string) $locator->findResource('genesis-theme://saved.txt')));
    }

    private function fakeCompiler(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', 'details:
  name: Test
configuration:
  css:
    compiler: ' . FakeCssCompiler::class . "\n    target: genesis-theme://css-compiled\n");
    }
}
