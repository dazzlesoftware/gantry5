<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Advanced Table: Bootstrap table with headings and pipe-separated rows; searching,
 * sorting and pagination are done by genesis-advancedtable.js from data attributes.
 *
 * Row cells are printed raw by design: a cell may contain links, badges or icons.
 */
final class AdvancedtableOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['advancedtable'];

    private const ROOT = "//section[contains(concat(' ', normalize-space(@class), ' '), ' g-advanced-table ')]";
    private const TABLE = self::ROOT . '/div/table';

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('advancedtable');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-advanced-table', 'text-left'], self::classes($root));
        self::assertTrue($root->hasAttribute('data-advanced-table'));
        self::assertSame('enable', $root->getAttribute('data-sortable'));
        self::assertSame('enable', $root->getAttribute('data-pagination'));
        self::assertSame('10', $root->getAttribute('data-per-page'));
        self::assertSame('--g-table-head-bg:#222222;--g-table-head-color:#ffffff;', $root->getAttribute('style'));
        self::assertSame(0, $out->count(self::ROOT . '/h3'));

        $search = $out->one(self::ROOT . "/label[@class='g-table-search']/input");
        self::assertSame('search', $search->getAttribute('type'));
        self::assertHasClass('form-control', $search);
        self::assertSame('Search table', $out->text(self::ROOT . "/label/span[@class='visually-hidden']"));

        self::assertSame(['table-responsive'], self::classes($out->one(self::ROOT . '/div[table]')));
        self::assertSame(['table', 'table-striped', 'table-hover', 'table-bordered'], self::classes($out->one(self::TABLE)));

        $headings = $out->all(self::TABLE . "/thead/tr/th[@scope='col']/button");
        self::assertSame(['Name', 'Value'], array_map(static fn (\DOMElement $b): string => trim(str_replace('↕', '', $b->textContent)), $headings));
        self::assertSame(['0', '1'], array_map(static fn (\DOMElement $b): string => $b->getAttribute('data-sort-column'), $headings));
        self::assertSame('button', $headings[0]->getAttribute('type'));
        self::assertSame(0, $out->count(self::TABLE . '/tbody/tr'), 'No rows by default.');

        self::assertSame(1, $out->count(self::ROOT . "/div[@class='g-table-footer']/span[@data-table-total]"));
        self::assertSame('Table pages', $out->attr(self::ROOT . "/div[@class='g-table-footer']/nav[@class='g-table-pagination']", 'aria-label'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/genesis-advancedtable.js'], $out->scripts('footer'));
    }

    public function testHeadingsAndRowsInOrder(): void
    {
        $out = $this->renderParticle('advancedtable', [
            'title' => 'Team',
            'headings' => ' Name | Role |Location ',
            'rows' => [
                ['title' => 'Row 1', 'cells' => 'Ann | Designer | Paris'],
                ['title' => 'Row 2', 'enabled' => false, 'cells' => 'Hidden|Row|Here'],
                ['title' => 'Row 3', 'enabled' => true, 'cells' => 'Bob|Developer|Oslo'],
                ['title' => 'Row 4'],
            ],
        ]);

        self::assertSame('Team', $out->text(self::ROOT . "/h3[@class='g-title']"));
        self::assertSame(['Name', 'Role', 'Location'], array_map(static fn (\DOMElement $b): string => trim(str_replace('↕', '', $b->textContent)), $out->all(self::TABLE . '/thead/tr/th/button')));

        $rows = $out->all(self::TABLE . '/tbody/tr');
        self::assertCount(3, $rows, 'Disabled rows are not shown (|default(true) turned false into true).');
        $cells = static fn (\DOMElement $row): array => array_map(static fn (\DOMNode $td): string => $td->textContent, iterator_to_array($row->getElementsByTagName('td')));
        self::assertSame(['Ann', 'Designer', 'Paris'], $cells($rows[0]), 'Cells are trimmed.');
        self::assertSame(['Bob', 'Developer', 'Oslo'], $cells($rows[1]));
        self::assertSame([''], $cells($rows[2]), 'A row without cells is one empty cell.');
        self::assertStringNotContainsString('Hidden', $out->html);
    }

    public function testTogglesRemoveFeaturesAndBootstrapClasses(): void
    {
        $out = $this->renderParticle('advancedtable', [
            'searchable' => 'disable',
            'sortable' => 'disable',
            'pagination' => 'disable',
            'perpage' => 25,
            'showtotal' => 'disable',
            'responsive' => 'disable',
            'striped' => 'disable',
            'hover' => 'disable',
            'bordered' => 'disable',
            'alignment' => 'center',
            'headerbackground' => '#000',
            'headercolor' => '#fff',
            'class' => 'my-table',
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-advanced-table', 'text-center', 'my-table'], self::classes($root));
        self::assertSame('disable', $root->getAttribute('data-sortable'));
        self::assertSame('disable', $root->getAttribute('data-pagination'));
        self::assertSame('25', $root->getAttribute('data-per-page'));
        self::assertSame('--g-table-head-bg:#000;--g-table-head-color:#fff;', $root->getAttribute('style'));
        self::assertSame(0, $out->count('//input'), 'No search field.');
        self::assertSame([], self::classes($out->one(self::ROOT . '/div[table]')), 'No responsive wrapper class.');
        self::assertSame(['table'], self::classes($out->one(self::TABLE)));
        self::assertSame(0, $out->count('//*[@data-table-total]'));
        self::assertSame(0, $out->count('//nav'));
    }

    public function testCellsAndTitleAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('advancedtable', [
            'title' => '<span class="t">Title</span>',
            'rows' => [['cells' => '<a class="cell-link" href="/x">Link</a>|<strong>Bold</strong>']],
        ]);

        self::assertRawHtmlField($out, "//h3/span[@class='t']");
        self::assertRawHtmlField($out, "//td/a[@class='cell-link'][@href='/x']");
        self::assertRawHtmlField($out, '//td/strong');
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('advancedtable', [
            'headings' => self::XSS_SCRIPT . '|' . self::XSS_ATTR,
            'class' => self::XSS_ATTR_ONLY,
            'alignment' => self::XSS_ATTR,
            'sortable' => self::XSS_ATTR_ONLY,
            'pagination' => self::XSS_ATTR,
            'perpage' => self::XSS_ATTR_ONLY,
            'headerbackground' => self::XSS_ATTR,
            'headercolor' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        $headings = $out->all(self::TABLE . '/thead/tr/th/button');
        self::assertSame(self::XSS_SCRIPT, trim(str_replace('↕', '', $headings[0]->textContent)));
        self::assertSame(self::XSS_ATTR, trim(str_replace('↕', '', $headings[1]->textContent)));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::ROOT, 'data-per-page'));
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('advancedtable', ['headings' => '', 'rows' => [], 'perpage' => 'abc', 'alignment' => '', 'striped' => 'unknown']);

        self::assertSame(['Name', 'Value'], array_map(static fn (\DOMElement $b): string => trim(str_replace('↕', '', $b->textContent)), $out->all(self::TABLE . '/thead/tr/th/button')), 'Empty headings use the default.');
        self::assertHasClass('text-left', $out->one(self::ROOT));
        self::assertSame(['table', 'table-hover', 'table-bordered'], self::classes($out->one(self::TABLE)), 'Unknown values disable the option.');
        self::assertSame(0, $out->count(self::TABLE . '/tbody/tr'));

        $out = $this->renderParticle('advancedtable', ['rows' => null]);
        self::assertSame(0, $out->count(self::TABLE . '/tbody/tr'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('advancedtable', ['headings' => 'A|B', 'rows' => [['cells' => '1|2']]]);
        $this->configureParticle('advancedtable', ['rows' => [['cells' => '3|4'], ['cells' => '5|6']]], 'home');

        $default = $this->renderParticle('advancedtable');
        self::assertCount(1, $default->all(self::TABLE . '/tbody/tr'));

        $outline = $this->renderParticle('advancedtable', [], 'home');
        self::assertSame(['A', 'B'], array_map(static fn (\DOMElement $b): string => trim(str_replace('↕', '', $b->textContent)), $outline->all(self::TABLE . '/thead/tr/th/button')), 'Headings inherited.');
        self::assertSame(['3', '4', '5', '6'], array_map(static fn (\DOMElement $td): string => $td->textContent, $outline->all(self::TABLE . '/tbody/tr/td')), 'Rows replaced by the outline.');
    }
}
