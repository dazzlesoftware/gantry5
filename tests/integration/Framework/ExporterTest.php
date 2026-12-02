<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Framework\Exporter;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The shared exporter (Export page): the theme details; the content parts are
 * exported by the platform exporters (Joomla, WordPress) only.
 */
final class ExporterTest extends IntegrationTestCase
{
    public function testExportOfTheThemeDetails(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test Theme\n  version: 1.2.3\n  date: 2026-01-02\n  author:\n    name: Dazzle\n  copyright: (C) Test\n  license: GPLv3\n");
        $this->bootTheme();

        $export = (new Exporter())->all();

        self::assertSame(['version' => GENESIS_VERSION, 'format' => 1], $export['export']['Genesis']);
        self::assertSame(['name' => 'default', 'version' => '0.0'], $export['export']['platform']);
        self::assertSame('Test Theme', $export['export']['theme']['title']);
        self::assertSame('1.2.3', $export['export']['theme']['version']);
        self::assertSame(['name' => 'Dazzle'], $export['export']['theme']['author']);
        self::assertSame('GPLv3', $export['export']['theme']['license']);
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
