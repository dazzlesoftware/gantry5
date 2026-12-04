<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Twig;

use Genesis\Component\Twig\TwigExtension;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Genesis\Tests\Integration\Support\TestTheme;

/**
 * Every filter and function of the Genesis Twig extension, rendered through the theme's Twig
 * environment (auto-escaping on, as in particles): representative values, escaping, and the
 * empty or null values optional particle fields give.
 */
final class TwigExtensionTest extends IntegrationTestCase
{
    use RendersAdmin;

    private TestTheme $theme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->theme = $this->bootTheme();
        // Translations are read from genesis-admin://translations (as on the platforms).
        $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/common']);
        new Document();
    }

    private function render(string $template, array $context = []): string
    {
        return $this->theme->compile($template, $context);
    }

    private function extension(): TwigExtension
    {
        return new TwigExtension();
    }

    public function testEveryRegisteredFilterAndFunctionIsCallable(): void
    {
        $extension = $this->extension();
        $filters = [];
        foreach ($extension->getFilters() as $filter) {
            $filters[] = $filter->getName();
            self::assertIsCallable($filter->getCallable(), "Filter {$filter->getName()}");
        }
        $functions = [];
        foreach ($extension->getFunctions() as $function) {
            $functions[] = $function->getName();
            self::assertIsCallable($function->getCallable(), "Function {$function->getName()}");
        }

        // Each one is tested below: a new filter or function needs a test here.
        self::assertEqualsCanonicalizing([
            'html', 'url', 'trans_key', 'substr', 'trans', 'repeat', 'values', 'base64', 'imagesize', 'truncate_text',
            'attribute_array', 'fieldName', 'json_decode', 'truncate_html', 'markdown', 'nicetime', 'string', 'int',
            'bool', 'float', 'array', 'css_value', 'css_url', 'js_value',
        ], $filters);
        self::assertEqualsCanonicalizing([
            'nested', 'parse_assets', 'colorContrast', 'get_cookie', 'preg_match', 'imagesize', 'is_selected', 'url',
            'instagram_feed', 'array', 'json_decode', 'preg_split', 'particle_styles',
        ], $functions, 'taxonomy_categories is only registered on Grav.');

        self::assertCount(8, $extension->getTokenParsers());
        $globals = $extension->getGlobals();
        self::assertSame($this->genesis, $globals['genesis']);
        self::assertSame($this->genesis, $globals['Genesis']);
    }

    public function testFieldNameFilter(): void
    {
        self::assertSame('particles[logo][image]', $this->render('{{ "particles.logo.image"|fieldName }}'));
        self::assertSame('title', $this->render('{{ "title"|fieldName }}'));
        self::assertSame('', $this->render('{{ null|fieldName }}'));
        self::assertSame('', $this->render('{{ ""|fieldName }}'));
        // The result is escaped like any other output.
        self::assertSame('a[&lt;b&gt;]', $this->render('{{ "a.<b>"|fieldName }}'));
    }

    public function testTransFilters(): void
    {
        self::assertSame('No date provided', $this->render('{{ "GENESIS_ENGINE_NICETIME_NO_DATE_PROVIDED"|trans }}'));
        self::assertSame('Plain text', $this->render('{{ "Plain text"|trans }}'), 'Text that is not a key is kept.');
        self::assertSame('GENESIS_UNKNOWN_KEY_XYZ', $this->render('{{ "GENESIS_UNKNOWN_KEY_XYZ"|trans }}'));
        self::assertSame('', $this->render('{{ null|trans }}'));
        self::assertSame('', $this->render('{{ ""|trans }}'));
        self::assertSame('3 &lt;items&gt;', $this->render('{{ "%d %s"|trans(3, "<items>") }}'), 'Arguments are inserted, the result escaped.');

        // trans_key: the key built from the arguments, or the text when there is no translation.
        self::assertSame('minute', $this->render('{{ "fallback"|trans_key("genesis engine", "nicetime minute") }}'));
        self::assertSame('fallback &amp; more', $this->render('{{ "fallback & more"|trans_key("genesis", "no such key") }}'));
        self::assertSame('', $this->render('{{ null|trans_key("genesis", "no such key") }}'));
    }

    public function testCastingFilters(): void
    {
        self::assertSame('12', $this->render('{{ 12|string }}'));
        self::assertSame('', $this->render('{{ null|string }}'));
        self::assertSame('&lt;b&gt;', $this->render('{{ "<b>"|string }}'), 'string is escaped.');
        self::assertSame('42', $this->render('{{ "42abc"|int }}'));
        self::assertSame('0', $this->render('{{ null|int }}'));
        self::assertSame('0', $this->render('{{ "<b>"|int }}'), 'int is safe: it can only print a number.');
        self::assertSame('1.5', $this->render('{{ "1.5"|float }}'));
        self::assertSame('0', $this->render('{{ null|float }}'));
        self::assertSame('yes|no|no', $this->render('{{ "1"|bool ? "yes" : "no" }}|{{ "0"|bool ? "yes" : "no" }}|{{ null|bool ? "yes" : "no" }}'));
        self::assertSame('1:a', $this->render('{% set a = "a"|array %}{{ a|length }}:{{ a[0] }}'));
        self::assertSame('0', $this->render('{{ null|array|length }}'));
        self::assertSame('1', $this->render('{{ array("x")|length }}'), 'array() is also a function.');

        $extension = $this->extension();
        self::assertSame(3, $extension->intFilter('3.9'));
        self::assertSame(0.0, $extension->floatFilter('abc'));
        self::assertFalse($extension->boolFilter([]));
        self::assertSame(['k' => 'v'], $extension->arrayFilter((object) ['k' => 'v']));
    }

    public function testCssValueFilter(): void
    {
        $extension = $this->extension();

        // Normal values are kept as they are.
        foreach ([
            '#fff', '#3366FF', 'red', 'transparent', 'inherit', '12px', '1.5rem', '-2em', '50%', '70vh', '0', '400',
            'rgba(0, 0, 0, .35)', 'rgb(255 255 255 / 50%)', 'hsl(210, 50%, 40%)', 'calc(100% - 2rem)', 'var(--g-accent)',
            'linear-gradient(to right, #fff 0%, rgba(0,0,0,.5) 100%)', '8px 22px', 'bold', 'Open Sans, sans-serif',
            'center center', 'cover', 'red !important', '1/1', '2 * 3', 'Noto Sans JP',
        ] as $value) {
            self::assertSame($value, $extension->cssValueFilter($value), $value);
        }
        self::assertSame('12', $extension->cssValueFilter(12));
        self::assertSame('1.5', $extension->cssValueFilter(1.5));
        self::assertSame('', $extension->cssValueFilter(null));
        self::assertSame('', $extension->cssValueFilter(['red']));

        // Values that end the declaration or the rule, load resources or run code are dropped.
        foreach ([
            'red;background:url(x)', 'red}body{display:none', '}body{', 'red;', '</style><script>alert(1)</script>',
            'red\\', 'url(https://example.com/x.png)', 'URL (x)', 'expression(alert(1))',
            'image-set(x 1x)', '-webkit-image-set(x 1x)', 'red /* comment', 'a */ b', '@import x', 'a:b',
            'javascript:alert(1)', 'a&b', 'a=b', "red\nblue", 'attr(title)',
        ] as $value) {
            self::assertSame('', $extension->cssValueFilter($value), $value);
        }

        // Font lists with quoted names are kept (a quoted string is one name: "red" is a font name too).
        foreach ([
            '"Open Sans", sans-serif', "'Open Sans', sans-serif", '"Segoe UI", Roboto, "Helvetica Neue", Arial',
            '"Font Awesome 6 Free"', "'Noto Sans JP'", '"M PLUS 1p", serif', '"red"', "'red'", '""',
            '"Sans-Serif_2.0!"', '"Zeitgeist", serif !important', '"Ünïcode Fönt"',
        ] as $value) {
            self::assertSame($value, $extension->cssValueFilter($value), $value);
        }

        // Quotes that do not pair, or quoted text that could end the string, escape a character,
        // end the declaration or the rule, hold a comment or a function, or end the element.
        foreach ([
            '"Open Sans', "Open Sans'", '"Open Sans\'', "'Open Sans\"", '"a" "b', '"', "'",
            '"a\\"b"', '"a\\', '"\\22 x"', "'a\\27 b'", '"a;b"', '"a";color:red', '"a"}body{x:y', '"a{b}"',
            '"</style><script>alert(1)</script>"', '"<b>"', '"url(x)"', 'url("x")', 'expression("x")',
            '"a/*b*/"', '"a" /* b */', '"a:b"', '"a@b"', '"a&b"', '"a=b"', "\"a\nb\"", "\"a\rb\"",
            "'a'\"b\"'c", '"a(b)"', '"a\'b"', 'attr("title")', '"a" ; "b"',
        ] as $value) {
            self::assertSame('', $extension->cssValueFilter($value), $value);
        }

        // In templates: style attributes and <style> elements (auto-escaping on).
        self::assertSame('<p style="color: #fff">', $this->render('<p style="color: {{ c|css_value }}">', ['c' => '#fff']));
        self::assertSame('<p style="color: ">', $this->render('<p style="color: {{ c|css_value }}">', ['c' => 'red;background:url(x)']));
        self::assertSame('<style>.a{color:rgba(0,0,0,.5)}</style>', $this->render('<style>.a{color:{{ c|default("#000")|css_value }}}</style>', ['c' => 'rgba(0,0,0,.5)']));
        self::assertSame('<style>.a{color:}</style>', $this->render('<style>.a{color:{{ c|css_value }}}</style>', ['c' => '}body{x:y']));
        // A quoted name in an attribute: the quotes are escaped for the attribute (the CSS gets them back).
        self::assertSame(
            '<p style="font-family: &quot;Open Sans&quot;, sans-serif">',
            $this->render('<p style="font-family: {{ f|css_value }}">', ['f' => '"Open Sans", sans-serif'])
        );
        self::assertSame("<p style='font-family: &#039;Open Sans&#039;'>", $this->render("<p style='font-family: {{ f|css_value }}'>", ['f' => "'Open Sans'"]));
        self::assertSame('<p style="font-family: ">', $this->render('<p style="font-family: {{ f|css_value }}">', ['f' => '"a" ;x:y']));
    }

    public function testCssUrlFilter(): void
    {
        $extension = $this->extension();
        foreach (['/images/a.jpg', 'https://example.com/a.png?w=10&h=20#x', 'data:image/png;base64,iVBORw0K=', '', 'é.jpg'] as $url) {
            self::assertSame($url, $extension->cssUrlFilter($url), 'Normal URLs are kept.');
        }
        self::assertSame('/a%20b%28c%29.jpg', $extension->cssUrlFilter('/a b(c).jpg'));
        self::assertSame('x%22%27%29;color:red%7Db%7B', $extension->cssUrlFilter('x"\');color:red}b{'));
        self::assertSame('x%5C%3C/style%3E%0A', $extension->cssUrlFilter("x\\</style>\n"));
        self::assertSame('', $extension->cssUrlFilter(null));
        self::assertSame('', $extension->cssUrlFilter(['x']));

        // Inside url(), quoted or not: the value cannot end the URL.
        self::assertSame("<p style=\"background:url('a%27%29;x:y.jpg')\">", $this->render("<p style=\"background:url('{{ u|css_url }}')\">", ['u' => "a');x:y.jpg"]));
        self::assertSame('<p style="background:url(/a.jpg?x=1&amp;y=2)">', $this->render('<p style="background:url({{ u|css_url }})">', ['u' => '/a.jpg?x=1&y=2']), 'Escaped for HTML after.');
    }

    public function testJsValueFilter(): void
    {
        $extension = $this->extension();
        self::assertSame('5000', $extension->jsValueFilter('5000'));
        self::assertSame('5000', $extension->jsValueFilter(5000));
        self::assertSame('0.5', $extension->jsValueFilter('0.5'));
        self::assertSame('-1.5', $extension->jsValueFilter(-1.5));
        self::assertSame('1e3', $extension->jsValueFilter(' 1e3 '));
        self::assertSame('true', $extension->jsValueFilter(true));
        self::assertSame('false', $extension->jsValueFilter(false));
        self::assertSame('true', $extension->jsValueFilter('true'));
        self::assertSame('false', $extension->jsValueFilter('false'));
        self::assertSame('null', $extension->jsValueFilter(null));
        self::assertSame('null', $extension->jsValueFilter(INF));
        self::assertSame('"slide"', $extension->jsValueFilter('slide'));
        self::assertSame('""', $extension->jsValueFilter(''));
        // Anything else is a string literal that cannot end itself, the script or an attribute.
        self::assertSame('"1;alert(1)"', $extension->jsValueFilter('1;alert(1)'));
        self::assertSame('"\u0027;x()//\u0022\\\\"', $extension->jsValueFilter('\';x()//"\\'));
        self::assertSame('"\u003C/script\u003E\u003Cb\u003E \u0026amp;"', $extension->jsValueFilter('</script><b> &amp;'));
        self::assertSame('"é\u2028"', $extension->jsValueFilter("é\u{2028}"));
        self::assertSame('{"a":[1,"\u003C"]}', $extension->jsValueFilter(['a' => [1, '<']]));

        // Safe for HTML: not escaped again, in <script> and in on* attributes.
        self::assertSame('<script>var a = {"x":1}, b = "a\u0027b";</script>', $this->render('<script>var a = {{ a|js_value }}, b = {{ b|js_value }};</script>', ['a' => ['x' => 1], 'b' => "a'b"]));
        // In attributes, the string delimiters need HTML escaping (TemplateCodeContextEscapingTest requires it).
        self::assertSame('<a onclick="go(&quot;x&#x5C;u0022&quot;)">', $this->render('<a onclick="go({{ b|js_value|e(\'html_attr\') }})">', ['b' => 'x"']));
    }

    public function testStringFilters(): void
    {
        self::assertSame('ab', $this->render('{{ "abc"|substr(0, 2) }}'));
        self::assertSame('&lt;b', $this->render('{{ "<b>"|substr(0, 2) }}'));
        self::assertSame('YWJj', $this->render('{{ "abc"|base64 }}'));
        self::assertSame('', $this->render('{{ ""|base64 }}'));
        self::assertSame('-=-=-=', $this->render('{{ "-="|repeat(3) }}'));
        self::assertSame('', $this->render('{{ "x"|repeat(0) }}'));
        self::assertSame('', $this->render('{{ "x"|repeat(-2) }}'), 'A negative count repeats nothing.');
        self::assertSame('&lt;i&gt;&lt;i&gt;', $this->render('{{ "<i>"|repeat(2) }}'));
        self::assertSame('a,b', $this->render('{{ {x: "a", y: "b"}|values|join(",") }}'));
        self::assertSame([], $this->extension()->valuesFilter([]));
    }

    public function testTruncateFilters(): void
    {
        $text = str_repeat('word ', 40);
        $short = $this->render('{{ text|truncate_text(12) }}', ['text' => $text]);
        self::assertSame('word word wo…', $short);
        self::assertSame('Short', $this->render('{{ "Short"|truncate_text }}'));
        self::assertSame('Bold', $this->render('{{ "<b>Bold</b>"|truncate_text }}'), 'Plain text: tags are removed.');
        self::assertSame('&amp; more', $this->render('{{ "&amp; more"|truncate_text }}'), 'Entities are decoded, then the output escaped once.');
        self::assertSame('', $this->render('{{ ""|truncate_text }}'));
        self::assertSame('', $this->render('{{ ""|truncate_html }}'));

        // Theme particles pass a limit setting that may be unset: no limit (Gantry's (int) cast), not a TypeError.
        foreach (['null', '""', '0'] as $limit) {
            self::assertSame(trim($text), $this->render("{{ text|truncate_text({$limit}) }}", ['text' => $text]), "truncate_text({$limit})");
            self::assertSame($text, $this->render("{{ text|truncate_html({$limit}) }}", ['text' => $text]), "truncate_html({$limit})");
        }
        self::assertSame('word word wo…', $this->render('{{ text|truncate_text("12") }}', ['text' => $text]), 'A numeric string setting.');
        self::assertSame('', $this->render('{{ missing|truncate_text(5) }}'), 'An unset text.');

        // truncate_html keeps short HTML as it is, and shortens long HTML to text.
        self::assertSame('<b>Bold</b>', $this->render('{{ "<b>Bold</b>"|truncate_html|raw }}'));
        self::assertSame('&lt;b&gt;Bold&lt;/b&gt;', $this->render('{{ "<b>Bold</b>"|truncate_html }}'), 'Not safe: escaped unless marked raw.');
        self::assertSame('word…', $this->render('{{ "<p>words and more</p>"|truncate_html(4)|raw }}'));
        self::assertSame('<p>x</p>', $this->extension()->truncateHtml('<p>x</p>', 0), 'No limit.');
    }

    public function testJsonDecode(): void
    {
        self::assertSame('b', $this->render('{{ (\'{"a":"b"}\'|json_decode).a }}'));
        self::assertSame('b', $this->render('{{ json_decode(\'{"a":"b"}\', true)["a"] }}'));
        // Encoded entities (values from HTML attributes) are decoded first.
        self::assertSame('2', $this->render('{{ ("{&quot;n&quot;:2}"|json_decode).n }}'));
        self::assertSame('null', $this->render('{{ null|json_decode is null ? "null" : "value" }}'));
        self::assertNull($this->extension()->jsonDecodeFilter('{invalid'));
        self::assertNull($this->extension()->jsonDecodeFilter('[[1]]', true, 1), 'Depth is passed on.');
    }

    public function testMarkdown(): void
    {
        self::assertSame('<p><strong>bold</strong> text</p>', $this->render('{{ "**bold** text"|markdown }}'), 'markdown is safe HTML.');
        self::assertSame('<em>line</em>', $this->render('{{ "*line*"|markdown(false) }}'), 'Inline markdown has no paragraph.');
        self::assertSame('', $this->render('{{ ""|markdown }}'));
        $extra = $this->render('{{ text|markdown(true, {extra: true}) }}', ['text' => "Term\n: Definition"]);
        self::assertStringContainsString('<dl>', $extra, 'Markdown Extra: definition lists.');
        self::assertStringNotContainsString('<dl>', $this->render('{{ text|markdown }}', ['text' => "Term\n: Definition"]));

        // Entities are kept, a bare "&" is escaped.
        self::assertSame('<p>A &amp; B &copy; &#169; &amp;</p>', $this->render('{{ text|markdown }}', ['text' => 'A & B &copy; &#169; &amp;']));
        // Optional entities for special characters.
        self::assertSame('<p>&quot;q&quot;</p>', $this->render('{{ text|markdown(true, {special_chars: {\'"\': "quot"}}) }}', ['text' => '"q"']));
        // Twig tags are blocks of their own (no paragraph).
        self::assertSame("{% if x %}\n<p>A</p>\n{% endif %}", $this->render('{{ text|markdown }}', ['text' => "{% if x %}\nA\n{% endif %}"]));
        self::assertSame("{{ x }}\n<p>Text</p>", $this->render('{{ text|markdown(true, {extra: true}) }}', ['text' => "{{ x }}\n\nText"]));
    }

    public function testNicetime(): void
    {
        $now = time();
        self::assertSame('No date provided', $this->render('{{ ""|nicetime }}'));
        self::assertSame('No date provided', $this->render('{{ 0|nicetime }}'));
        self::assertSame('Bad date', $this->render('{{ "not a date"|nicetime }}'));
        self::assertSame('5 minutes ago', $this->render('{{ t|nicetime }}', ['t' => $now - 300]));
        self::assertSame('2 hrs ago', $this->render('{{ t|nicetime(false) }}', ['t' => $now - 7200]));
        self::assertSame('3 days from now', $this->render('{{ t|nicetime }}', ['t' => $now + 3 * 86400 + 30]));
        self::assertSame('2 weeks ago', $this->render('{{ t|nicetime }}', ['t' => (string) ($now - 14 * 86400)]), 'Timestamps as strings.');
        self::assertSame('2 years ago', $this->render('{{ t|nicetime }}', ['t' => date('Y-m-d H:i:s', $now - 2 * 365 * 86400)]), 'Date strings.');

        // Regression: round() returns a float, which never was identical to 1: "1 minutes ago".
        self::assertSame('1 minute ago', $this->render('{{ t|nicetime }}', ['t' => $now - 60]));
        self::assertSame('1 hr ago', $this->render('{{ t|nicetime(false) }}', ['t' => $now - 3600]));
        self::assertSame('1 day from now', $this->render('{{ t|nicetime }}', ['t' => $now + 86400 + 30]));
    }

    public function testAttributeArray(): void
    {
        self::assertSame(' class="a&#x20;b" data-x="&quot;&gt;&lt;script&gt;"', $this->render('{{ attrs|attribute_array }}', ['attrs' => ['class' => 'a b', 'data-x' => '"><script>']]));
        // Lists of attributes (the attributes field) are flattened.
        self::assertSame(' id="x" title="T"', $this->render('{{ attrs|attribute_array }}', ['attrs' => [['id' => 'x'], ['title' => 'T']]]));
        // A string is already a list of attributes.
        self::assertSame('data-a="1"', $this->render('{{ \'data-a="1"\'|attribute_array }}'));
        self::assertSame('', $this->render('{{ null|attribute_array }}'));
        self::assertSame('', $this->render('{{ attrs|attribute_array }}', ['attrs' => []]));
        self::assertSame('', $this->extension()->attributeArrayFilter(['' => 'no name', 0 => 'numeric']), 'Attributes need a name.');
    }

    public function testIsSelected(): void
    {
        self::assertSame('yes', $this->render('{{ is_selected("a", ["a", "b"]) ? "yes" : "no" }}'));
        self::assertSame('no', $this->render('{{ is_selected("c", ["a", "b"]) ? "yes" : "no" }}'));
        self::assertSame('yes', $this->render('{{ is_selected(1, "1") ? "yes" : "no" }}'), 'Values are compared as strings.');
        self::assertSame('yes', $this->render('{{ is_selected("1", [true]) ? "yes" : "no" }}'), 'Booleans are 1 and 0.');
        // Regression: false was compared as "" with the list's booleans as "0".
        self::assertSame('yes', $this->render('{{ is_selected(false, [false]) ? "yes" : "no" }}'));
        self::assertSame('yes', $this->render('{{ is_selected(false, ["0"]) ? "yes" : "no" }}'));
        self::assertSame('no', $this->render('{{ is_selected("0", null) ? "yes" : "no" }}'));
        self::assertSame('yes', $this->render('{{ is_selected(null, [""]) ? "yes" : "no" }}'));
        self::assertFalse($this->extension()->is_selectedFunc('01', ['1']), 'Strict comparison: "01" is not "1".');
    }

    public function testNested(): void
    {
        $data = ['a' => ['b' => ['c' => 'deep']], 'o' => (object) ['p' => 'prop']];
        self::assertSame('deep', $this->render('{{ nested(data, "a.b.c") }}', ['data' => $data]));
        self::assertSame('prop', $this->render('{{ nested(data, "o.p") }}', ['data' => $data]));
        self::assertSame('deep', $this->render('{{ nested(data, "a/b/c", null, "/") }}', ['data' => $data]));
        self::assertSame('def', $this->render('{{ nested(data, "a.x", "def") }}', ['data' => $data]));
        self::assertSame('def', $this->render('{{ nested(null, "a", "def") }}'));
        self::assertSame('&lt;b&gt;', $this->render('{{ nested(data, "h") }}', ['data' => ['h' => '<b>']]));
        // Objects with their own nested access (configuration).
        $config = new \Genesis\Component\Config\Config(['x' => ['y' => 'from config']]);
        self::assertSame('from config', $this->render('{{ nested(config, "x.y") }}', ['config' => $config]));
    }

    public function testParticleStylesFunction(): void
    {
        // ParticleStylesTest covers the precedence; here: the values the templates pass.
        $template = '{{ particle_styles(type, particle, attributes)|json_encode|raw }}';
        $render = fn (array $context): array => json_decode($this->render($template, $context), true);

        $particle = ['background' => '#3366ff', 'stylesource' => 'inherit'];
        self::assertSame('#3366ff', $render(['type' => 'button', 'particle' => $particle, 'attributes' => []])['background'], 'The engine Particle Styles default.');
        self::assertSame('#010203', $render(['type' => 'button', 'particle' => ['background' => '#010203'], 'attributes' => (object) ['background' => '#010203']])['background'], 'Attributes may be objects.');
        self::assertSame(['a' => 1], $render(['type' => 'date', 'particle' => ['a' => 1], 'attributes' => null]), 'Particles without Particle Styles are unchanged.');
        $values = $render(['type' => 'button', 'particle' => null, 'attributes' => 'x']);
        self::assertSame('#3366ff', $values['background'], 'Not an array: no settings, the Particle Styles only.');
        self::assertArrayNotHasKey('stylesource', $values);
    }

    public function testColorContrast(): void
    {
        $extension = $this->extension();
        // true: a light colour (dark text on it) or a mostly transparent one.
        self::assertTrue($extension->colorContrastFunc('#ffffff'));
        self::assertTrue($extension->colorContrastFunc('#ff0'));
        self::assertFalse($extension->colorContrastFunc('#000'));
        self::assertFalse($extension->colorContrastFunc('#1a237e'));
        self::assertTrue($extension->colorContrastFunc('rgb(255, 255, 255)'));
        self::assertFalse($extension->colorContrastFunc('rgb(0, 0, 0)'));
        self::assertFalse($extension->colorContrastFunc('rgba(0, 0, 0, 1)'));
        self::assertFalse($extension->colorContrastFunc('rgba(0,0,0,0.5)'));
        self::assertTrue($extension->colorContrastFunc('rgba(0, 0, 0, .2)'), 'Mostly transparent.');
        self::assertTrue($extension->colorContrastFunc('rgba(0, 0, 0, 0)'));
        // WCAG: black text when it contrasts more than white (white was below 4.5:1 on these).
        foreach (['#e91e63', '#1877f2', '#ff4500', '#1da851', '#777777', '#888888', '#f52d2d', '#f00'] as $colour) {
            self::assertTrue($extension->colorContrastFunc($colour), $colour);
        }
        foreach (['#cc0000', '#2d75b2', '#666666'] as $colour) {
            self::assertFalse($extension->colorContrastFunc($colour), $colour);
        }
        // Translucent colours are composited over the checkerboard (no opacity threshold): half blue is
        // light enough for black text; the alpha of 8-digit hex counts.
        self::assertTrue($extension->colorContrastFunc('rgba(0, 0, 255, 0.5)'));
        self::assertTrue($extension->colorContrastFunc('#00000000'));
        self::assertTrue($extension->colorContrastFunc('red'), 'Named colours.');
        // Invalid or empty values draw nothing: black text on the light checkerboard, as the colour picker.
        self::assertTrue($extension->colorContrastFunc(null));
        self::assertTrue($extension->colorContrastFunc(''));
        self::assertTrue($extension->colorContrastFunc('#zzz'));
        self::assertTrue($extension->colorContrastFunc('rgb(a, b, c)'));
        // More cases: tests/integration/Admin/ColorContrastTest.php.
        self::assertSame('light', $this->render('{{ colorContrast("#fafafa") ? "light" : "dark" }}'));
    }

    public function testPregFunctions(): void
    {
        self::assertSame('2026-12|2026|12', $this->render('{% set m = preg_match("/(\\\\d+)-(\\\\d+)/", "2026-12") %}{{ m|join("|") }}'));
        self::assertSame('none', $this->render('{{ preg_match("/x/", "abc") is same as(false) ? "none" : "match" }}'));
        self::assertSame('a|b|c', $this->render('{{ preg_split("/[,;]/", "a,b;c")|join("|") }}'));
        self::assertSame('a|b;c', $this->render('{{ preg_split("/[,;]/", "a,b;c", 2)|join("|") }}'));
        $matches = [];
        self::assertSame(['ab', 'b'], $this->extension()->pregMatch('/a(b)/', 'xab', $matches));
        self::assertSame(['ab', 'b'], $matches, 'Matches are also returned by reference.');
    }

    public function testGetCookie(): void
    {
        $backup = $_COOKIE;
        try {
            $_COOKIE = ['g-theme' => '<dark>'];
            unset($this->genesis['request']);
            $this->genesis['request'] = static fn () => new \Genesis\Framework\Request();

            self::assertSame('&lt;dark&gt;', $this->render('{{ get_cookie("g-theme") }}'));
            self::assertSame('', $this->render('{{ get_cookie("missing") }}'));
        } finally {
            $_COOKIE = $backup;
        }
    }

    public function testUrlFilterAndFunction(): void
    {
        $this->siteFile('media/logo.png', 'png');

        self::assertSame('/' . $this->relative('media/logo.png'), $this->render('{{ url("genesis-media://logo.png", false, 0) }}'));
        self::assertSame('/' . $this->relative('media/logo.png'), $this->render('{{ "genesis-media://logo.png"|url(false, 0) }}'));
        self::assertSame('http://genesis.test/' . $this->relative('media/logo.png'), $this->render('{{ url("genesis-media://logo.png", true, 0) }}'), 'With the domain.');
        self::assertSame('https://example.com/a?b=1&amp;c=2', $this->render('{{ url("https://example.com/a?b=1&c=2") }}'), 'External URLs are kept, the output escaped.');
        self::assertSame('', $this->render('{{ url("genesis-media://missing.png") }}'), 'Missing stream files: no URL.');
        self::assertSame('', $this->render('{{ url(null) }}'));
        self::assertSame('', $this->render('{{ url("") }}'));
        self::assertSame('', $this->render('{{ url("   ") }}'), 'Input is trimmed.');
        self::assertSame('#top', $this->render('{{ url("#top") }}'));
    }

    public function testHtmlFilter(): void
    {
        $this->siteFile('media/logo.png', 'png');
        $media = '/' . $this->relative('media/logo.png');

        self::assertSame("<img src=\"{$media}\" alt=\"\">", $this->render('{{ html|html(false, 0)|raw }}', ['html' => '<img src="genesis-media://logo.png" alt="">']));
        self::assertSame("<div style=\"background: url({$media})\"></div>", $this->render('{{ html|html(false, 0)|raw }}', ['html' => '<div style="background: url(\'genesis-media://logo.png\')"></div>']));
        self::assertSame('', $this->render('{{ null|html }}'));
        self::assertSame('', $this->render('{{ ""|html }}'));
        // Not marked safe: escaped unless the template prints it raw.
        self::assertStringStartsWith('&lt;img', $this->render('{{ html|html }}', ['html' => '<img src="genesis-media://logo.png">']));
    }

    public function testImageSize(): void
    {
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = $this->siteFile('media/pixel.png', $png);

        self::assertSame('width="1" height="1"', $this->render('{{ file|imagesize }}', ['file' => $file]));
        self::assertSame('width="1" height="1"', $this->render('{{ imagesize(file) }}', ['file' => $file]));
        self::assertSame('1x1', $this->render('{% set s = imagesize(file, false) %}{{ s.width }}x{{ s.height }}', ['file' => $file]));
        self::assertSame('', $this->render('{{ imagesize("missing.png") }}'));
        self::assertSame(['width' => null, 'height' => null], $this->extension()->imageSize('missing.png', false));
        // Regression: an empty optional image (null) threw a TypeError in is_file().
        self::assertSame('', $this->render('{{ imagesize(null) }}'));
        self::assertSame('', $this->render('{{ null|imagesize }}'));
        self::assertSame(['width' => null, 'height' => null], $this->extension()->imageSize(null, false));
    }

    public function testParseAssetsMovesTagsIntoTheDocument(): void
    {
        $html = '<link rel="stylesheet" href="https://example.com/a.css">'
            . '<style>.a{color:red}</style>'
            . '<script src="https://example.com/a.js" defer></script>'
            . '<script>var a = "ü";</script>'
            . '<meta name="x" content="y">';

        $raw = $this->render('{{ parse_assets(html, "head", 5)|raw }}', ['html' => $html]);

        // Tags the document handles are moved there; others are printed where they were.
        self::assertSame('<meta name="x" content="y">', $raw);
        self::assertSame(['<link rel="stylesheet" href="https://example.com/a.css" type="text/css" />', '<style>.a{color:red}</style>'], Document::getStyles());
        self::assertSame(['<script type="text/javascript" defer="defer" src="https://example.com/a.js"></script>', '<script type="text/javascript">var a = "ü";</script>'], Document::getScripts(), 'Inline scripts keep their UTF-8 characters.');

        $raw = $this->render('{{ parse_assets(html, "footer")|raw }}', ['html' => '<script src="https://example.com/b.js"></script><p>kept</p><link rel="icon" href="x.ico">']);
        self::assertSame("<p>kept</p>\n<link rel=\"icon\" href=\"x.ico\">", $raw, 'Only stylesheets are moved, not other links.');
        self::assertSame(['<script type="text/javascript" src="https://example.com/b.js"></script>'], Document::getScripts('footer'));
        self::assertSame('', $this->extension()->parseAssetsFunc(''));
    }

    public function testParseAssetsReportsBrokenHtmlInDebugMode(): void
    {
        // Debug mode (the test default): DOM errors are reported.
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DOM');
        $this->extension()->parseAssetsFunc('<script>a</script></div></span><unknowntag>');
    }

    public function testInstagramFeedValidatesItsSettingsWithoutCallingInstagram(): void
    {
        $extension = $this->extension();

        $result = $extension->instagramFeed([]);
        self::assertFalse($result['success']);
        self::assertSame('Enter a valid Instagram username.', $result['error']);
        self::assertSame([], $result['media']);

        $result = $extension->instagramFeed(['username' => 'bad name<script>']);
        self::assertSame('Enter a valid Instagram username.', $result['error']);

        $result = $extension->instagramFeed(['username' => '@genesis.theme', 'account_id' => 'abc', 'access_token' => 'x']);
        self::assertSame('genesis.theme', $result['username'], 'The leading @ is removed.');
        self::assertSame('Instagram feed credentials have not been configured.', $result['error']);

        $result = $extension->instagramFeed(['username' => 'genesis', 'account_id' => '123', 'access_token' => '  ']);
        self::assertSame('Instagram feed credentials have not been configured.', $result['error']);

        self::assertSame('Enter a valid Instagram username.', $this->render('{{ instagram_feed({username: ""}).error }}'));
    }

    public function testInstagramFeedUsesItsCache(): void
    {
        // A cached feed (written after a successful request) is used without calling Instagram.
        $settings = ['username' => 'genesis', 'account_id' => '17841400000000000', 'access_token' => 'token-' . bin2hex(random_bytes(4)), 'api_version' => 'invalid', 'limit' => 500];
        $key = hash('sha256', implode('|', ['genesis', $settings['account_id'], $settings['access_token'], 'v23.0', 100]));
        $folder = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'genesis-instagram';
        @mkdir($folder, 0700, true);
        $file = $folder . DIRECTORY_SEPARATOR . $key . '.json';
        $cached = ['success' => true, 'username' => 'genesis', 'profile_picture_url' => '', 'media' => [['id' => '1']], 'error' => ''];
        file_put_contents($file, json_encode($cached));

        try {
            self::assertSame($cached, $this->extension()->instagramFeed($settings), 'Invalid API versions fall back to v23.0, limits to 100.');
        } finally {
            @unlink($file);
        }
    }

    public function testTaxonomyCategories(): void
    {
        // Registered on Grav only; the method itself is platform independent.
        $extension = $this->extension();
        self::assertSame([['@taxonomy.category' => 'news'], ['@taxonomy.category' => 'blog']], $extension->taxonomyCategories('news blog'));
        self::assertSame([['@taxonomy.category' => 'a']], $extension->taxonomyCategories(['a']));
    }

    public function testInstagramFeedRequest(): void
    {
        $settings = ['username' => '@genesis', 'account_id' => '17841400000000000', 'access_token' => 'token ' . bin2hex(random_bytes(4)), 'api_version' => 'v22.0', 'limit' => 2, 'cache_lifetime' => 60];
        $payload = ['business_discovery' => [
            'username' => 'genesis.theme',
            'profile_picture_url' => 'https://example.com/p.jpg',
            'media' => ['data' => [
                ['id' => '1', 'caption' => 'Image', 'media_type' => 'image', 'media_url' => 'https://example.com/1.jpg', 'permalink' => 'https://instagram.com/p/1', 'timestamp' => '2026-01-01T00:00:00+0000', 'like_count' => 5, 'comments_count' => -1],
                ['id' => '2', 'media_type' => 'VIDEO', 'media_url' => 'https://example.com/2.mp4', 'thumbnail_url' => 'https://example.com/2.jpg'],
                ['id' => '3', 'media_type' => 'VIDEO', 'media_url' => 'https://example.com/3.mp4'],
                ['id' => '4'],
            ]],
        ]];

        [$result, $requests] = $this->withInstagram([json_encode($payload)], fn () => $this->extension()->instagramFeed($settings));

        self::assertCount(1, $requests);
        self::assertStringStartsWith('https://graph.facebook.com/v22.0/17841400000000000?fields=', $requests[0]);
        $query = [];
        parse_str((string) parse_url($requests[0], PHP_URL_QUERY), $query);
        self::assertSame($settings['access_token'], $query['access_token']);
        self::assertStringContainsString('business_discovery.username(genesis){username,profile_picture_url,media.limit(2){id,caption,', $query['fields']);

        self::assertTrue($result['success']);
        self::assertSame('', $result['error']);
        self::assertSame('genesis.theme', $result['username']);
        self::assertSame('https://example.com/p.jpg', $result['profile_picture_url']);
        self::assertSame([
            ['id' => '1', 'caption' => 'Image', 'media_type' => 'IMAGE', 'image_url' => 'https://example.com/1.jpg', 'media_url' => 'https://example.com/1.jpg', 'permalink' => 'https://instagram.com/p/1', 'timestamp' => '2026-01-01T00:00:00+0000', 'likes' => 5, 'comments' => 0],
            ['id' => '2', 'caption' => '', 'media_type' => 'VIDEO', 'image_url' => 'https://example.com/2.jpg', 'media_url' => 'https://example.com/2.mp4', 'permalink' => '', 'timestamp' => '', 'likes' => 0, 'comments' => 0],
        ], $result['media'], 'Videos show their thumbnail; media without an image are left out.');

        // The result is cached: a second call does not reach Instagram.
        [$cached, $requests] = $this->withInstagram([], fn () => $this->extension()->instagramFeed($settings));
        self::assertSame([], $requests);
        self::assertSame($result, $cached);
        $this->removeInstagramCache($settings + ['api_version' => 'v22.0']);
    }

    public function testInstagramFeedErrors(): void
    {
        $settings = ['username' => 'genesis', 'account_id' => '1', 'access_token' => 'token-' . bin2hex(random_bytes(4))];

        [$result, $requests] = $this->withInstagram([null], fn () => $this->extension()->instagramFeed($settings));
        self::assertCount(1, $requests, 'Default API version and limit.');
        self::assertStringStartsWith('https://graph.facebook.com/v23.0/1?', $requests[0]);
        self::assertStringContainsString('media.limit%2812%29', $requests[0]);
        self::assertFalse($result['success']);
        self::assertSame('Instagram could not be reached. The cached feed will be used when available.', $result['error']);

        [$result] = $this->withInstagram([json_encode(['error' => ['message' => 'Invalid <b>token</b>']])], fn () => $this->extension()->instagramFeed($settings));
        self::assertSame('Instagram rejected the feed request: Invalid token', $result['error']);

        [$result] = $this->withInstagram([json_encode(['error' => ['code' => 190]])], fn () => $this->extension()->instagramFeed($settings));
        self::assertSame('Instagram returned an invalid feed response.', $result['error']);

        [$result] = $this->withInstagram(['<html>not json</html>'], fn () => $this->extension()->instagramFeed($settings));
        self::assertSame('Instagram returned an invalid feed response.', $result['error']);
        self::assertSame([], $result['media']);

        // Errors are not cached: a working request is made next time. (A feed without media.)
        [$result, $requests] = $this->withInstagram([json_encode(['business_discovery' => []])], fn () => $this->extension()->instagramFeed($settings));
        self::assertCount(1, $requests);
        self::assertTrue($result['success']);
        self::assertSame('genesis', $result['username']);
        self::assertSame([], $result['media']);
        $this->removeInstagramCache($settings);
    }

    public function testNestedUsesTheNestedAccessOfObjects(): void
    {
        $object = new class () {
            public array $calls = [];

            public function getNestedProperty(string $name, mixed $default, string $separator): mixed
            {
                $this->calls[] = [$name, $default, $separator];

                return $name === 'a/b' ? 'value' : $default;
            }
        };

        self::assertSame('value', $this->render('{{ nested(o, "a/b", "def", "/") }}', ['o' => $object]));
        self::assertSame('def', $this->render('{{ nested(o, "x", "def") }}', ['o' => $object]));
        self::assertSame([['a/b', 'def', '/'], ['x', 'def', '.']], $object->calls);
    }

    public function testParseAssetsKeepsTextAndIgnoresBrokenHtmlOutsideDebugMode(): void
    {
        $raw = $this->render('{{ parse_assets(html, "footer")|raw }}', ['html' => 'text <script>var b = 1;</script> more <p>kept</p>']);
        self::assertSame('<p>kept</p>', $raw, 'Text between the tags is left out.');
        self::assertSame(['<script type="text/javascript">var b = 1;</script>'], Document::getScripts('footer'));

        // Without debug mode, DOM errors (not fatal ones) are ignored.
        $this->genesis['global']->set('debug', false);
        $raw = $this->extension()->parseAssetsFunc('<style>.c{}</style></div></span><unknowntag>x</unknowntag>');
        self::assertSame('<unknowntag>x</unknowntag>', $raw);
        self::assertContains('<style>.c{}</style>', Document::getStyles());
    }

    public function testDomErrorLevels(): void
    {
        $extension = new class () extends TwigExtension {
            public function report(int $level, bool $debug): ?string
            {
                $error = new \LibXMLError();
                $error->level = $level;
                $error->code = 801;
                $error->message = 'Problem';
                \Genesis\Framework\Genesis::instance()['global']->set('debug', $debug);

                try {
                    $this->dealXmlError($error, '<p>input</p>');
                } catch (\RuntimeException $e) {
                    return $e->getCode() . ' ' . $e->getMessage();
                }

                return null;
            }
        };

        // Errors (code 500) with the parsed input.
        self::assertSame("500 DOM Warning 801: Problem while parsing:\n<p>input</p>\n", $extension->report(LIBXML_ERR_WARNING, true));
        self::assertSame("500 DOM Error 801: Problem while parsing:\n<p>input</p>\n", $extension->report(LIBXML_ERR_ERROR, true));
        self::assertSame("500 Fatal DOM Error 801: Problem while parsing:\n<p>input</p>\n", $extension->report(LIBXML_ERR_FATAL, true));
        self::assertSame("500 Unknown DOM Error 801: Problem while parsing:\n<p>input</p>\n", $extension->report(LIBXML_ERR_NONE, true));

        // Outside debug mode only fatal (and unknown) errors are reported.
        self::assertNull($extension->report(LIBXML_ERR_WARNING, false));
        self::assertNull($extension->report(LIBXML_ERR_ERROR, false));
        self::assertStringStartsWith('500 Fatal DOM Error', (string) $extension->report(LIBXML_ERR_FATAL, false));
        self::assertStringStartsWith('500 Unknown DOM Error', (string) $extension->report(LIBXML_ERR_NONE, false));
    }

    public function testNicetimeJustNow(): void
    {
        // Retried when the second changed during the call (the filter reads the time itself).
        for ($try = 0; $try < 5; $try++) {
            $now = time();
            $long = $this->render('{{ t|nicetime }}', ['t' => $now]);
            $short = $this->render('{{ t|nicetime(false) }}', ['t' => $now]);
            if (time() === $now) {
                break;
            }
        }

        self::assertSame('just now', $long);
        self::assertSame('just now', $short);
    }

    /**
     * Runs the callback with the HTTPS requests answered by the given responses (null: the
     * request fails), instead of the network.
     *
     * @param list<string|null> $responses
     * @return array{0: mixed, 1: list<string>} the result of the callback and the requested URLs
     */
    private function withInstagram(array $responses, callable $callback): array
    {
        FakeHttpsStream::$responses = $responses;
        FakeHttpsStream::$requests = [];
        \Genesis\Component\Remote\Response::setMethod('fopen');
        stream_wrapper_unregister('https');
        stream_wrapper_register('https', FakeHttpsStream::class);

        try {
            $result = $callback();
        } finally {
            stream_wrapper_restore('https');
            \Genesis\Component\Remote\Response::setMethod('auto');
        }

        return [$result, FakeHttpsStream::$requests];
    }

    private function removeInstagramCache(array $settings): void
    {
        $key = hash('sha256', implode('|', [
            ltrim($settings['username'], '@'), $settings['account_id'], $settings['access_token'],
            $settings['api_version'] ?? 'v23.0', $settings['limit'] ?? 12,
        ]));
        $file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'genesis-instagram' . DIRECTORY_SEPARATOR . $key . '.json';
        self::assertFileExists($file, 'The feed was cached.');
        unlink($file);
    }

    private function relative(string $path): string
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);

        return ltrim(substr(str_replace('\\', '/', $this->site), strlen($root)), '/') . '/' . $path;
    }
}

/**
 * An HTTPS stream wrapper answering requests with prepared responses (no network).
 */
final class FakeHttpsStream
{
    /** @var list<string|null> */
    public static array $responses = [];
    /** @var list<string> */
    public static array $requests = [];

    /** @var resource|null */
    public $context;

    private string $data = '';
    private int $position = 0;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$requests[] = $path;
        $response = array_shift(self::$responses);
        if ($response === null) {
            return false;
        }
        $this->data = $response;

        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr($this->data, $this->position, $count);
        $this->position += \strlen($chunk);

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen($this->data);
    }

    public function stream_stat(): array
    {
        return ['size' => \strlen($this->data)];
    }
}
