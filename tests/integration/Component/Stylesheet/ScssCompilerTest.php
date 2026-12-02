<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Stylesheet;

use Genesis\Component\Stylesheet\ScssCompiler;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use ScssPhp\ScssPhp\Value\SassArgumentList;
use ScssPhp\ScssPhp\Value\SassString;
use ScssPhp\ScssPhp\Value\Value;

/**
 * The SCSS compiler: compiling theme stylesheets into the media folder (development and
 * production output, source maps, warnings, errors), the Genesis SCSS functions (url(), fonts,
 * custom functions), imports and the checks that decide whether a file needs to be compiled.
 */
final class ScssCompilerTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->bootTheme();
        new Document();
        // The import path exists before the compilers are created (setPaths() keeps existing folders).
        mkdir($this->site . '/theme/scss', 0777, true);
    }

    protected function tearDown(): void
    {
        new Document();

        parent::tearDown();
    }

    private function production(bool $production): void
    {
        $global = $this->genesis['global'];
        $global->set('production', $production);
    }

    private function compiler(array $files = ['test']): ScssCompiler
    {
        $compiler = new ScssCompiler();

        return $compiler
            ->setTarget('genesis-media://css-compiled')
            ->setPaths(['genesis-theme://scss'])
            ->setFiles($files);
    }

    /**
     * A compiler of a new request: the resource locator caches the files it found (or not).
     */
    private function fresh(): ScssCompiler
    {
        $this->genesis['locator']->clearCache();

        return $this->compiler();
    }

    private function meta(string $name): string
    {
        return (string) $this->genesis['locator']->findResource("genesis-cache://theme/scss/{$name}.css.php", true, true);
    }

    private function css(string $name): string
    {
        $file = $this->site . "/media/css-compiled/{$name}.css";
        self::assertFileExists($file);

        return (string) file_get_contents($file);
    }

    private function compile(string $scss, ?ScssCompiler $compiler = null): string
    {
        $this->siteFile('theme/scss/test.scss', $scss);
        $compiler ??= $this->compiler();
        self::assertTrue($compiler->compileFile('test'));

        return $this->css('test');
    }

    public function testDevelopmentOutput(): void
    {
        $this->siteFile('theme/scss/_partial.scss', ".partial { margin: 0; }\n");
        $this->siteFile('theme/scss/test.scss', "@import 'partial';\n.a { color: \$accent; }\n");
        $compiler = $this->compiler();
        $compiler->setVariables(['accent' => '#123456']);

        self::assertTrue($compiler->compileFile('test'));
        $css = $this->css('test');

        self::assertStringStartsWith('/* GENESIS DEVELOPMENT MODE ENABLED.', $css);
        self::assertMatchesRegularExpression('/\.a \{\n  color: #123456;\n\}/', $css, 'Expanded output.');
        self::assertStringContainsString('.partial', $css);
        self::assertStringEndsWith('/*# sourceMappingURL=test.css.map */', $css, 'The source map is a separate file.');

        $map = json_decode((string) file_get_contents($this->site . '/media/css-compiled/test.css.map'), true);
        self::assertIsArray($map);
        self::assertSame(3, $map['version']);
        $sources = str_replace('\\', '/', implode(' ', $map['sources']));
        self::assertStringContainsString('/theme/scss/test.scss', $sources);
        self::assertStringContainsString('/theme/scss/_partial.scss', $sources);

        // The meta file: what the CSS was compiled from.
        $meta = include $this->meta('test');
        self::assertSame('genesis-media://css-compiled/test.css', $meta['file']);
        self::assertSame(['accent' => '#123456'], $meta['variables']);
        self::assertSame(['test.scss', '_partial.scss'], array_keys($meta['imports']), 'Imports relative to the import path.');
        self::assertSame(filemtime($this->site . '/media/css-compiled/test.css'), $meta['timestamp']);
        self::assertSame(md5($css), $meta['md5']);
        self::assertSame([], $compiler->getWarnings());
    }

    public function testProductionOutput(): void
    {
        $this->production(true);
        $css = $this->compile(".a { color: red; }\n.b::after { content: \"é\"; }\n");

        self::assertMatchesRegularExpression('#^/\*[0-9a-f]{32}\*/\n#', $css, 'Starts with the checksum.');
        self::assertSame(36, strpos($css, "\n"));
        self::assertStringNotContainsString("\xEF\xBB\xBF", $css, 'No byte order mark after the checksum.');
        self::assertStringContainsString('.a{color:red}', $css, 'Compressed.');
        self::assertStringNotContainsString('sourceMappingURL', $css);
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css.map');
        self::assertFileDoesNotExist($this->meta('test'), 'No meta file in production.');
    }

    public function testAnEmptyStylesheet(): void
    {
        $this->production(true);
        $css = $this->compile("// Nothing.\n");

        self::assertMatchesRegularExpression('#^/\*[0-9a-f]{32}\*/\n$#', $css);
    }

    public function testOutlineFilesAndCompileAll(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $this->siteFile('theme/scss/other.scss', ".b { color: blue; }\n");
        $compiler = $this->compiler(['test', 'other'])->setConfiguration('blog');

        self::assertSame('genesis-media://css-compiled', $compiler->getTarget());
        self::assertSame('genesis-media://css-compiled/test_blog.css', $compiler->getCssUrl('test'));
        $compiler->compileAll();

        self::assertStringContainsString('color: red', $this->css('test_blog'));
        self::assertStringContainsString('color: blue', $this->css('other_blog'));

        // null keeps the current values.
        $compiler->setTarget(null)->setConfiguration(null)->setPaths(null)->setFiles(null)->setFonts(null);
        self::assertSame('genesis-media://css-compiled/test_blog.css', $compiler->getCssUrl('test'));
        $compiler->setConfiguration('default');
        self::assertSame('genesis-media://css-compiled/test.css', $compiler->getCssUrl('test'));
    }

    public function testWarnings(): void
    {
        $compiler = $this->compiler();
        $this->compile("@warn \"First warning\";\n@warn \"Second warning\";\n.a { color: red; }\n", $compiler);

        $warnings = $compiler->getWarnings()['test'] ?? [];
        self::assertCount(2, $warnings);
        self::assertStringContainsString('First warning', $warnings[0]);
        self::assertStringContainsString('Second warning', $warnings[1]);
    }

    public function testErrors(): void
    {
        $compiler = $this->compiler();
        $this->siteFile('theme/scss/test.scss', ".a { color: \$undefined; }\n");

        try {
            $compiler->compileFile('test');
            self::fail('An SCSS error fails the compilation.');
        } catch (\RuntimeException $e) {
            self::assertSame(500, $e->getCode());
            self::assertStringStartsWith("ERROR: CSS Compilation on file 'test.scss' failed on error: ", $e->getMessage());
            self::assertStringContainsString('Undefined variable', $e->getMessage());
        }
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css', 'No empty CSS file is left.');

        // An exception from a custom function.
        $compiler->registerFunction('explode', static function (): SassString {
            throw new \LogicException('Exploded');
        });
        $this->siteFile('theme/scss/test.scss', ".a { color: explode(); }\n");
        try {
            $compiler->compileFile('test');
            self::fail('An exception fails the compilation.');
        } catch (\RuntimeException $e) {
            self::assertStringStartsWith("ERROR: CSS Compilation on file 'test.scss' failed on", $e->getMessage());
            self::assertStringContainsString('Exploded', $e->getMessage());
        }
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css');

        // A missing file.
        try {
            $compiler->compileFile('missing');
            self::fail('A missing file fails the compilation.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString("'missing.scss'", $e->getMessage());
        }
    }

    public function testAFileLockedByAnotherProcessIsNotCompiled(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $path = $this->siteFile('media/css-compiled/test.css', 'old');
        $handle = fopen($path, 'cb+');
        self::assertNotFalse($handle);
        self::assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        // The lock is held for the whole call: wait briefly, then give up without compiling.
        $wait = ScssCompiler::$lockWaitSeconds;
        ScssCompiler::$lockWaitSeconds = 0.3;
        try {
            $start = microtime(true);
            self::assertFalse($this->compiler()->compileFile('test'));
            self::assertGreaterThanOrEqual(0.25, microtime(true) - $start, 'It waited for the other process.');
        } finally {
            ScssCompiler::$lockWaitSeconds = $wait;
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        self::assertSame('old', file_get_contents($path));
        // Regression: the target file stayed open (Windows could not delete or replace it).
        self::assertTrue(unlink($path));
    }

    /**
     * Regression (found by the end-to-end tests): a request that found the stylesheet locked by
     * another process (the first requests after a cache clear) returned at once, and its page linked
     * a stylesheet that was not written yet (an unstyled page). It now waits for the other process.
     */
    public function testAStylesheetBeingCompiledByAnotherProcessIsWaitedFor(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }
");
        $path = $this->siteFile('media/css-compiled/test.css', '');
        $script = '$h = fopen($argv[1], "cb+"); flock($h, LOCK_EX); echo "locked
"; fflush(STDOUT);'
            . ' usleep(800000); ftruncate($h, 0); fwrite($h, ".a{color:red}"); fflush($h); flock($h, LOCK_UN); fclose($h);';
        $process = proc_open([PHP_BINARY, '-n', '-r', $script, $path], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        self::assertSame("locked
", fgets($pipes[1]), 'The other process holds the lock.');

        try {
            $start = microtime(true);
            self::assertFalse($this->compiler()->compileFile('test'), 'Not compiled twice.');
            self::assertGreaterThanOrEqual(0.5, microtime(true) - $start, 'It waited for the other process.');
            self::assertSame('.a{color:red}', file_get_contents($path), 'The stylesheet is complete when it returns.');
        } finally {
            fclose($pipes[1]);
            proc_close($process);
        }
    }

    public function testUrlFunction(): void
    {
        $this->siteFile('theme/images/bg.png', 'png');
        $css = $this->compile(implode("\n", [
            '.theme { background: url("../images/bg.png"); }',
            '.stream { background: url("genesis-theme://images/bg.png"); }',
            '.missing { background: url("genesis-theme://images/missing.png"); }',
            '.http { background: url("http://example.com/a.png"); }',
            '.https { background: url("https://example.com/a.png"); }',
            '.data { background: url("data:image/png;base64,AAAA"); }',
            '.up { background: url("../../outside.png"); }',
            '',
        ]));

        // Relative to the CSS file (media/css-compiled), so the site can be moved.
        self::assertStringContainsString(".theme {\n  background: url('../../theme/images/bg.png');", $css);
        self::assertStringContainsString(".stream {\n  background: url('../../theme/images/bg.png');", $css);
        self::assertStringContainsString(".missing {\n  background: url('../../theme/images/missing.png');", $css, 'Where the file would be.');
        self::assertStringContainsString(".http {\n  background: url('//example.com/a.png');", $css, 'No mixed content.');
        self::assertStringContainsString(".https {\n  background: url('https://example.com/a.png');", $css);
        self::assertStringContainsString(".data {\n  background: url('data:image/png;base64,AAAA');", $css);
        self::assertStringContainsString(".up {\n  background: url('../../outside.png');", $css, 'Only one ../ points to the theme.');
    }

    public function testGoogleFontFunctions(): void
    {
        $compiler = $this->compiler();
        $css = $this->compile(implode("\n", [
            '$font: "family=Open+Sans:400,700&subset=latin";',
            '$url: get-font-url($font);',
            '@if $url { @import url($url); }',
            '.a { font-family: get-font-family($font); }',
            '.b { content: inspect(get-font-url($font)); }',
            '.c { content: inspect(get-font-url("Roboto, sans-serif")); }',
            '.d { font-family: get-font-family("Roboto, \'Noto Sans\', sans-serif"); }',
            '.e { font-family: get-font-family(cursive); }',
            '',
        ]), $compiler);

        self::assertStringContainsString('@import url("//fonts.googleapis.com/css?family=Open+Sans:400,700&subset=latin");', $css);
        self::assertStringContainsString('font-family: "Open Sans";', $css);
        self::assertStringContainsString(".b {\n  content: false;", $css, 'Each Google font URL is returned once.');
        self::assertStringContainsString(".c {\n  content: false;", $css, 'No URL for local fonts.');
        self::assertStringContainsString('font-family: "Roboto", "Noto Sans", sans-serif;', $css);
        self::assertStringContainsString('font-family: cursive;', $css);

        // A new compilation returns the URLs again.
        $css = $this->compile(".b { content: inspect(get-font-url('family=Lato')); }\n", $compiler);
        self::assertStringContainsString('//fonts.googleapis.com/css?family=Lato', $css);
    }

    public function testFontFamilyLeavesOutEmptyNames(): void
    {
        // Regression: empty names (a trailing or double comma) became "" in the font list.
        $css = $this->compile(".a { font-family: get-font-family('Roboto, , sans-serif,'); }\n");

        self::assertStringContainsString('font-family: "Roboto", sans-serif;', $css);
    }

    public function testLocalFontFunctions(): void
    {
        $compiler = $this->compiler()->setFonts([
            'Roboto' => [400 => 'genesis-theme://fonts/roboto-400', 700 => 'genesis-theme://fonts/roboto-700'],
            'Lato' => 'genesis-theme://fonts/lato',
        ]);
        $css = $this->compile(implode("\n", [
            '$fonts: get-local-fonts("Roboto, sans-serif", "family=Lato", lato, missing);',
            '.fonts { content: inspect($fonts); }',
            '.weights { content: inspect(get-local-font-weights(roboto)); }',
            '.lato-weights { content: inspect(get-local-font-weights(lato)); }',
            '.no-weights { content: inspect(get-local-font-weights(missing)); }',
            '.url { content: get-local-font-url(roboto, 700); }',
            '.again { content: inspect(get-local-font-url(roboto, 700)); }',
            '.default-weight { content: get-local-font-url("lato"); }',
            '.missing { content: inspect(get-local-font-url(roboto, 900)); }',
            '',
        ]), $compiler);

        self::assertStringContainsString('.fonts {' . "\n" . '  content: "roboto", "lato";', $css, 'Local fonts only, lower case, once each.');
        self::assertStringContainsString(".weights {\n  content: 400, 700;", $css);
        self::assertStringContainsString(".lato-weights {\n  content: (400,);", $css, 'A single URL is weight 400.');
        self::assertStringContainsString(".no-weights {\n  content: ();", $css);
        self::assertStringContainsString(".url {\n  content: genesis-theme://fonts/roboto-700;", $css);
        self::assertStringContainsString(".again {\n  content: false;", $css, 'Each font URL is returned once.');
        self::assertStringContainsString(".default-weight {\n  content: genesis-theme://fonts/lato;", $css);
        self::assertStringContainsString(".missing {\n  content: false;", $css);
    }

    public function testCustomFunctions(): void
    {
        $compiler = $this->compiler();
        // Without an argument declaration, the arguments are given as one argument list.
        $double = static fn (array $args): Value => new SassString(str_repeat($args[0]->asList()[0]->getText(), 2), false);

        // Registered before the compilation.
        self::assertSame($compiler, $compiler->registerFunction('double', $double));
        $css = $this->compile(".a { content: double(ab); }\n", $compiler);
        self::assertStringContainsString('content: abab;', $css);

        // Registered on the compiler of the last compilation and kept for the next ones.
        $compiler->registerFunction('count-args', static function (array $args): Value {
            self::assertInstanceOf(SassArgumentList::class, $args[0]);

            return new SassString((string) \count($args[0]->asList()), false);
        });
        $css = $this->compile(".a { content: double(x); width: count-args(1, 2, 3); }\n", $compiler);
        self::assertStringContainsString('content: xx;', $css);
        self::assertStringContainsString('width: 3;', $css, 'Without a declaration, any arguments.');

        // Unregistered: a plain CSS function.
        self::assertSame($compiler, $compiler->unregisterFunction('double'));
        $css = $this->compile(".a { content: double(x); }\n", $compiler);
        self::assertStringContainsString('content: double(x);', $css);
    }

    public function testImports(): void
    {
        $this->siteFile('theme/scss/_partial.scss', ".partial { a: b; }\n");
        $this->siteFile('theme/scss/sub/full.scss', ".full { a: b; }\n");
        $this->siteFile('theme/scss/other.scss', ".other { a: b; }\n");
        $compiler = $this->compiler();
        $base = str_replace('\\', '/', $this->site . '/theme/scss');

        self::assertNull($compiler->findImport('style.css'), 'Plain CSS is left to the browser.');
        self::assertNull($compiler->findImport('https://example.com/style'));
        self::assertNull($compiler->findImport('missing'));
        self::assertSame($base . '/_partial.scss', str_replace('\\', '/', (string) $compiler->findImport('partial')));
        self::assertSame($base . '/_partial.scss', str_replace('\\', '/', (string) $compiler->findImport('partial.scss')));
        self::assertSame($base . '/sub/full.scss', str_replace('\\', '/', (string) $compiler->findImport('sub/full')));
        // Absolute paths and file:// URLs (scssphp 2) of existing files.
        self::assertSame($base . '/other.scss', $compiler->findImport($base . '/other.scss'));
        $url = 'file://' . (preg_match('#^[a-zA-Z]:#', $base) ? '/' : '') . str_replace(' ', '%20', $base) . '/other.scss';
        self::assertSame($base . '/other.scss', $compiler->findImport($url));
        self::assertNull($compiler->findImport($base . '/missing.scss'));
    }

    public function testNeedsCompileInDevelopment(): void
    {
        $this->siteFile('theme/scss/_partial.scss', ".partial { a: b; }\n");
        $this->siteFile('theme/scss/test.scss', "@import 'partial';\n.a { color: red; }\n");
        $variables = static fn (): array => ['accent' => '#123456'];

        $compiler = $this->compiler();
        self::assertTrue($compiler->needsCompile('test', $variables), 'No CSS file.');
        self::assertSame(['accent' => '#123456'], $compiler->getVariables(), 'The variables are set.');
        $compiler->compileFile('test');
        $compiler->resetCache();

        $compiler = $this->fresh();
        self::assertFalse($compiler->needsCompile('test', $variables), 'Up to date.');
        self::assertTrue($compiler->needsCompile('test', static fn (): array => ['accent' => '#654321']), 'Changed variables.');

        // A changed import.
        touch($this->site . '/theme/scss/_partial.scss', time() + 10);
        clearstatcache();
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'A changed import.');

        // A deleted import.
        unlink($this->site . '/theme/scss/_partial.scss');
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'A deleted import.');
    }

    public function testNeedsCompileChecksTheMetaFile(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $variables = static fn (): array => [];
        $css = $this->site . '/media/css-compiled/test.css';
        $meta = $this->meta('test');

        $this->compiler()->compileFile('test');
        self::assertFalse($this->fresh()->needsCompile('test', $variables));

        // CSS changed after it was compiled.
        touch($css, time() + 10);
        clearstatcache();
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'The CSS file changed.');

        // Meta file of another file.
        $data = include $meta;
        file_put_contents($meta, '<?php return ' . var_export(['file' => 'genesis-media://css-compiled/other.css'] + $data, true) . ';');
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'Meta data of another file.');

        // No meta file.
        unlink($meta);
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'No meta file.');

        // Meta data without imports: compiled if the file exists.
        file_put_contents($meta, '<?php return ' . var_export(['file' => 'genesis-media://css-compiled/test.css', 'timestamp' => filemtime($css), 'variables' => [], 'imports' => []], true) . ';');
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'No recorded imports: the file exists.');
        unlink($this->site . '/theme/scss/test.scss');
        self::assertFalse($this->fresh()->needsCompile('test', $variables), 'No recorded imports and no file.');

        // A stream import.
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        file_put_contents($meta, '<?php return ' . var_export(['file' => 'genesis-media://css-compiled/test.css', 'timestamp' => filemtime($css), 'imports' => ['genesis-theme://scss/test.scss' => filemtime($this->site . '/theme/scss/test.scss')]], true) . ';');
        self::assertFalse($this->fresh()->needsCompile('test', $variables), 'A stream import that did not change.');
    }

    public function testNeedsCompileInProduction(): void
    {
        $this->siteFile('theme/scss/test.scss', ".a { color: red; }\n");
        $variables = static fn (): array => ['accent' => 'red'];

        // Compiled in development mode.
        $this->compiler()->compileFile('test');
        $this->production(true);
        $compiler = $this->fresh();
        self::assertTrue($compiler->needsCompile('test', $variables), 'Development CSS.');
        self::assertSame(['accent' => 'red'], $compiler->getVariables());

        $compiler->compileFile('test');
        self::assertFalse($this->fresh()->needsCompile('test', $variables), 'Compiled for this theme version.');

        file_put_contents($this->site . '/media/css-compiled/test.css', "/*00000000000000000000000000000000*/\n.a{}");
        self::assertTrue($this->fresh()->needsCompile('test', $variables), 'Another theme version.');
    }

    public function testVariables(): void
    {
        $compiler = $this->compiler()->setVariables([
            'breakpoints-large' => '75rem',
            'breakpoints-medium' => '960px',
            'breakpoints-small' => '30.5em',
            'breakpoints-mobile' => '30em',
            'spacing' => '1.5rem',
            'color' => '#AbCdEf',
            'overlay' => 'rgba(0, 0, 0, 0.5)',
            'named' => 'RebeccaPurple',
            'count' => '3',
            'family' => 'Open Sans, sans-serif',
            'empty' => '',
            'zero' => '0',
        ]);

        self::assertSame([
            'breakpoints-large' => '75rem',
            'breakpoints-medium' => '60rem',
            'breakpoints-small' => '30.5rem',
            'breakpoints-mobile' => '30em',
            'spacing' => '1.5rem',
            'color' => '#AbCdEf',
            'overlay' => 'rgba(0, 0, 0, 0.5)',
            'named' => 'RebeccaPurple',
            'count' => '3',
            'family' => "'Open Sans, sans-serif'",
        ], $compiler->getVariables(), 'Empty values are left out, breakpoints in rem, other values quoted.');

        // The encoded variables are SCSS values.
        $css = $this->compile(".a { width: \$breakpoints-medium; font-family: \$family; color: \$named; }\n", $compiler);
        self::assertStringContainsString('width: 60rem;', $css);
        self::assertStringContainsString('font-family: "Open Sans, sans-serif";', $css);
        self::assertStringContainsString('color: RebeccaPurple;', $css);
    }

    public function testResetClearsTheUsedFonts(): void
    {
        $compiler = $this->compiler()->setFonts(['roboto' => 'genesis-theme://fonts/roboto']);
        $scss = ".a { content: inspect(get-local-font-url(roboto)); content: inspect(get-local-font-url(roboto)); }\n";

        $css = $this->compile($scss, $compiler);
        self::assertStringContainsString('content: genesis-theme://fonts/roboto;', $css);
        self::assertStringContainsString('content: false;', $css);

        self::assertSame($compiler, $compiler->reset());
        self::assertStringContainsString('content: genesis-theme://fonts/roboto;', $this->compile($scss, $compiler));
    }
}
