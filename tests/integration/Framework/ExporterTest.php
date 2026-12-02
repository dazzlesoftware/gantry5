<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Framework\Exporter;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The shared exporter (Export page, Grav and phpBB): the theme details and the platform; outlines,
 * menu settings and positions come from the site's files (ExportControllerTest exports them),
 * articles and categories from the Joomla exporter only.
 */
final class ExporterTest extends IntegrationTestCase
{
    public function testExportOfTheThemeDetails(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test Theme\n  version: 1.2.3\n  date: 2026-01-02\n  author:\n    name: Dazzle\n  copyright: (C) Test\n  license: GPLv3\n");
        $this->bootTheme();

        $export = (new Exporter())->all();

        // "genesis", as Html\Import expects (the exports had "Genesis": the import refused them).
        self::assertSame(['version' => GENESIS_VERSION, 'format' => 1], $export['export']['genesis']);
        self::assertSame(['name' => 'test', 'version' => '1.0.0'], $export['export']['platform']);
        self::assertSame('Test Theme', $export['export']['theme']['title']);
        self::assertSame('1.2.3', $export['export']['theme']['version']);
        self::assertSame(['name' => 'Dazzle'], $export['export']['theme']['author']);
        self::assertSame('GPLv3', $export['export']['theme']['license']);
        // An empty site: its base outline has no configuration files.
        self::assertSame(
            ['outlines' => [], 'positions' => [], 'menus' => [], 'content' => [], 'categories' => [], 'files' => []],
            array_diff_key($export, ['export' => true])
        );
    }

    public function testNothingElseIsExportedWithoutAPlatformExporter(): void
    {
        $exporter = new Exporter();

        self::assertSame([], $exporter->positions(false));
        self::assertSame([], $exporter->getOutlineAssignments('default'));
    }
}
