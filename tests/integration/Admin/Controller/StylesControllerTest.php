<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Events\StylesEvent;
use Genesis\Component\Stylesheet\ScssCompiler;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The styles (Admin\Controller\Html\Configurations\Styles) driven through the admin router
 * ("configurations/<outline>/styles/..."): the styles page, one style block, saving the styles
 * of an outline and compiling the theme's stylesheets with them (SCSS compiler, CSS in the
 * temporary site's media folder), compiler warnings and errors.
 *
 * The test theme has one style block (accent) and one SCSS file using its variables.
 */
final class StylesControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';

        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Test', 'title' => 'Test Theme', 'version' => '1.0.0'], 'configuration' => ['css' => [
            'compiler' => '\Genesis\Component\Stylesheet\ScssCompiler', 'target' => 'genesis-media://css-compiled', 'paths' => ['genesis-theme://scss'], 'files' => ['test'],
        ]]], 10));
        $this->siteFile('theme/blueprints/styles/accent.yaml', Yaml::dump(['name' => 'Accent Colors', 'description' => 'Accent colors', 'type' => 'core', 'form' => ['fields' => [
            'color-1' => ['type' => 'input.colorpicker', 'label' => 'Accent Color 1', 'default' => '#f52d2d'],
            'color-2' => ['type' => 'input.colorpicker', 'label' => 'Accent Color 2', 'default' => '#ff7e7e'],
        ]]], 10));
        $this->siteFile('theme/scss/test.scss', ".accent-1 { color: \$accent-color-1; }\n.accent-2 { color: \$accent-color-2; }\n");
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        $this->nextRequest();
    }

    public function testTheStylesPageShowsTheStyleBlocks(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['accent' => ['color-1' => '#123456']]));
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/default/styles')->getContent();
        $pairs = (new FormSubmission($html))->pairs();

        self::assertSame('#123456', $pairs['styles[accent][color-1]'] ?? null, 'The saved value.');
        self::assertSame('#ff7e7e', $pairs['styles[accent][color-2]'] ?? null, 'The default value.');
        self::assertStringContainsString('Accent Colors', $html);
    }

    public function testAnOutlineShowsInheritedValues(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['accent' => ['color-1' => '#123456']]));
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/blog/styles')->getContent();

        self::assertArrayNotHasKey('styles[accent][color-1]', (new FormSubmission($html))->pairs(), 'Inherited values are not posted.');
        self::assertStringContainsString('#123456', $html, 'The inherited value is shown.');
    }

    public function testOneStyleBlock(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/styles/blocks/accent')->getContent();

        self::assertStringContainsString('Accent Color 1', $html);
        self::assertStringContainsString('#f52d2d', $html);

        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/blog/styles/blocks/accent')->getContent();
        self::assertStringContainsString('Accent Color 1', $html);
    }

    public function testSaveWritesTheStylesAndCompilesTheCss(): void
    {
        $events = [];
        $this->genesis['events']->addListener('admin.styles.save', static function (StylesEvent $event) use (&$events) {
            $events[] = $event->data;
        });

        $json = $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-1' => '#abcdef', 'color-2' => '#fedcba']]]);

        self::assertTrue($json['success']);
        self::assertSame('CSS Compiled', $json['title']);
        self::assertSame('The CSS was successfully compiled', $json['html']);
        self::assertSame([['accent' => ['color-1' => '#abcdef', 'color-2' => '#fedcba']]], $events);
        self::assertSame(['accent' => ['color-1' => '#abcdef', 'color-2' => '#fedcba']], Yaml::parseFile("{$this->config}/default/styles.yaml"));

        $css = $this->compiledCss('test');
        self::assertMatchesRegularExpression('/\.accent-1\s*\{\s*color:\s*#abcdef/', $css);
        self::assertMatchesRegularExpression('/\.accent-2\s*\{\s*color:\s*#fedcba/', $css);
    }

    /**
     * Saving the base outline compiles its CSS now and removes the CSS of the other outlines
     * (they inherit the changed values and are compiled again when used). Regression: the
     * outlines were read with an (array) cast of the collection and nothing was removed.
     */
    public function testSavingTheBaseOutlineInvalidatesTheCssOfTheOtherOutlines(): void
    {
        $this->adminJson('POST', 'configurations/blog/styles', ['styles' => ['accent' => ['color-1' => '#111111']]]);
        $blogCss = $this->site . '/media/css-compiled/test_blog.css';
        self::assertFileExists($blogCss);
        self::assertMatchesRegularExpression('/color:\s*#111111?/', (string) file_get_contents($blogCss));
        self::assertSame(['accent' => ['color-1' => '#111111']], Yaml::parseFile("{$this->config}/blog/styles.yaml"));

        $this->nextRequest();
        $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-2' => '#222222']]]);

        self::assertFileDoesNotExist($blogCss, 'The CSS of the other outline is compiled again on demand.');
        self::assertMatchesRegularExpression('/color:\s*#222222?/', $this->compiledCss('test'));
    }

    /**
     * Regression (found by the end-to-end tests on Joomla): outline ids are array keys, so
     * Joomla's numeric ids (template style ids) are ints, and invalidating their CSS passed an
     * int to CssCompiler::setConfiguration(): saving the base outline's styles failed with 500.
     */
    public function testSavingTheBaseOutlineInvalidatesNumericOutlines(): void
    {
        $this->siteFile('theme/config/46/index.yaml', "name: '46'\n");
        $this->nextRequest();
        $this->adminJson('POST', 'configurations/46/styles', ['styles' => ['accent' => ['color-1' => '#111111']]]);
        $css = $this->site . '/media/css-compiled/test_46.css';
        self::assertFileExists($css);

        $this->nextRequest();
        $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-2' => '#222222']]]);

        self::assertFileDoesNotExist($css, 'The CSS of the numeric outline is compiled again on demand.');
    }

    public function testSavingOneBlockKeepsTheOthers(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['accent' => ['color-1' => '#123456'], 'other' => ['x' => 'y']]));
        $this->nextRequest();

        $json = $this->adminJson('POST', 'configurations/default/styles/blocks/accent', ['color-1' => '#654321']);

        self::assertTrue($json['success']);
        $saved = Yaml::parseFile("{$this->config}/default/styles.yaml");
        self::assertSame('#654321', $saved['accent']['color-1']);
        self::assertSame(['x' => 'y'], $saved['other'], 'Other blocks are kept.');
    }

    /**
     * Regression: the page shown after an HTML save had the values from before the save.
     */
    public function testAnHtmlSaveShowsTheStylesPage(): void
    {
        $response = $this->adminRequest('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-1' => '#0a0b0c']]]);
        self::assertStringContainsString('#0a0b0c', $response->getContent());

        $this->nextRequest();
        $response = $this->adminRequest('POST', 'configurations/default/styles/blocks/accent', ['color-1' => '#0d0e0f']);
        self::assertStringContainsString('#0d0e0f', $response->getContent());
    }

    public function testCompile(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/styles/compile');

        self::assertSame('CSS Compiled', $json['title']);
        self::assertMatchesRegularExpression('/color:\s*#f52d2d/', $this->compiledCss('test'), 'The default values.');

        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'configurations/default/styles/compile', [], 'html');
    }

    public function testCompilerWarningsAreReported(): void
    {
        $this->siteFile('theme/scss/test.scss', "@warn \"Deprecated variable\";\n.accent-1 { color: \$accent-color-1; }\n");
        $this->nextRequest();

        $json = $this->adminJson('POST', 'configurations/default/styles/compile');

        self::assertTrue($json['success']);
        self::assertTrue($json['warning']);
        self::assertSame('CSS Compiled With Warnings', $json['title']);
        self::assertStringContainsString('Deprecated variable', $json['html']);
    }

    public function testScssErrorsFailTheSave(): void
    {
        $this->siteFile('theme/scss/test.scss', ".broken { color: \$undefined-variable; }\n");
        $this->nextRequest();

        try {
            $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-1' => '#abcdef']]]);
            self::fail('An SCSS error fails the request.');
        } catch (\Exception $e) {
            self::assertStringContainsString('undefined-variable', $e->getMessage());
        }
        self::assertSame(['accent' => ['color-1' => '#abcdef']], Yaml::parseFile("{$this->config}/default/styles.yaml"), 'The styles are saved first.');

        // Regression: the failed compilation left an empty, locked stylesheet (it looked compiled).
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css');
        $this->siteFile('theme/scss/test.scss', ".accent-1 { color: \$accent-color-1; }\n");
        $this->nextRequest();
        $this->adminJson('POST', 'configurations/default/styles/compile');
        self::assertMatchesRegularExpression('/color:\s*#abcdef/', $this->compiledCss('test'));
    }

    /**
     * Regression: reset showed the saved values (display() replaced its empty data).
     */
    public function testResetShowsTheDefaults(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['accent' => ['color-1' => '#123456']]));
        $this->nextRequest();

        // DELETE "blocks/<id>" (the outline pages have no DELETE route in the router, the admin does not use it).
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Styles($this->genesis);
        unset($this->genesis['request']);
        $this->genesis['request'] = new \Genesis\Tests\Integration\Support\AdminRequest('DELETE');
        $this->genesis['configuration'] = 'default';
        $html = $controller->execute('DELETE', ['blocks', 'accent'], ['outline' => 'default', 'ajax' => false, 'location' => 'configurations/styles'])->getContent();

        self::assertStringNotContainsString('#123456', $html);
        self::assertStringContainsString('#f52d2d', $html);
    }

    public function testCompilerWarningsOfASave(): void
    {
        $this->siteFile('theme/scss/test.scss', "@warn \"Deprecated variable\";\n.accent-1 { color: \$accent-color-1; }\n");
        $this->nextRequest();

        $json = $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-1' => '#abcdef']]]);

        self::assertTrue($json['success']);
        self::assertTrue($json['warning']);
        self::assertSame('CSS Compiled With Warnings', $json['title']);
        self::assertStringContainsString('Outline: default', $json['html']);
        self::assertStringContainsString('Deprecated variable', $json['html']);
        self::assertMatchesRegularExpression('/color:\s*#abcdef/', $this->compiledCss('test'), 'Compiled despite the warning.');
    }

    /**
     * A theme's compiler can give the title of the warnings (__TITLE__).
     *
     * Regression: saving the styles ignored the title and showed it as the warnings of an
     * outline named "__TITLE__" (only compiling the CSS used it).
     */
    public function testTheCompilerCanGiveTheTitleOfTheWarnings(): void
    {
        $this->useTitledCompiler();

        $json = $this->adminJson('POST', 'configurations/default/styles/compile');
        self::assertTrue($json['warning']);
        self::assertSame('Fonts Not Found', $json['title']);
        self::assertStringContainsString('The font Roboto was not found', $json['html']);
        self::assertStringNotContainsString('__TITLE__', $json['html']);

        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/blog/styles', ['styles' => ['accent' => ['color-1' => '#abcdef']]]);
        self::assertTrue($json['warning']);
        self::assertSame('Fonts Not Found', $json['title']);
        self::assertStringContainsString('Outline: blog', $json['html']);
        self::assertStringNotContainsString('__TITLE__', $json['html']);
    }

    public function testOneFieldOfAStyleBlock(): void
    {
        $this->siteFile('theme/blueprints/styles/links.yaml', Yaml::dump(['name' => 'Links', 'type' => 'block', 'form' => ['fields' => [
            'items' => ['type' => 'collection.list', 'array' => true, 'label' => 'Items', 'value' => 'name', 'key' => 'name', 'fields' => [
                '.name' => ['type' => 'input.text', 'label' => 'Link Name'],
            ]],
            'group.list' => ['type' => 'collection.list', 'array' => true, 'label' => 'Grouped', 'value' => 'name', 'fields' => [
                '.name' => ['type' => 'input.text', 'label' => 'Grouped Name'],
            ]],
        ]]], 10));
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['links' => ['items' => [['name' => 'Saved <Link>']]]], 10));
        $this->nextRequest();

        // One item of the collection: its fields, with the saved values.
        $html = $this->adminRequest('GET', 'configurations/default/styles/blocks/links/items/0')->getContent();
        self::assertStringContainsString('Link Name', $html);
        self::assertStringContainsString('Saved &lt;Link&gt;', $html);
        self::assertStringContainsString('configurations/default/styles/blocks/links', $html, 'Back to the block.');
        self::assertStringContainsString('name', $html, 'The key of the collection.');

        // The whole collection, in an outline: the inherited items.
        $this->nextRequest('blog');
        $html = $this->adminRequest('GET', 'configurations/blog/styles/blocks/links/items')->getContent();
        self::assertStringContainsString('data-genesis-collections', $html);
        self::assertStringContainsString('data-collection-key="[0][name]"', $html);
        self::assertStringContainsString('view=configurations/blog/styles/blocks/links&amp;', $html, 'Back to the block.');

        // A field with a dotted name: back to its parent.
        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/styles/blocks/links/group/list')->getContent();
        self::assertStringContainsString('configurations/default/styles/blocks/links/group', $html);

        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'configurations/default/styles/blocks/links/missing');

        // The route of the field, like the particle settings field (regression: "styles.styles.links...").
        $this->nextRequest('blog');
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Styles($this->genesis);
        $this->genesis['configuration'] = 'blog';
        $controller->execute('GET', ['blocks', 'links', 'items', '0'], ['outline' => 'blog', 'ajax' => false, 'location' => 'configurations/styles']);
        $params = (new \ReflectionProperty($controller, 'params'))->getValue($controller);
        self::assertSame('configurations.blog.styles.blocks.links.items.0', $params['route'] ?? null);
    }

    public function testSavingTheBaseOutlineRemovesTheSourceMapsOfTheOtherOutlines(): void
    {
        $css = $this->siteFile('media/css-compiled/test_blog.css', '.x{}');
        $map = $this->siteFile('media/css-compiled/test_blog.css.map', '{}');
        $other = $this->siteFile('media/css-compiled/test.css.map', '{}');

        $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-1' => '#222222']]]);

        self::assertFileDoesNotExist($css);
        self::assertFileDoesNotExist($map);
        self::assertFileExists($other, 'The base outline is compiled now.');
    }

    /**
     * Blocks without a blueprint (removed from the theme) are saved without validation.
     */
    public function testSaveKeepsUnknownBlocks(): void
    {
        $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['accent' => ['color-1' => '#abcdef'], 'removed' => ['x' => 'y'], 'flat' => 'value']]);

        $saved = Yaml::parseFile("{$this->config}/default/styles.yaml");
        self::assertSame(['x' => 'y'], $saved['removed']);
        self::assertSame('value', $saved['flat']);
    }

    public function testListAndRootActionsAreForbidden(): void
    {
        $this->assertAdminError(403, 'POST', 'configurations/default/styles/blocks');
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'configurations/default/styles/blocks');
    }

    private function useTitledCompiler(): void
    {
        $theme = Yaml::parseFile($this->site . '/themes/test/genesis/theme.yaml');
        $theme['configuration']['css']['compiler'] = TitledWarningsCompiler::class;
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump($theme, 10));
        $this->nextRequest();
    }

    private function compiledCss(string $file): string
    {
        $path = $this->site . "/media/css-compiled/{$file}.css";
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}

/**
 * A theme compiler that reports missing fonts with its own title for the warnings.
 */
final class TitledWarningsCompiler extends ScssCompiler
{
    public function getWarnings(): array
    {
        return ['__TITLE__' => 'Fonts Not Found', 'fonts' => ['The font Roboto was not found']] + parent::getWarnings();
    }
}
