<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Full pages of the test theme (engine templates, no theme stylesheets): layout sections,
 * offcanvas, page attributes. Fast regression tests for the defects found by ThemePageTest.
 */
final class PageRenderingTest extends IntegrationTestCase
{
    private const LAYOUT = [
        'version' => 3,
        'preset' => ['name' => 'test'],
        'layout' => [
            '/header/' => [['logo-1 4', 'custom-1 8']],
            '/mainbar/' => [['system-content-1']],
            'offcanvas' => [['custom-2']],
        ],
        'structure' => [
            'offcanvas' => ['attributes' => ['id' => 'g-offcanvas', 'class' => 'offcanvas-class']],
        ],
        'content' => [
            'custom-1' => ['attributes' => ['html' => '<p>Header text</p>']],
            'custom-2' => ['attributes' => ['html' => '<p>Drawer text</p>']],
        ],
    ];

    /**
     * Regression: the offcanvas included its rows without passing them as the segment, so every
     * row printed the offcanvas' own id and classes (duplicate id "g-offcanvas").
     */
    public function testOffcanvasRowsUseTheirOwnAttributes(): void
    {
        $xpath = $this->render(self::LAYOUT);

        self::assertSame(1, $xpath->query('//*[@id="g-offcanvas"]')->length, 'One element with the offcanvas id.');
        $offcanvas = $xpath->query('//*[@id="g-offcanvas"]')->item(0);
        self::assertStringContainsString('offcanvas-class', $offcanvas->getAttribute('class'));
        $row = $xpath->query('.//*[contains(concat(" ", @class, " "), " row ")]', $offcanvas)->item(0);
        self::assertInstanceOf(\DOMElement::class, $row, 'The offcanvas has its row.');
        self::assertStringNotContainsString('offcanvas-class', $row->getAttribute('class'), 'The row has its own classes.');
        self::assertStringContainsString('Drawer text', $offcanvas->textContent);
    }

    public function testSectionsColumnsAndContent(): void
    {
        $xpath = $this->render(self::LAYOUT);

        $header = $xpath->query('//*[@id="g-header"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $header);
        $columns = $xpath->query('.//*[starts-with(@class, "col col-")]', $header);
        self::assertSame(2, $columns->length);
        // Blocks stack below the tablet breakpoint and take their span from it up (as in Gantry 5).
        self::assertSame('col col-12 col-md-4', $columns->item(0)->getAttribute('class'));
        self::assertSame('col col-12 col-md-8', $columns->item(1)->getAttribute('class'));
        self::assertSame(1, $xpath->query('//*[@id="g-mainbar"]//*[@id="page-content"]')->length, 'The page content is in the content section.');
    }

    /**
     * Regression: block spans were printed as bare `col-N` classes, so multi-column rows (such as
     * the WordPress post page with its sidebar) kept their columns on phones and overflowed.
     * Explicit small-screen widths are kept as configured.
     */
    public function testBlocksStackOnPhonesUnlessSmallScreenWidthsAreSet(): void
    {
        $layout = self::LAYOUT;
        $layout['layout']['/footer/'] = [['custom-3 6', 'custom-4 6']];
        $layout['content']['custom-3'] = ['attributes' => ['html' => '<p>A</p>'], 'block' => ['columns' => ['sm' => 6, 'lg' => 3]]];
        $layout['content']['custom-4'] = ['attributes' => ['html' => '<p>B</p>'], 'block' => ['columns' => ['lg' => 9]]];
        $layout['layout']['/mainbar/'] = [['system-content-1 12']];
        $xpath = $this->render($layout);

        $footer = $xpath->query('//*[@id="g-footer"]//*[starts-with(@class, "col col-")]');
        self::assertSame(2, $footer->length);
        self::assertSame('col col-6 col-sm-6 col-lg-3', $footer->item(0)->getAttribute('class'), 'Explicit sm width: unchanged.');
        self::assertSame('col col-12 col-md-6 col-lg-9', $footer->item(1)->getAttribute('class'), 'Stacks on phones, keeps its lg width.');

        $main = $xpath->query('//*[@id="g-mainbar"]//*[starts-with(@class, "col col-")]');
        self::assertSame('col col-12', $main->item(0)->getAttribute('class'), 'A full-width block needs no tier.');
    }

    /**
     * Column settings of the layout manager (lm/layout-settings.js) are real Bootstrap classes.
     */
    public function testColumnSizingOffsetOrderAndAlignment(): void
    {
        $layout = self::LAYOUT;
        $layout['layout']['/footer/'] = [['custom-3 4', 'custom-4 4', 'custom-5 4']];
        $layout['content']['custom-3'] = ['attributes' => ['html' => '<p>A</p>'], 'block' => [
            'sizing' => ['md' => 'auto'], 'offset' => ['lg' => 2], 'order' => ['xs' => 'last', 'md' => 1], 'align' => 'center',
        ]];
        $layout['content']['custom-4'] = ['attributes' => ['html' => '<p>B</p>'], 'block' => ['sizing' => ['xs' => 'fill', 'lg' => 'auto'], 'offset' => ['xs' => 0, 'md' => 0]]];
        $layout['content']['custom-5'] = ['attributes' => ['html' => '<p>C</p>'], 'block' => [
            // Values the settings dialog never writes are ignored.
            'sizing' => ['md' => 'half'], 'offset' => ['md' => 12], 'order' => ['md' => 9], 'align' => 'middle" onclick="x',
        ]];
        $xpath = $this->render($layout);

        $footer = $xpath->query('//*[@id="g-footer"]//*[starts-with(@class, "col")]');
        self::assertSame(3, $footer->length);
        self::assertSame('col col-12 col-md-auto order-last order-md-1 offset-lg-2 align-self-center', $this->sorted($footer->item(0)), 'Stacks, automatic width from md.');
        self::assertSame('col col-lg-auto offset-md-0', $this->sorted($footer->item(1)), 'Fills the row on phones (no stacking), no offset-0 below sm.');
        self::assertSame('col col-12 col-md-4', $footer->item(2)->getAttribute('class'));
    }

    /**
     * Row settings of the layout manager: gutters and alignment, before the row's own classes.
     */
    public function testRowGuttersAndAlignment(): void
    {
        $layout = self::LAYOUT;
        $layout['layout']['/footer/'] = ['grid-footer' => ['custom-3 6', 'custom-4 6']];
        $layout['structure']['grid-footer'] = ['attributes' => ['gutter' => ['x' => 0, 'y' => 3], 'justify' => 'between', 'align' => 'end', 'class' => 'my-row']];
        $layout['content']['custom-3'] = ['attributes' => ['html' => '<p>A</p>']];
        $layout['content']['custom-4'] = ['attributes' => ['html' => '<p>B</p>']];
        $xpath = $this->render($layout);

        $row = $xpath->query('//*[@id="g-footer"]//*[starts-with(@class, "row")]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $row);
        self::assertSame('row gx-0 gy-3 justify-content-between align-items-end my-row', $row->getAttribute('class'));

        $plain = $xpath->query('//*[@id="g-header"]//*[starts-with(@class, "row")]')->item(0);
        self::assertSame('row', $plain->getAttribute('class'), 'A row without settings is unchanged.');
    }

    private function sorted(\DOMElement $element): string
    {
        $classes = explode(' ', $element->getAttribute('class'));
        $columns = array_values(array_filter($classes, static fn (string $class): bool => $class === 'col' || str_starts_with($class, 'col-')));
        $rest = array_values(array_diff($classes, $columns));
        sort($rest);
        $order = ['order', 'offset', 'align'];
        usort($rest, static fn (string $a, string $b): int => array_search(strtok($a, '-'), $order, true) <=> array_search(strtok($b, '-'), $order, true));

        return implode(' ', array_merge($columns, $rest));
    }

    /**
     * Regression: pages failed with a type error when the outline had no page settings
     * (page.html, page.body.attribs), and attribute values were printed unescaped.
     */
    public function testPageAttributes(): void
    {
        $xpath = $this->render(self::LAYOUT);
        self::assertSame(1, $xpath->query('/html/body')->length, 'Renders without page settings.');
    }

    public function testPageAttributeValuesAreEscaped(): void
    {
        $this->siteFile('theme/config/default/page/body.yaml', Yaml::dump(['attribs' => ['class' => 'site-body', 'data-x' => '"><script>alert(1)</script>']]));
        $this->siteFile('theme/config/default/page/html.yaml', Yaml::dump(['lang' => 'en-GB" onload="alert(1)']));
        $xpath = $this->render(self::LAYOUT);

        $body = $xpath->query('/html/body')->item(0);
        self::assertStringContainsString('site-body', $body->getAttribute('class'));
        self::assertSame('"><script>alert(1)</script>', $body->getAttribute('data-x'), 'The value is one attribute.');
        self::assertSame(0, $xpath->query('//script[contains(., "alert(1)")]')->length);
        self::assertFalse($xpath->query('/html')->item(0)->hasAttribute('onload'));
    }

    private function render(array $layout): \DOMXPath
    {
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump($layout, 10));
        // Engine stylesheets only, compiled once into a shared media folder.
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Test', 'title' => 'Test Theme', 'version' => '1.0.0'], 'configuration' => ['css' => [
            'compiler' => '\Genesis\Component\Stylesheet\ScssCompiler', 'target' => 'genesis-media://css-compiled', 'paths' => ['genesis-engine://scss'], 'files' => [],
        ]]], 10));
        Platform::$media = 'tests/.sites/.cache/test-theme/media';
        if (!is_dir(GENESIS_ROOT . '/' . Platform::$media)) {
            mkdir(GENESIS_ROOT . '/' . Platform::$media, 0777, true);
        }
        $this->bootTheme()->setLayout('default', true);
        $html = $this->genesis['theme']->render('index.html.twig', ['page_content' => '<p id="page-content">Page</p>']);

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
