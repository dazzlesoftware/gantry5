<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content;

use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Component\Content\Document\HtmlDocument;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The shared HTML document (platform documents extend it): the styles, scripts and HTML that
 * particles add (priorities, order, de-duplication, locations, nested blocks), frameworks,
 * escaping, and the URLs of streams and files (timestamps, domain, URLs in HTML).
 */
final class HtmlDocumentTest extends IntegrationTestCase
{
    private int $timestampAge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
        // The page's document (a new document starts with an empty asset stack, as on each request).
        $this->genesis['document'];
        new Document();
        $this->timestampAge = HtmlDocument::$timestamp_age;
        // The default (a week; IntegrationTestCase disables the timestamps for the other tests).
        HtmlDocument::$timestamp_age = (int) (new \ReflectionProperty(HtmlDocument::class, 'timestamp_age'))->getDefaultValue();
    }

    protected function tearDown(): void
    {
        HtmlDocument::$timestamp_age = $this->timestampAge;
        new Document();

        parent::tearDown();
    }

    public function testStylesAreOrderedByPriorityThenByOrderAdded(): void
    {
        self::assertTrue(Document::addStyle('https://example.com/low.css', -5));
        self::assertTrue(Document::addStyle('https://example.com/first.css'));
        self::assertTrue(Document::addStyle(['href' => 'https://example.com/high.css', 'media' => 'print'], 10));
        self::assertTrue(Document::addStyle('https://example.com/second.css'));
        self::assertTrue(Document::addInlineStyle('.a{color:red}', 5));

        self::assertSame([
            '<link rel="stylesheet" href="https://example.com/high.css" type="text/css" media="print" />',
            '<style>.a{color:red}</style>',
            '<link rel="stylesheet" href="https://example.com/first.css" type="text/css" />',
            '<link rel="stylesheet" href="https://example.com/second.css" type="text/css" />',
            '<link rel="stylesheet" href="https://example.com/low.css" type="text/css" />',
        ], Document::getStyles());
    }

    public function testDuplicateAssetsAreAddedOnce(): void
    {
        Document::addStyle('https://example.com/a.css');
        Document::addStyle('https://example.com/b.css');
        // The same file again: one link, with the last priority.
        Document::addStyle('https://example.com/a.css', 20);
        Document::addInlineStyle('.x{}');
        Document::addInlineStyle(['content' => '.x{}']);

        self::assertSame([
            '<link rel="stylesheet" href="https://example.com/a.css" type="text/css" />',
            '<link rel="stylesheet" href="https://example.com/b.css" type="text/css" />',
            '<style>.x{}</style>',
        ], Document::getStyles());

        Document::addScript('https://example.com/a.js');
        Document::addScript(['src' => 'https://example.com/a.js', 'defer' => true]);
        Document::addInlineScript('var a = 1;');
        Document::addInlineScript('var a = 1;');
        self::assertSame([
            '<script type="text/javascript" defer="defer" src="https://example.com/a.js"></script>',
            '<script type="text/javascript">var a = 1;</script>',
        ], Document::getScripts());

        Document::addHtml('<div id="modal"></div>');
        Document::addHtml('<div id="modal"></div>');
        self::assertSame(['<div id="modal"></div>'], Document::getHtml());
    }

    public function testScriptsAttributesTypesAndLocations(): void
    {
        Document::addScript(['src' => 'https://example.com/module.js', 'type' => 'module', 'async' => '1'], 0, 'footer');
        Document::addScript(['src' => 'https://example.com/both.js', 'async' => true, 'defer' => true], 1, 'footer');
        Document::addInlineScript(['content' => '{"a":1}', 'type' => 'application/ld+json'], 0, 'footer');
        Document::addInlineStyle(['content' => '.b{}', 'type' => 'text/less'], 0, 'footer');

        self::assertSame([], Document::getScripts(), 'Nothing in the head.');
        self::assertSame([
            '<script type="text/javascript" async="async" defer="defer" src="https://example.com/both.js"></script>',
            '<script type="module" async="async" src="https://example.com/module.js"></script>',
            '<script type="application/ld+json">{"a":1}</script>',
        ], Document::getScripts('footer'));
        self::assertSame(['<style type="text/less">.b{}</style>'], Document::getStyles('footer'));

        // Attribute values are escaped.
        Document::addStyle(['href' => 'https://example.com/a.css?x="><script>', 'media' => 'screen" onload="x']);
        self::assertSame(['<link rel="stylesheet" href="https://example.com/a.css?x=&quot;&gt;&lt;script&gt;" type="text/css" media="screen&quot; onload=&quot;x" />'], Document::getStyles());
    }

    public function testEmptyAssetsAreRefused(): void
    {
        self::assertFalse(Document::addStyle(''));
        self::assertFalse(Document::addStyle(['media' => 'print']));
        self::assertFalse(Document::addInlineStyle(''));
        self::assertFalse(Document::addScript(''));
        self::assertFalse(Document::addScript(['async' => true]));
        self::assertFalse(Document::addInlineScript(['content' => '']));
        self::assertFalse(Document::addHtml(''));
        self::assertSame([], Document::getStyles());
        self::assertSame([], Document::getScripts());
        self::assertSame([], Document::getHtml());
        self::assertSame([], Document::getHtml('top'));
    }

    public function testHtmlIsOrderedByPriority(): void
    {
        Document::addHtml('<p>1</p>');
        Document::addHtml('<p>first</p>', 5);
        Document::addHtml('<p>2</p>');
        Document::addHtml('<p>top</p>', 0, 'top');

        self::assertSame(['<p>first</p>', '<p>1</p>', '<p>2</p>'], Document::getHtml());
        self::assertSame(['<p>top</p>'], Document::getHtml('top'));
    }

    public function testHeaderTags(): void
    {
        self::assertTrue(Document::addHeaderTag(['tag' => 'link', 'rel' => 'stylesheet', 'href' => 'https://example.com/a.css'], 'head', 1));
        self::assertFalse(Document::addHeaderTag(['tag' => 'link', 'rel' => 'icon', 'href' => 'favicon.ico']), 'Only stylesheets.');
        self::assertFalse(Document::addHeaderTag(['tag' => 'link', 'href' => 'x.css']));
        self::assertTrue(Document::addHeaderTag(['tag' => 'style', 'content' => '.a{}']));
        self::assertFalse(Document::addHeaderTag(['tag' => 'style', 'content' => '']));
        self::assertTrue(Document::addHeaderTag(['tag' => 'script', 'src' => 'https://example.com/a.js', 'defer' => '']));
        self::assertTrue(Document::addHeaderTag(['tag' => 'script', 'content' => 'run();'], 'footer'));
        self::assertFalse(Document::addHeaderTag(['tag' => 'script', 'content' => '']));
        self::assertFalse(Document::addHeaderTag(['tag' => 'meta', 'name' => 'x', 'content' => 'y']));

        self::assertSame(['<link rel="stylesheet" href="https://example.com/a.css" type="text/css" />', '<style>.a{}</style>'], Document::getStyles());
        self::assertSame(['<script type="text/javascript" defer="defer" src="https://example.com/a.js"></script>'], Document::getScripts());
        self::assertSame(['<script type="text/javascript">run();</script>'], Document::getScripts('footer'));
    }

    public function testNestedBlocksShareTheirAssets(): void
    {
        Document::addStyle('https://example.com/page.css');

        // A particle renders into its own block (push), which is then added to the page.
        Document::push();
        Document::addStyle('https://example.com/particle.css', 5);
        Document::addStyle('https://example.com/page.css');
        Document::addScript('https://example.com/particle.js', 0, 'footer');
        Document::addFramework('lightcase');
        self::assertSame(['<link rel="stylesheet" href="https://example.com/particle.css" type="text/css" />', '<link rel="stylesheet" href="https://example.com/page.css" type="text/css" />'], Document::getStyles(), 'The particle block only.');
        $block = Document::pop();
        self::assertInstanceOf(HtmlBlock::class, $block);

        self::assertSame(['<link rel="stylesheet" href="https://example.com/page.css" type="text/css" />'], Document::getStyles(), 'Not added to the page yet.');
        new Document();
        self::assertSame([], Document::getStyles(), 'A new document has an empty stack.');

        Document::addStyle('https://example.com/page.css');
        $document = $this->genesis['document'];
        $document->addBlock($block);
        self::assertSame([
            '<link rel="stylesheet" href="https://example.com/particle.css" type="text/css" />',
            '<link rel="stylesheet" href="https://example.com/page.css" type="text/css" />',
        ], Document::getStyles(), 'Page and particle assets, once each, by priority.');
        self::assertSame(['<script type="text/javascript" src="https://example.com/particle.js"></script>'], Document::getScripts('footer'));

        // Frameworks of nested blocks are registered too.
        Document::registerAssets();
        $footer = Document::getScripts('footer');
        self::assertCount(2, $footer);
        // By priority: the framework (11) first.
        self::assertMatchesRegularExpression('#^<script type="text/javascript" src="/assets/common/js/lightcase\.js(\?[0-9a-f]+)?"></script>$#', $footer[0]);
        self::assertSame('<script type="text/javascript" src="https://example.com/particle.js"></script>', $footer[1]);

        // Cached blocks (particle HTML cache) keep their assets.
        $copy = new HtmlBlock();
        $copy->build($block->toArray());
        self::assertSame($block->toArray()['styles'], $copy->toArray()['styles']);
        self::assertSame(['lightcase' => 1], $copy->toArray()['frameworks']);
        self::assertSame(['styles', 'scripts', 'frameworks', 'html'], array_values(array_intersect(['styles', 'scripts', 'frameworks', 'html'], array_keys($copy->getAssets()))));
    }

    public function testFrameworks(): void
    {
        self::assertFalse(Document::addFramework('jquery'), 'Unknown framework.');
        self::assertFalse(Document::load('unknown'));
        self::assertTrue(Document::load('bootstrap.5'));
        foreach (['mootools', 'mootools.framework', 'mootools.core', 'mootools.more'] as $removed) {
            // MooTools was removed (unused, loaded from a CDN): unknown, nothing is loaded.
            self::assertFalse(Document::addFramework($removed), $removed);
        }
        self::assertTrue(Document::addFramework('lightcase.init'));
        self::assertTrue(Document::addFramework('lightcase.init'));

        Document::registerAssets();

        // Bootstrap 5 is part of Genesis Core: nothing to add. No framework loads a remote file.
        self::assertSame([], Document::getScripts());
        $footer = Document::getScripts('footer');
        self::assertCount(1, $footer);
        self::assertMatchesRegularExpression('#^<script type="text/javascript" src="/assets/common/js/lightcase\.js(\?[0-9a-f]+)?"></script>$#', $footer[0]);
        $styles = Document::getStyles();
        self::assertCount(1, $styles);
        self::assertStringContainsString('href="/assets/common/css/lightcase.css', $styles[0]);
    }

    public function testStreamUrlsInStylesAndScripts(): void
    {
        HtmlDocument::$timestamp_age = 0;
        $this->siteFile('media/site.css', 'a{}');
        $this->siteFile('media/site.js', '');

        Document::addStyle('genesis-media://site.css');
        Document::addScript('genesis-media://site.js');
        Document::addStyle('genesis-media://missing.css');

        $media = '/' . $this->relative('media');
        self::assertSame([
            "<link rel=\"stylesheet\" href=\"{$media}/site.css\" type=\"text/css\" />",
            "<link rel=\"stylesheet\" href=\"{$media}/missing.css\" type=\"text/css\" />",
        ], Document::getStyles(), 'A missing stream file links to where it would be saved.');
        self::assertSame(["<script type=\"text/javascript\" src=\"{$media}/site.js\"></script>"], Document::getScripts());
    }

    public function testUrl(): void
    {
        HtmlDocument::$timestamp_age = 0;
        $this->siteFile('media/logo.png', 'png');
        $media = '/' . $this->relative('media');

        self::assertNull(Document::url(null));
        self::assertNull(Document::url(''));
        self::assertNull(Document::url(['x']));
        self::assertSame('#top', Document::url('#top'));
        self::assertSame('?a=1%202', Document::url('?a=1 2'));
        self::assertSame('https://example.com/a%20b.png?x=1#y', Document::url('https://example.com/a b.png?x=1#y'), 'External: kept, spaces encoded.');
        self::assertSame('//cdn.example.com/a.js', Document::url('//cdn.example.com/a.js'), 'Protocol relative: external.');
        self::assertSame('mailto:info@example.com', Document::url('mailto:info@example.com'), 'Not a stream: external.');
        self::assertSame('http://localhost:8080/x', Document::url('http://localhost:8080/x'));

        // Streams.
        self::assertSame("{$media}/logo.png", Document::url('genesis-media://logo.png'));
        self::assertSame("{$media}/logo.png?v=2#f", Document::url('genesis-media://logo.png?v=2#f'));
        self::assertSame("http://genesis.test{$media}/logo.png", Document::url('genesis-media://logo.png', true), 'With the domain.');
        self::assertNull(Document::url('genesis-media://missing.png'));
        self::assertSame("{$media}/missing.png", Document::url('genesis-media://missing.png', null, null, false), 'Where the file would be saved.');
        self::assertSame('/assets/common/js/main.js', Document::url('genesis-assets://js/main.js', null, 0));

        // Paths.
        self::assertSame('/images/a.png', Document::url('/images/a.png'), 'Absolute paths are kept.');
        self::assertSame('/images/a%20b.png', Document::url('images/a b.png'), 'Relative paths become absolute.');
        self::assertSame('./a.png', Document::url('./a.png'));
        self::assertSame('../a.png', Document::url('../a.png'));
        self::assertSame('?q=1', Document::url('?q=1'));

        // URLs that cannot be parsed: no URL, or the URL as given (HTML filter).
        self::assertNull(Document::url('http:///a b'));
        self::assertSame('http:///a%20b', Document::url('http:///a b', null, null, false));
    }

    public function testTimestampsAreAddedToRecentlyChangedFiles(): void
    {
        $file = $this->siteFile('media/new.css', 'a{}');
        $old = $this->siteFile('media/old.css', 'a{}');
        touch($old, time() - 30 * 86400);
        $media = '/' . $this->relative('media');
        $stamp = sprintf('%x', filemtime($file));

        self::assertSame("{$media}/new.css?{$stamp}", Document::url('genesis-media://new.css'), 'Default: files changed in the last week.');
        self::assertSame("{$media}/new.css?v=1&{$stamp}#a", Document::url('genesis-media://new.css?v=1#a'), 'Added to the query.');
        self::assertSame("{$media}/old.css", Document::url('genesis-media://old.css'), 'Older files: no timestamp.');
        self::assertSame("{$media}/old.css?" . sprintf('%x', filemtime($old)), Document::url('genesis-media://old.css', null, 60 * 86400));
        self::assertSame("{$media}/new.css", Document::url('genesis-media://new.css', null, 0), 'Disabled.');
        self::assertSame('/images/missing.png', Document::url('images/missing.png', null, 3600), 'Only for files that exist.');

        HtmlDocument::$timestamp_age = 0;
        self::assertSame("{$media}/new.css", Document::url('genesis-media://new.css'), 'Disabled by default.');
    }

    public function testUrlFilterConvertsLinksInHtml(): void
    {
        $this->siteFile('media/logo.png', 'png');
        $media = '/' . $this->relative('media');

        $html = '<a href="genesis-media://logo.png">x</a> <img src="genesis-media://logo.png" alt="">'
            . ' <div style="background: url(\'genesis-media://logo.png\')"></div> <span style="background: url(genesis-media://logo.png)"></span>'
            . ' <a href="https://example.com/">e</a> <a href="#top">t</a>';

        self::assertSame(
            "<a href=\"{$media}/logo.png\">x</a> <img src=\"{$media}/logo.png\" alt=\"\">"
            . " <div style=\"background: url({$media}/logo.png)\"></div> <span style=\"background: url({$media}/logo.png)\"></span>"
            . ' <a href="https://example.com/">e</a> <a href="#top">t</a>',
            Document::urlFilter($html, false, 0)
        );
        self::assertStringContainsString("src=\"http://genesis.test{$media}/logo.png\"", Document::urlFilter('<img src="genesis-media://logo.png">', true, 0));
        // Missing stream files keep a link (where the file would be), not an empty attribute.
        self::assertSame("<img src=\"{$media}/missing.png\">", Document::urlFilter('<img src="genesis-media://missing.png">', false, 0));
    }

    public function testUrlFilterLeavesCodeAndScriptsAlone(): void
    {
        $html = '<pre>src="images/a.png"</pre><code class="x">href="b.html"</code>'
            . '<script>var s = \' src="c.js"\'; var r = "$1 \\\\1";</script><img src="images/d.png">';

        self::assertSame(
            '<pre>src="images/a.png"</pre><code class="x">href="b.html"</code>'
            . '<script>var s = \' src="c.js"\'; var r = "$1 \\\\1";</script><img src="/images/d.png">',
            Document::urlFilter($html, false, 0)
        );
    }

    /**
     * Regression: the scheme list was built with the 7-character prefix of "gantry-", so the
     * pattern looked for "genesis--media://" and the platform output filters (Joomla, WordPress,
     * Grav) left every stream URL in the page.
     */
    public function testUrlFilterCanConvertOnlyStreams(): void
    {
        $this->siteFile('media/logo.png', 'png');
        $media = '/' . $this->relative('media');

        $html = '<img src="images/a.png"> <img src="genesis-media://logo.png"> <div style="background: url(genesis-media://logo.png)"></div>';
        self::assertSame(
            "<img src=\"images/a.png\"> <img src=\"{$media}/logo.png\"> <div style=\"background: url({$media}/logo.png)\"></div>",
            Document::urlFilter($html, false, 0, true)
        );
        self::assertSame('<code>src="genesis-media://logo.png"</code>', Document::urlFilter('<code>src="genesis-media://logo.png"</code>', false, 0, true));
    }

    /**
     * Regression: the fallback used without mbstring always returned 0 (it checked unpack()'s
     * index 0, which does not exist), so escaped characters became "&#x0000;" or "\0".
     */
    public function testCodePointsWithoutMbstring(): void
    {
        $ord = new \ReflectionMethod(HtmlDocument::class, 'ordWithoutMbstring');
        foreach (['a', "\x01", 'é', 'ß', '€', '中', '😀', "\u{10FFFF}"] as $character) {
            self::assertSame(mb_ord($character, 'UTF-8'), $ord->invoke(null, $character), bin2hex($character));
        }
        self::assertSame(0, $ord->invoke(null, ''));
    }

    public function testEscape(): void
    {
        self::assertSame('&lt;a href=&quot;x&quot;&gt;&#039;&amp;', HtmlDocument::escape('<a href="x">\'&'));
        self::assertSame("\u{FFFD}", HtmlDocument::escape("\xC3"), 'Invalid UTF-8 is substituted in HTML.');
        self::assertSame('a\\u0020b\\u0022\\u003C\\/\\u00E9\\uD83D\\uDE00\\n\\\\', HtmlDocument::escape("a b\"</é😀\n\\", 'js'));
        self::assertSame('a.b,c_d', HtmlDocument::escape('a.b,c_d', 'js'));
        self::assertSame('a\\20 \\3B \\7D \\E9 ', HtmlDocument::escape('a ;}é', 'css'));
        // Regression (PHP 8.5): ord() of a multibyte character raised a deprecation.
        self::assertSame('a&#x20;&quot;&amp;&lt;&gt;&#x27;&#x00E9;&#xFFFD;-_.,', HtmlDocument::escape("a \"&<>'é\x01-_.,", 'html_attr'));
        self::assertSame('a%20b%2F%3F%26', HtmlDocument::escape('a b/?&', 'url'));
        self::assertSame('', HtmlDocument::escape('', 'js'));
        self::assertSame('', HtmlDocument::escape('', 'css'));
        self::assertSame('', HtmlDocument::escape('', 'html_attr'));

        foreach (['js', 'css', 'html_attr'] as $strategy) {
            try {
                HtmlDocument::escape("\xC3\x28", $strategy);
                self::fail("{$strategy}: invalid UTF-8 must be refused.");
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('not a valid UTF-8 string', $e->getMessage());
            }
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid escaping strategy "sql"');
        HtmlDocument::escape('x', 'sql');
    }

    public function testBaseDocumentUrlsAreSiteRelative(): void
    {
        // The shared document (platforms override these).
        self::assertSame('', HtmlDocument::rootUri());
        self::assertSame('', HtmlDocument::siteUrl());
        self::assertSame('', HtmlDocument::domain(true));
        // The test platform document.
        self::assertSame('http://genesis.test', Document::domain(true));
        self::assertSame('', Document::domain(false));
        self::assertSame('', Document::siteUrl());
    }

    private function relative(string $path): string
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);

        return ltrim(substr(str_replace('\\', '/', $this->site), strlen($root)), '/') . '/' . $path;
    }
}
