<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Stylesheet;

use DazzleSoftware\Toolbox\File\File;
use Genesis\Component\Config\Config;
use Genesis\Component\Stylesheet\Scss\Functions;
use Genesis\Component\Stylesheet\ScssCompiler;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The SCSS compiler with small stylesheets of the temporary site (theme/scss, compiled into
 * media/css-compiled): the Genesis SCSS functions (url(), fonts), warnings, source maps,
 * production output, compilation errors, and needsCompile(), which decides from the metadata
 * of the last compilation whether a stylesheet must be rebuilt.
 */
final class ScssCompilerBranchesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
        new Document();
    }

    private function compiler(bool $production = false): ScssCompiler
    {
        if ($production) {
            $global = $this->genesis['global']->toArray();
            $global['production'] = true;
            unset($this->genesis['global']);
            $this->genesis['global'] = static fn () => new Config($global);
        }

        // A new request: the locator does not remember files missing before the last compilation.
        $this->genesis['locator']->clearCache();

        $compiler = new ScssCompiler();
        self::assertSame('genesis-theme://css-compiled', $compiler->getTarget(), 'The default target.');
        $compiler->setTarget('genesis-media://css-compiled')->setPaths(['genesis-theme://scss'])->setFiles(['test']);

        return $compiler;
    }

    private function meta(): string
    {
        return $this->genesis['locator']->findResource('genesis-cache://theme/scss/test.css.php', true, true);
    }

    private function css(string $name = 'test'): string
    {
        $path = $this->site . "/media/css-compiled/{$name}.css";
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /**
     * url(): theme-relative "../" paths, streams, absolute URLs (http:// becomes //), and the
     * missing parameter.
     */
    public function testUrlFunction(): void
    {
        $this->siteFile('theme/images/logo.png', 'png');
        $this->siteFile('theme/scss/test.scss', implode("\n", [
            '.a { background: url("../images/logo.png"); }',
            '.b { background: url("genesis-theme://images/logo.png"); }',
            '.c { background: url("http://example.com/x.png"); }',
            '.d { background: url("https://example.com/y.png"); }',
            '.e { background: url("../../outside.png"); }',
            '',
        ]));

        self::assertTrue($this->compiler()->compileFile('test'));
        $css = $this->css();

        self::assertStringContainsString("url('../../theme/images/logo.png')", $css, 'Relative to the compiled file.');
        self::assertSame(2, substr_count($css, "url('../../theme/images/logo.png')"), 'A stream gives the same URL.');
        self::assertStringContainsString("url('//example.com/x.png')", $css);
        self::assertStringContainsString("url('https://example.com/y.png')", $css);
        self::assertStringContainsString('GENESIS DEVELOPMENT MODE ENABLED', $css);
        self::assertStringContainsString('/*# sourceMappingURL=test.css.map */', $css);
        $map = json_decode((string) file_get_contents($this->site . '/media/css-compiled/test.css.map'), true);
        self::assertIsArray($map);
        self::assertNotEmpty($map['sources']);
    }

    /**
     * The Genesis font functions: Google fonts (one URL per font), font families, and the local
     * fonts of the theme (setFonts(): one URL, or a URL per weight).
     */
    public function testFontFunctions(): void
    {
        $this->siteFile('theme/scss/test.scss', implode("\n", [
            '$google: "family=Open+Sans:400,700";',
            '$local: "Roboto, Lato, sans-serif";',
            '.g1 { u: get-font-url($google); }',
            '.g2 { u: inspect(get-font-url($google)); }',
            '.g3 { u: inspect(get-font-url($local)); }',
            '.f1 { font-family: get-font-family($google); }',
            '.f2 { font-family: get-font-family($local); }',
            '.l1 { fonts: inspect(get-local-fonts($local, $google)); }',
            '.l2 { fonts: inspect(get-local-fonts("unknown")); }',
            '.w1 { weights: inspect(get-local-font-weights(roboto)); }',
            '.w2 { weights: inspect(get-local-font-weights(unknown)); }',
            '.u1 { u: get-local-font-url(roboto, 700); }',
            '.u2 { u: inspect(get-local-font-url(roboto, 700)); }',
            '.u3 { u: get-local-font-url(lato); }',
            '.u4 { u: inspect(get-local-font-url(lato, 900)); }',
            '',
        ]));

        $compiler = $this->compiler();
        $compiler->setFonts(['Roboto' => [400 => 'fonts/roboto-400', 700 => 'fonts/roboto-700'], 'Lato' => 'fonts/lato']);
        self::assertTrue($compiler->compileFile('test'));
        $css = $this->css();

        self::assertStringContainsString('.g1 {' . "\n" . '  u: "//fonts.googleapis.com/css?family=Open+Sans:400,700";', $css);
        self::assertMatchesRegularExpression('/\.g2 \{\s*u: false;/', $css, 'Once per font.');
        self::assertMatchesRegularExpression('/\.g3 \{\s*u: false;/', $css, 'Not a Google font.');
        self::assertMatchesRegularExpression('/\.f1 \{\s*font-family: "Open Sans";/', $css);
        self::assertMatchesRegularExpression('/\.f2 \{\s*font-family: "Roboto", "Lato", sans-serif;/', $css);
        self::assertMatchesRegularExpression('/\.l1 \{\s*fonts: "roboto", "lato";/', $css, 'Google fonts are not local.');
        self::assertMatchesRegularExpression('/\.l2 \{\s*fonts: \(\);/', $css);
        self::assertMatchesRegularExpression('/\.w1 \{\s*weights: 400, 700;/', $css);
        self::assertMatchesRegularExpression('/\.w2 \{\s*weights: \(\);/', $css);
        self::assertMatchesRegularExpression('/\.u1 \{\s*u: fonts\/roboto-700;/', $css);
        self::assertMatchesRegularExpression('/\.u2 \{\s*u: false;/', $css, 'Once per weight.');
        self::assertMatchesRegularExpression('/\.u3 \{\s*u: fonts\/lato;/', $css, 'Weight 400 by default.');
        self::assertMatchesRegularExpression('/\.u4 \{\s*u: false;/', $css);
    }

    /**
     * Calls the SCSS compiler cannot make: url() without its parameter, and
     * get-local-font-url() without arguments.
     */
    public function testFunctionsWithoutArguments(): void
    {
        $functions = new Functions();
        $functions->setFonts(['' => [400 => 'fonts/unnamed']]);

        self::assertSame('fonts/unnamed', $functions->libGetLocalFontUrl([])->getText(), 'No name and weight 400.');
        self::assertFalse($functions->libGetLocalFontUrl([])->isTruthy(), 'Once per font.');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('url() is missing parameter');
        $functions->libUrl([]);
    }

    /**
     * Warnings of the compilation are kept per file.
     */
    public function testWarnings(): void
    {
        $this->siteFile('theme/scss/test.scss', "@warn \"First\";\n@warn \"Second\";\n.a { color: red; }\n");
        $compiler = $this->compiler();

        self::assertTrue($compiler->compileFile('test'));

        $warnings = $compiler->getWarnings();
        self::assertCount(2, $warnings['test']);
        self::assertStringContainsString('First', $warnings['test'][0]);
        self::assertStringContainsString('Second', $warnings['test'][1]);
    }

    /**
     * Production mode: compressed output starting with the checksum (a UTF-8 BOM of non-ASCII
     * output is removed), no development comment, no source map, no metadata.
     */
    public function testProductionOutput(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a::before { content: \"\u{2192}\"; }\n");
        $compiler = $this->compiler(true);

        self::assertTrue($compiler->compileFile('test'));
        $css = $this->css();

        self::assertMatchesRegularExpression('#^/\*[0-9a-f]{32}\*/\n\.a::before\{content:"\x{2192}"\}#u', $css);
        self::assertStringNotContainsString('DEVELOPMENT MODE', $css);
        self::assertStringNotContainsString('sourceMappingURL', $css);
        self::assertFileDoesNotExist($this->meta());
    }

    /**
     * An SCSS error fails with the file name, and the target is not left behind empty.
     */
    public function testCompilationErrors(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: \$undefined; }\n");
        $compiler = $this->compiler();

        try {
            $compiler->compileFile('test');
            self::fail('An SCSS error throws.');
        } catch (\RuntimeException $e) {
            self::assertSame(500, $e->getCode());
            self::assertStringContainsString("CSS Compilation on file 'test.scss' failed on error", $e->getMessage());
        }
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css');

        // A PHP error inside a function is a fatal error of the compilation.
        $this->siteFile('theme/scss/test.scss', ".a { v: boom(); }\n");
        $compiler->registerFunction('boom', static function (): never {
            throw new \LogicException('Boom');
        });
        try {
            $compiler->compileFile('test');
            self::fail('An error of a function throws.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Boom', $e->getMessage());
        }
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css');
    }

    /**
     * A target stream without a folder to write into fails instead of compiling into nothing.
     */
    public function testTargetWithoutFolder(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $this->genesis['locator']->addPath('genesis-nowhere', '', []);
        $compiler = $this->compiler()->setTarget('genesis-nowhere://css');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("the target 'genesis-nowhere://css/test.css' cannot be written");
        $compiler->compileFile('test');
    }

    /**
     * A stylesheet locked by another process is not compiled twice.
     */
    public function testLockedTargetIsSkipped(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $path = $this->siteFile('media/css-compiled/test.css', 'old');
        $handle = fopen($path, 'cb');
        self::assertTrue(flock($handle, LOCK_EX));

        try {
            self::assertFalse($this->compiler()->compileFile('test'));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            // The compiler keeps its file open (not locked) for the rest of the request.
            $file = File::instance($this->genesis['locator']->findResource('genesis-media://css-compiled/test.css', true, true));
            $file->unlock();
            $file->free();
        }
        self::assertSame('old', $this->css());
    }

    /**
     * needsCompile() in development mode: missing stylesheet or metadata, changed variables,
     * changed or missing imports.
     */
    public function testNeedsCompileInDevelopmentMode(): void
    {
        $this->siteFile('theme/scss/_part.scss', ".p { color: \$accent; }\n");
        $this->siteFile('theme/scss/test.scss', "\$accent: red !default;\n@import \"part\";\n");
        $variables = static fn (): array => ['accent' => '#336699', 'empty' => ''];
        $compiler = $this->compiler();

        self::assertTrue($compiler->needsCompile('test', $variables), 'No stylesheet.');
        self::assertSame(['accent' => '#336699'], $compiler->getVariables(), 'Empty values are left out.');
        self::assertTrue($compiler->compileFile('test'));
        self::assertMatchesRegularExpression('/\.p \{\s*color: #336699;/', $this->css());

        $compiler = $this->compiler();
        self::assertFalse($compiler->needsCompile('test', $variables), 'Up to date.');
        self::assertTrue($compiler->needsCompile('test', static fn (): array => ['accent' => '#000000']), 'Variables changed.');

        // An import changed.
        $meta = $this->meta();
        self::assertFileExists($meta);
        touch($this->site . '/theme/scss/_part.scss', time() + 10);
        clearstatcache();
        self::assertTrue($this->compiler()->needsCompile('test', $variables), 'Import changed.');

        // The stylesheet changed after the compilation.
        self::assertTrue($this->compiler()->compileFile('test'));
        touch($this->site . '/media/css-compiled/test.css', time() + 20);
        clearstatcache();
        self::assertTrue($this->compiler()->needsCompile('test', $variables), 'Timestamp differs.');

        // An import was removed.
        self::assertTrue($this->compiler()->compileFile('test'));
        unlink($this->site . '/theme/scss/_part.scss');
        clearstatcache();
        self::assertTrue($this->compiler()->needsCompile('test', $variables), 'Import missing.');

        // The metadata is for another file, or missing.
        $content = include $meta;
        $content['file'] = 'genesis-media://css-compiled/other.css';
        file_put_contents($meta, '<?php return ' . var_export($content, true) . ';');
        self::assertTrue($this->compiler()->needsCompile('test', $variables), 'Other file.');
        unlink($meta);
        self::assertTrue($this->compiler()->needsCompile('test', $variables), 'No metadata.');
    }

    /**
     * needsCompile() with metadata without imports: compile again only while the stylesheet
     * exists, and imports given as streams.
     */
    public function testNeedsCompileImportsFromMetadata(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $compiler = $this->compiler();
        self::assertTrue($compiler->compileFile('test'));
        $meta = $this->meta();
        $content = include $meta;

        $content['imports'] = [];
        file_put_contents($meta, '<?php return ' . var_export($content, true) . ';');
        self::assertTrue($this->compiler()->needsCompile('test', static fn (): array => []), 'The source exists.');

        $content['imports'] = ['genesis-theme://scss/test.scss' => filemtime($this->site . '/theme/scss/test.scss')];
        file_put_contents($meta, '<?php return ' . var_export($content, true) . ';');
        self::assertFalse($this->compiler()->needsCompile('test', static fn (): array => []), 'Stream import unchanged.');

        $content['imports'] = ['genesis-theme://scss/missing.scss' => 1];
        file_put_contents($meta, '<?php return ' . var_export($content, true) . ';');
        self::assertTrue($this->compiler()->needsCompile('test', static fn (): array => []), 'Stream import missing.');

        $content['imports'] = [str_replace('\\', '/', $this->site) . '/theme/scss/test.scss' => filemtime($this->site . '/theme/scss/test.scss')];
        file_put_contents($meta, '<?php return ' . var_export($content, true) . ';');
        self::assertFalse($this->compiler()->needsCompile('test', static fn (): array => []), 'Absolute import unchanged.');

        unlink($this->site . '/theme/scss/test.scss');
        $content['imports'] = [];
        file_put_contents($meta, '<?php return ' . var_export($content, true) . ';');
        self::assertFalse($this->compiler()->needsCompile('test', static fn (): array => []), 'No source to compile.');
    }

    /**
     * needsCompile() in production mode compares the checksum at the start of the stylesheet.
     */
    public function testNeedsCompileInProductionMode(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $compiler = $this->compiler(true);
        self::assertTrue($compiler->needsCompile('test', static fn (): array => []));
        self::assertTrue($compiler->compileFile('test'));
        $compiler = $this->compiler(true);
        self::assertFalse($compiler->needsCompile('test', static fn (): array => []), 'Checksum matches.');

        $this->siteFile('media/css-compiled/test.css', "/* GENESIS DEVELOPMENT MODE ENABLED.\n */\n.a{}");
        self::assertTrue($compiler->needsCompile('test', static fn (): array => []), 'Compiled in development mode.');

        $this->siteFile('media/css-compiled/test.css', "/*00000000000000000000000000000000*/\n.a{}");
        self::assertTrue($compiler->needsCompile('test', static fn (): array => []), 'Another version.');
    }

    /**
     * setVariables(): breakpoints become rem, colours and units stay, other values are quoted.
     */
    public function testSetVariables(): void
    {
        $compiler = $this->compiler();
        $compiler->setVariables([
            'breakpoints-large' => '960px',
            'breakpoints-small' => '30.5em',
            'breakpoints-medium' => '40rem',
            'number' => '12',
            'color' => '#ffaaff',
            'rgba' => 'rgba(125,200,100,0.3)',
            'size' => '0.5px',
            'named' => 'Red',
            'font' => 'family=Aguafina+Script',
            'short' => '#fff',
            'unset' => '',
        ]);

        self::assertSame([
            'breakpoints-large' => '60rem',
            'breakpoints-small' => '30.5rem',
            'breakpoints-medium' => '40rem',
            'number' => '12',
            'color' => '#ffaaff',
            'rgba' => 'rgba(125,200,100,0.3)',
            'size' => '0.5px',
            'named' => 'Red',
            'font' => "'family=Aguafina+Script'",
            'short' => "'#fff'",
        ], $compiler->getVariables());
    }

    /**
     * findImport(): partials, explicit extensions, plain CSS and URLs (left to the browser),
     * file:// URLs and absolute paths.
     */
    public function testFindImport(): void
    {
        $part = $this->siteFile('theme/scss/sub/_part.scss', '');
        $full = $this->siteFile('theme/scss/full.scss', '');
        $compiler = $this->compiler();
        $norm = static fn (?string $p): ?string => $p === null ? null : str_replace('\\', '/', $p);

        self::assertSame($norm($part), $norm($compiler->findImport('sub/part')));
        self::assertSame($norm($full), $norm($compiler->findImport('full.scss')));
        self::assertNull($compiler->findImport('missing'));
        self::assertNull($compiler->findImport('style.css'));
        self::assertNull($compiler->findImport('https://example.com/x.scss'));
        self::assertSame($norm($full), $norm($compiler->findImport($norm($full))), 'Absolute path.');

        $url = 'file://' . (preg_match('#^[a-zA-Z]:#', $full) ? '/' : '') . str_replace(['\\', ' '], ['/', '%20'], $full);
        self::assertSame($norm($full), $norm($compiler->findImport($url)), 'file:// URL.');
    }
}
