<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Twig;

use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\TestTheme;
use Twig\Error\Error;
use Twig\Error\SyntaxError;

/**
 * The {% switch %} and {% pageblock %} tags of the Genesis Twig extension, rendered through the
 * theme's Twig environment: their output, their options and the syntax errors they report.
 * {% markdown %} is tested in TwigMarkdownTest (its library is deprecated on PHP 8.4+).
 */
final class TwigTagsTest extends IntegrationTestCase
{
    private TestTheme $theme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->theme = $this->bootTheme();
        // A new document: an empty HTML stack.
        new Document();
    }

    protected function tearDown(): void
    {
        new Document();

        parent::tearDown();
    }

    private function render(string $template, array $context = []): string
    {
        return $this->theme->compile($template, $context);
    }

    public function testSwitchRendersTheMatchingCase(): void
    {
        $template = "{% switch value %}\n  {% case 'a' %}A{% case 'b' %}B{% default %}D{% endswitch %}";

        self::assertSame('A', $this->render($template, ['value' => 'a']));
        self::assertSame('B', $this->render($template, ['value' => 'b']));
        self::assertSame('D', $this->render($template, ['value' => 'c']));
        self::assertSame('D', $this->render($template, ['value' => null]));
    }

    public function testSwitchWithoutDefaultRendersNothingWhenNoCaseMatches(): void
    {
        $template = '{% switch value %}{% case 1 %}one{% case 2 %}two{% endswitch %}|';

        self::assertSame('one|', $this->render($template, ['value' => 1]));
        self::assertSame('two|', $this->render($template, ['value' => 2]));
        self::assertSame('|', $this->render($template, ['value' => 3]));
    }

    public function testSwitchOnlyRunsTheMatchingCase(): void
    {
        // Each case ends with a break: no fall-through into the next case or the default.
        $template = '{% set out = [] %}{% switch value %}{% case 1 %}{% set out = out|merge(["1"]) %}'
            . '{% case 2 %}{% set out = out|merge(["2"]) %}{% default %}{% set out = out|merge(["d"]) %}{% endswitch %}'
            . '{{ out|join(",") }}';

        self::assertSame('1', $this->render($template, ['value' => 1]));
        self::assertSame('2', $this->render($template, ['value' => 2]));
        self::assertSame('d', $this->render($template, ['value' => 0]));
    }

    public function testSwitchCaseWithSeveralValues(): void
    {
        $template = '{% switch value %}{% case "a" or "b" or "c" %}abc{% case "d" %}d{% default %}other{% endswitch %}';

        self::assertSame('abc', $this->render($template, ['value' => 'a']));
        self::assertSame('abc', $this->render($template, ['value' => 'c']));
        self::assertSame('d', $this->render($template, ['value' => 'd']));
        // Regression: since Twig 3.21 "a" or "b" was parsed as one boolean expression (true),
        // and every truthy value matched the first case.
        self::assertSame('other', $this->render($template, ['value' => 'x']));
        self::assertSame('D', $this->render('{% switch 3 %}{% case 1 or 2 %}A{% default %}D{% endswitch %}'));
        self::assertSame('A', $this->render('{% switch 2 %}{% case 1 or 2 %}A{% default %}D{% endswitch %}'));
    }

    public function testSwitchValuesAreExpressions(): void
    {
        self::assertSame('match', $this->render(
            '{% switch item.type|upper %}{% case types.first %}match{% default %}none{% endswitch %}',
            ['item' => ['type' => 'logo'], 'types' => ['first' => 'LOGO']]
        ));
        self::assertSame('&lt;b&gt;', $this->render(
            '{% switch 1 %}{% case 1 %}{{ html }}{% endswitch %}',
            ['html' => '<b>']
        ), 'Case bodies are escaped like any other output.');
    }

    public function testSwitchWithOnlyADefault(): void
    {
        self::assertSame('default', $this->render('{% switch "x" %}{% default %}default{% endswitch %}'));
    }

    public function testSwitchSyntaxErrors(): void
    {
        foreach ([
            'text before the first case' => '{% switch 1 %}text{% case 1 %}1{% endswitch %}',
            'an unknown tag instead of case' => '{% switch 1 %}{% if true %}x{% endif %}{% endswitch %}',
            'a case after the default' => '{% switch 1 %}{% default %}d{% case 1 %}1{% endswitch %}',
            'no endswitch' => '{% switch 1 %}{% case 1 %}1',
        ] as $reason => $template) {
            try {
                $this->render($template);
                self::fail("A syntax error: {$reason}.");
            } catch (SyntaxError $e) {
                self::assertNotSame('', $e->getMessage(), $reason);
            }
        }

        try {
            $this->render("{% switch 1 %}\n{% if true %}{% endif %}{% endswitch %}");
            self::fail('A tag other than case, default or endswitch is a syntax error.');
        } catch (SyntaxError $e) {
            self::assertStringContainsString('"case", "default", or "endswitch"', $e->getMessage());
            self::assertStringContainsString('started at line 1', $e->getMessage());
        }
    }

    public function testPageblockAddsItsContentToTheDocument(): void
    {
        $output = $this->render('before{% pageblock bottom %}<div id="modal">{{ text }}</div>{% endpageblock %}after', ['text' => '<b>']);

        self::assertSame('beforeafter', $output, 'The block is not rendered in place.');
        self::assertSame(['<div id="modal">&lt;b&gt;</div>'], Document::getHtml('bottom'));
        self::assertSame([], Document::getHtml('top'));
    }

    public function testPageblockLocationAndPriority(): void
    {
        $this->render('{% pageblock bottom %}<p>1</p>{% endpageblock %}');
        $this->render('{% pageblock bottom with { priority: 5 } %}<p>first</p>{% endpageblock %}');
        $this->render('{% pageblock top with { priority: 1 } %}<p>top</p>{% endpageblock %}');
        $this->render('{% pageblock top with vars %}<p>top first</p>{% endpageblock %}', ['vars' => ['priority' => 3]]);
        $this->render('{% pageblock top with {} %}<p>top last</p>{% endpageblock %}');

        self::assertSame(['<p>first</p>', '<p>1</p>'], Document::getHtml('bottom'));
        self::assertSame(['<p>top first</p>', '<p>top</p>', '<p>top last</p>'], Document::getHtml('top'));
    }

    public function testEmptyPageblockAddsNothing(): void
    {
        self::assertSame('', $this->render('{% pageblock bottom %}{% endpageblock %}'));
        self::assertSame([], Document::getHtml('bottom'));
    }

    public function testPageblockVariablesMustBeAnArray(): void
    {
        try {
            $this->render('{% pageblock bottom with vars %}<p>x</p>{% endpageblock %}', ['vars' => 'high']);
            self::fail('A string is not a list of variables.');
        } catch (\Throwable $e) {
            $error = $e instanceof Error && $e->getPrevious() ? $e->getPrevious() : $e;
            self::assertInstanceOf(\UnexpectedValueException::class, $error);
            self::assertSame('{% pageblock with x %}: x is not an array', $error->getMessage());
        }
        self::assertSame([], Document::getHtml('bottom'));

        // Empty values are no variables: the default priority.
        $this->render('{% pageblock bottom with vars %}<p>x</p>{% endpageblock %}', ['vars' => null]);
        self::assertSame(['<p>x</p>'], Document::getHtml('bottom'));
    }

    public function testPageblockSyntaxErrors(): void
    {
        foreach ([
            'no location' => '{% pageblock %}x{% endpageblock %}',
            'a string location' => '{% pageblock "bottom" %}x{% endpageblock %}',
            'something else than with' => '{% pageblock bottom using {} %}x{% endpageblock %}',
            'no endpageblock' => '{% pageblock bottom %}x',
            'arguments to endpageblock' => '{% pageblock bottom %}x{% endpageblock bottom %}',
        ] as $reason => $template) {
            try {
                $this->render($template);
                self::fail("A syntax error: {$reason}.");
            } catch (SyntaxError $e) {
                self::assertNotSame('', $e->getMessage(), $reason);
            }
        }
        self::assertSame([], Document::getHtml('bottom'));
    }

    /**
     * The {% markdown %} tag compiles on every PHP version (rendering it needs the markdown
     * library: TwigMarkdownTest).
     */
    public function testMarkdownTagSyntax(): void
    {
        $twig = $this->theme->renderer();

        $source = "{% markdown %}\n# {{ title }}\n{% endmarkdown %}";
        self::assertNotNull($twig->createTemplate($source));
        // The body is captured and given to the markdown function of the extension.
        $env = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['markdown.html.twig' => $source]));
        $env->addExtension(new \Genesis\Component\Twig\TwigExtension());
        $php = $env->compileSource($env->getLoader()->getSourceContext('markdown.html.twig'));
        self::assertStringContainsString('ob_start();', $php);
        self::assertStringContainsString("getExtension('Genesis\\Component\\Twig\\TwigExtension')->markdownFunction(\$content)", $php);

        foreach ([
            'arguments' => '{% markdown extra %}x{% endmarkdown %}',
            'no endmarkdown' => '{% markdown %}x',
            'arguments to endmarkdown' => '{% markdown %}x{% endmarkdown x %}',
        ] as $reason => $source) {
            try {
                $twig->createTemplate($source);
                self::fail("A syntax error: {$reason}.");
            } catch (SyntaxError $e) {
                self::assertNotSame('', $e->getMessage(), $reason);
            }
        }
    }
}
