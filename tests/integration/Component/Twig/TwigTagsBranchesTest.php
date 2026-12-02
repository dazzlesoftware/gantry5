<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Twig;

use Genesis\Component\Config\Config;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\TestTheme;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

/**
 * The Genesis Twig tags (switch, pageblock, markdown, try), rendered from small templates
 * through the theme's Twig environment: their output, their optional parts and the syntax
 * errors of the switch tag.
 */
final class TwigTagsBranchesTest extends IntegrationTestCase
{
    private TestTheme $theme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->theme = $this->bootTheme();
        new Document();
    }

    private function render(string $template, array $context = []): string
    {
        return $this->theme->compile($template, $context);
    }

    /**
     * switch: the matching case (one of several values), the default, no default, cases
     * without a body, and the whitespace before the first case.
     */
    public function testSwitch(): void
    {
        $template = "{% switch type %}\n  {% case 'a' %}A{% case 'b' or 'c' %}B or C{% default %}Other{% endswitch %}";

        self::assertSame('A', $this->render($template, ['type' => 'a']));
        self::assertSame('B or C', $this->render($template, ['type' => 'b']));
        self::assertSame('B or C', $this->render($template, ['type' => 'c']));
        self::assertSame('Other', $this->render($template, ['type' => 'x']));

        $noDefault = '{% switch n %}{% case 1 %}one{% case 2 %}two{% endswitch %}';
        self::assertSame('two', $this->render($noDefault, ['n' => 2]));
        self::assertSame('', $this->render($noDefault, ['n' => 3]), 'No default: nothing.');

        // A case without content prints nothing: it does not fall through to the next case.
        self::assertSame('', $this->render('{% switch n %}{% case 1 %}{% case 2 %}two{% endswitch %}', ['n' => 1]));
    }

    /**
     * switch: only case, default and endswitch can follow the switch tag.
     */
    public function testSwitchSyntaxErrors(): void
    {
        try {
            $this->render('{% switch n %}{% if n %}{% endif %}{% endswitch %}', ['n' => 1]);
            self::fail('Other tags inside switch are a syntax error.');
        } catch (SyntaxError $e) {
            self::assertStringContainsString('Twig was looking for the following tags "case", "default", or "endswitch"', $e->getMessage());
        }

        $this->expectException(SyntaxError::class);
        $this->render('{% switch n %}text{% case 1 %}one{% endswitch %}', ['n' => 1]);
    }

    /**
     * pageblock: the content is added to the document at the given location, with the
     * priority of the "with" variables, and nothing is printed in place.
     */
    public function testPageblock(): void
    {
        self::assertSame('before|after', $this->render('before|{% pageblock bottom %}<div>Bottom {{ n }}</div>{% endpageblock %}after', ['n' => 1]));
        self::assertSame('', $this->render('{% pageblock bottom with { priority: 10 } %}<div>First</div>{% endpageblock %}'));
        self::assertSame('', $this->render('{% pageblock footer %}<p>Footer</p>{% endpageblock %}'));

        self::assertSame(['<div>First</div>', '<div>Bottom 1</div>'], Document::getHtml('bottom'), 'Higher priority first.');
        self::assertSame(['<p>Footer</p>'], Document::getHtml('footer'));
    }

    /**
     * pageblock: the variables must be an array.
     */
    public function testPageblockVariablesMustBeAnArray(): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('{% pageblock with x %}: x is not an array');

        $this->render('{% pageblock bottom with 5 %}x{% endpageblock %}');
    }

    /**
     * markdown: the content is converted, without the indentation of its first line.
     */
    public function testMarkdown(): void
    {
        // erusev/parsedown declares an implicitly nullable parameter, deprecated on PHP 8.4
        // (raised once, when the class is loaded): not what is tested here.
        @class_exists(\Parsedown::class);

        $html = $this->render("<div>\n    {% markdown %}\n    This is **bold** and {{ word }}\n\n    1. First\n    2. Second\n    {% endmarkdown %}\n</div>", ['word' => '_emphasis_']);

        self::assertStringContainsString('<p>This is <strong>bold</strong> and <em>emphasis</em></p>', $html);
        self::assertStringContainsString("<ol>\n<li>First</li>\n<li>Second</li>\n</ol>", $html);
    }

    /**
     * try: the content when it renders, the catch block (ending with endcatch or endtry) with
     * the error when it fails. Debug mode rethrows the errors.
     */
    public function testTryCatch(): void
    {
        $failing = '{% try %}before {{ include("missing.html.twig") }}{% catch %}failed: {{ e.message|slice(0, 23) }}{% endtry %}';

        self::assertSame('ok', $this->render('{% try %}ok{% catch %}failed{% endcatch %}'));
        self::assertSame('ok', $this->render('{% try %}ok{% catch %}failed{% endtry %}'));

        $global = $this->genesis['global']->toArray();
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => new Config(['debug' => false] + $global);
        self::assertSame('before failed: Unable to find template', $this->render($failing), 'The output of the try block is kept.');
        self::assertSame('', $this->render('{% try %}{{ include("missing.html.twig") }}{% catch %}{% endtry %}'), 'An empty catch block.');

        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => new Config(['debug' => true] + $global);
        $this->expectException(LoaderError::class);
        $this->render($failing);
    }
}
