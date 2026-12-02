<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Twig;

use Genesis\Framework\Document;
use Genesis\Framework\Markdown\Parsedown;
use Genesis\Framework\Markdown\ParsedownExtra;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\TestTheme;

/**
 * Markdown in templates: the {% markdown %} tag, the markdown filter and the Genesis Parsedown
 * classes behind them (Twig tags kept as blocks, special characters, links and images).
 *
 * erusev/parsedown 1.7 declares an implicitly nullable parameter, deprecated since PHP 8.4: the
 * library cannot be loaded there without the deprecation, so these tests run on PHP 8.3 and are
 * reported incomplete on 8.4+ (docs/testing/KNOWN_ISSUES.md, "Markdown library deprecation").
 */
final class TwigMarkdownTest extends IntegrationTestCase
{
    private TestTheme $theme;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            class_exists(ParsedownExtra::class);
        } catch (\Exception $e) {
            // A deprecation raised inside the library (erusev/parsedown on PHP 8.4+): fixed by updating it.
            if (str_contains(str_replace('\\', '/', $e->getFile()), '/vendor/')) {
                self::markTestIncomplete('Parsedown: library deprecation on PHP ' . PHP_VERSION . ': ' . $e->getMessage());
            }
            throw $e;
        }

        $this->theme = $this->bootTheme();
        new Document();
    }

    private function render(string $template, array $context = []): string
    {
        return $this->theme->compile($template, $context);
    }

    public function testMarkdownTag(): void
    {
        self::assertSame(
            "<h1>Title</h1>\n<p>Some <em>text</em>.</p>",
            $this->render("{% markdown %}\n# Title\n\nSome *text*.\n{% endmarkdown %}")
        );
        self::assertSame('<p>inline</p>', $this->render('{% markdown %}inline{% endmarkdown %}'));
        self::assertSame('', $this->render('{% markdown %}{% endmarkdown %}'));
    }

    public function testMarkdownTagRemovesTheIndentationOfTheBlock(): void
    {
        // Indented like the template around it: not a code block.
        $template = "<div>\n    {% markdown %}\n    ## Heading\n\n    - one\n    - two\n    {% endmarkdown %}\n</div>";

        self::assertSame(
            "<div>\n    <h2>Heading</h2>\n<ul>\n<li>one</li>\n<li>two</li>\n</ul></div>",
            $this->render($template)
        );

        // Deeper indentation inside the block is kept (code block).
        self::assertSame(
            "<p>Text</p>\n<pre><code>code</code></pre>",
            $this->render("{% markdown %}\n  Text\n\n      code\n{% endmarkdown %}")
        );
    }

    public function testMarkdownTagWithBlankLinesBeforeTheText(): void
    {
        // Regression: the indentation was taken with the blank lines before it ("\n  "), which
        // no line starts with, so nothing was removed and the text became a code block.
        self::assertSame(
            "<h1>Title</h1>\n<p>text</p>",
            $this->render("{% markdown %}\n\n    # Title\n\n    text\n{% endmarkdown %}")
        );
    }

    public function testMarkdownTagRendersTwigInside(): void
    {
        self::assertSame(
            '<p>Hello <strong>&lt;World&gt;</strong></p>',
            $this->render('{% markdown %}Hello **{{ name }}**{% endmarkdown %}', ['name' => '<World>'])
        );
        self::assertSame(
            "<ul>\n<li>a</li>\n<li>b</li>\n</ul>",
            $this->render("{% markdown %}\n{% for item in items %}\n- {{ item }}\n{% endfor %}\n{% endmarkdown %}", ['items' => ['a', 'b']])
        );
    }

    public function testMarkdownFilterOptions(): void
    {
        self::assertSame("<p>a<br />\nb</p>", $this->render('{{ text|markdown(true, {auto_line_breaks: true}) }}', ['text' => "a\nb"]));
        self::assertSame("<p>a\nb</p>", $this->render('{{ text|markdown }}', ['text' => "a\nb"]));
        self::assertSame(
            '<p>See <a href="https://example.com">https://example.com</a></p>',
            $this->render('{{ "See https://example.com"|markdown(true, {auto_url_links: true}) }}')
        );
        self::assertSame('<p>See https://example.com</p>', $this->render('{{ "See https://example.com"|markdown }}'));
        self::assertSame('<p><b>x</b></p>', $this->render('{{ "<b>x</b>"|markdown }}'));
        self::assertSame("<div>
<b>x</b>
</div>", $this->render('{{ text|markdown }}', ['text' => "<div>
<b>x</b>
</div>"]));
        // Regression: escape_markup had no effect (the special characters are not encoded by
        // default, and they escaped the tags), so the HTML was output as it was.
        self::assertSame('<p>&lt;b&gt;x&lt;/b&gt; &amp; 1 &gt; 0</p>', $this->render('{{ "<b>x</b> & 1 > 0"|markdown(true, {escape_markup: true}) }}'));
        self::assertSame("<p>&lt;div&gt;
&lt;script&gt;x()&lt;/script&gt;
&lt;/div&gt;</p>", $this->render('{{ text|markdown(true, {escape_markup: true}) }}', ['text' => "<div>
<script>x()</script>
</div>"]));
        self::assertSame('&lt;i&gt;x&lt;/i&gt;', $this->render('{{ "<i>x</i>"|markdown(false, {escape_markup: true, extra: true}) }}'));
        self::assertSame('a &amp; b', $this->render('{{ "a & b"|markdown(false, {extra: true}) }}'));
    }

    public function testSpecialCharacters(): void
    {
        // Entities are kept and a bare "&" is encoded; Parsedown 1.8 also encodes ">" in text
        // (same rendering). Twig in the text, such as {{ a > b }} or {{ "x" }}, keeps working:
        // Twig expressions, tags and comments are output unchanged, also inside a paragraph.
        $parsedown = new Parsedown();
        self::assertSame('<p>a &amp; b &copy; &#169; 1 &gt; 0 "q"</p>', $parsedown->text('a & b &copy; &#169; 1 > 0 "q"'));
        // Regression (Parsedown 1.8): Twig inside a paragraph was encoded ("{{ a &gt; b }}").
        self::assertSame('<p>text {{ a > b }} and {% if a > "b" %}x{% endif %} {# c > d #}</p>', $parsedown->text('text {{ a > b }} and {% if a > "b" %}x{% endif %} {# c > d #}'));

        $parsedown = new Parsedown(['special_chars' => ['>' => 'gt', '<' => 'lt', '"' => 'quot']]);
        self::assertSame('<p>a &amp; b 1 &gt; 0 &quot;q&quot;</p>', $parsedown->text('a & b 1 > 0 "q"'));

        self::assertSame($parsedown, $parsedown->setSpecialChars(['"' => 'quot']));
        // '"' is encoded as a special character; ">" by Parsedown 1.8 itself.
        self::assertSame('<p>1 &gt; 0 &quot;q&quot;</p>', $parsedown->text('1 > 0 "q"'));
    }

    public function testTwigTagsAreBlocks(): void
    {
        foreach ([new Parsedown(), new ParsedownExtra()] as $parsedown) {
            self::assertSame(
                "{% if user %}\n<p>Hello</p>\n{% endif %}\n{{ footer }}\n{# comment #}",
                $parsedown->text("{% if user %}\nHello\n{% endif %}\n{{ footer }}\n{# comment #}"),
                \get_class($parsedown) . ': Twig tags are not wrapped in paragraphs.'
            );
            self::assertSame('<p>{ not a tag }</p>', $parsedown->text('{ not a tag }'));
        }
    }

    public function testLinks(): void
    {
        $parsedown = new Parsedown();

        self::assertSame('<p><a href="https://example.com/a?b=1&amp;c=2">x</a></p>', $parsedown->text('[x](https://example.com/a?b=1&c=2)'));
        self::assertSame('<p><a href="/blog" title="Blog">blog</a></p>', $parsedown->text('[blog](/blog "Blog")'));
        self::assertSame('<p><a href="#top">top</a></p>', $parsedown->text('[top](#top)'));
        // Links to streams become URLs; a missing file has no URL.
        $this->siteFile('theme/file.pdf', 'pdf');
        $url = Document::url('genesis-theme://file.pdf');
        self::assertStringEndsWith('/theme/file.pdf', (string) $url);
        self::assertSame("<p><a href=\"{$url}\">file</a></p>", $parsedown->text('[file](genesis-theme://file.pdf)'));
        self::assertSame('<p><a>missing</a></p>', $parsedown->text('[missing](genesis-theme://missing.pdf)'));
        // Twig in the URL is kept for Twig to render.
        self::assertSame('<p><a href="{{ page.url }}">a</a> after</p>', $parsedown->text('[a]({{ page.url }}) after'));
        self::assertSame('<p><a href="{% path %}">b</a></p>', $parsedown->text('[b]({% path %})'));
        // Not a link.
        self::assertSame('<p>[x]</p>', $parsedown->text('[x]'));
    }

    public function testImages(): void
    {
        $parsedown = new ParsedownExtra();

        self::assertSame('<p><img src="https://example.com/a.png" alt="alt" /></p>', $parsedown->text('![alt](https://example.com/a.png)'));
        $this->siteFile('theme/images/logo.png', 'png');
        $url = Document::url('genesis-theme://images/logo.png');
        self::assertStringEndsWith('/theme/images/logo.png', (string) $url);
        self::assertSame("<p><img src=\"{$url}\" alt=\"logo\" /></p>", $parsedown->text('![logo](genesis-theme://images/logo.png)'));
        self::assertSame('<p><img src="{{ logo }}" alt="logo" /> x</p>', $parsedown->text('![logo]({{ logo }}) x'));
        self::assertSame('<p>!x</p>', $parsedown->text('!x'));
    }

    public function testMarkdownExtra(): void
    {
        $extra = new ParsedownExtra(['special_chars' => false]);

        self::assertSame("<dl>\n<dt>Term</dt>\n<dd>Definition</dd>\n</dl>", $extra->text("Term\n: Definition"));
        self::assertSame("<h2 id=\"anchor\">Title</h2>", $extra->text('## Title {#anchor}'));
        self::assertStringContainsString('<a href="{{ page }}">x</a>', $extra->text('[x]({{ page }})'));
    }
}
