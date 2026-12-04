<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Importer;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\WordPress\WidgetImporter;
use Genesis\WordPress\Widgets;
use Symfony\Component\Yaml\Yaml;

/**
 * Widgets of WordPress outline archives imported again (WidgetImporter): widgets imported before
 * are updated instead of duplicated, widgets edited on the site since they were imported are kept,
 * widgets that were not imported are never overwritten, deleted widgets are created again, archives
 * of another installation never map to the local widgets that have the same ids, and "import as
 * copies" still adds every widget.
 *
 * Site A exports; site B imports (other options, other genesis_site_id). WordPress functions
 * and options: fixtures/wordpress-functions.php (one PHP process per test).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class WordpressWidgetImportTest extends IntegrationTestCase
{
    use OutlineSite;

    private const CLASSES = '/src/platforms/wordpress/classes/Genesis';

    private const LOGO = ['type' => 'logo', 'particle' => ['image' => 'genesis-media://images/logo.png'], 'genesis_classes' => 'box'];

    protected function setUp(): void
    {
        require_once __DIR__ . '/fixtures/wordpress-functions.php';
        require_once GENESIS_ROOT . self::CLASSES . '/WordPress/Widgets.php';
        require_once GENESIS_ROOT . self::CLASSES . '/WordPress/WidgetImporter.php';
        require_once GENESIS_ROOT . self::CLASSES . '/Framework/Exporter.php';
        require_once GENESIS_ROOT . self::CLASSES . '/Framework/Importer.php';

        parent::setUp();

        $GLOBALS['wp_widget_factory'] = (object) ['widgets' => [
            'WP_Widget_Text' => (object) ['id_base' => 'text', 'name' => 'Text', 'widget_options' => []],
            'Genesis_Particle_Widget' => (object) ['id_base' => 'particle_widget', 'name' => 'Particle', 'widget_options' => []],
        ]];
        $GLOBALS['wp_registered_widget_controls'] = [['id_base' => 'text'], ['id_base' => 'particle_widget']];
        $GLOBALS['wp_registered_sidebars'] = ['sidebar-1' => ['name' => 'Sidebar'], 'footer' => ['name' => 'Footer']];

        $this->bootTheme();
    }

    public function testAnArchiveOfAnotherInstallationIsImportedOnceAndUpdated(): void
    {
        $archive = $this->siteA();

        // Site B has its own text-2: an unrelated widget with the same id.
        $this->siteB();
        $report = (new WidgetImporter())->import($archive);

        self::assertSame([['sidebar-1', 'text-3', 'created'], ['sidebar-1', 'particle_widget-1', 'created']], self::actions($report));
        self::assertSame(['title' => 'Mine', 'text' => 'Site B'], $this->widget('text', 2), 'The local widget with the same id is not overwritten.');
        self::assertSame(['title' => 'Hello', 'text' => 'World'], $this->settings('text', 3));
        self::assertSame(self::LOGO, $this->settings('particle_widget', 1));
        self::assertSame(['text-3', 'particle_widget-1'], $this->sidebar('sidebar-1'));
        self::assertSame(['text-2'], $this->sidebar('wp_inactive_widgets'), 'The sidebar\'s other widgets become inactive.');
        self::assertSame(['footer-text-9'], $this->sidebar('footer'), 'Other sidebars are unchanged.');

        // The same archive again: nothing is added.
        $before = $GLOBALS['wp_test_options'];
        $report = (new WidgetImporter())->import($archive);
        self::assertSame([['sidebar-1', 'text-3', 'unchanged'], ['sidebar-1', 'particle_widget-1', 'unchanged']], self::actions($report));
        self::assertSame($before, $GLOBALS['wp_test_options'], 'A repeated import changes nothing.');

        // Site A changed its widget: the imported widget is updated, not added.
        $changed = $archive;
        $changed['sidebar-1'][0]['wordpress']['title'] = 'Hello again';
        $report = (new WidgetImporter())->import($changed);
        self::assertSame([['sidebar-1', 'text-3', 'updated'], ['sidebar-1', 'particle_widget-1', 'unchanged']], self::actions($report));
        self::assertSame(['title' => 'Hello again', 'text' => 'World'], $this->settings('text', 3));
        self::assertSame([2, 3, '_multiwidget'], array_keys($GLOBALS['wp_test_options']['widget_text']));
    }

    public function testWidgetsEditedOnTheSiteAreKept(): void
    {
        $archive = $this->siteA();
        $this->siteB();
        (new WidgetImporter())->import($archive);

        // Edited in the WordPress widget editor: the import identity stays (widget_update_callback).
        $old = $this->widget('text', 3);
        $GLOBALS['wp_test_options']['widget_text'][3] = Widgets::widgetCustomClassesUpdate(['title' => 'Edited', 'text' => 'World'], ['title' => 'Edited', 'text' => 'World'], $old, null);
        self::assertSame($old[WidgetImporter::MARKER], $this->widget('text', 3)[WidgetImporter::MARKER]);

        $changed = $archive;
        $changed['sidebar-1'][0]['wordpress']['title'] = 'Changed in A';
        $report = (new WidgetImporter())->import($changed);

        self::assertSame([['sidebar-1', 'text-3', 'modified'], ['sidebar-1', 'particle_widget-1', 'unchanged']], self::actions($report));
        self::assertSame('Edited', $this->widget('text', 3)['title'], 'Kept as edited.');
        self::assertSame(['text-3', 'particle_widget-1'], $this->sidebar('sidebar-1'), 'Not duplicated.');
    }

    public function testDeletedWidgetsAreCreatedAgain(): void
    {
        $archive = $this->siteA();
        $this->siteB();
        (new WidgetImporter())->import($archive);

        // The imported text widget deleted; its number is used again by a widget of site B.
        unset($GLOBALS['wp_test_options']['widget_text'][3]);
        $GLOBALS['wp_test_options']['sidebars_widgets']['sidebar-1'] = ['particle_widget-1'];
        $GLOBALS['wp_test_options']['widget_text'][3] = ['title' => 'New on B', 'text' => 'x'];
        $GLOBALS['wp_test_options']['sidebars_widgets']['footer'][] = 'text-3';

        $report = (new WidgetImporter())->import($archive);

        self::assertSame([['sidebar-1', 'text-4', 'created'], ['sidebar-1', 'particle_widget-1', 'unchanged']], self::actions($report));
        self::assertSame(['title' => 'New on B', 'text' => 'x'], $this->widget('text', 3), 'The widget that reuses the number is not touched.');
        self::assertSame(['footer-text-9', 'text-3'], $this->sidebar('footer'));
        self::assertSame(['title' => 'Hello', 'text' => 'World'], $this->settings('text', 4));
        self::assertSame(['text-4', 'particle_widget-1'], $this->sidebar('sidebar-1'));
    }

    public function testAnArchiveOfTheSameInstallationNeverOverwritesItsWidgets(): void
    {
        $archive = $this->siteA();

        // Restored as exported: the widgets themselves, nothing added.
        $GLOBALS['wp_test_options']['sidebars_widgets']['sidebar-1'] = [];
        $GLOBALS['wp_test_options']['sidebars_widgets']['wp_inactive_widgets'] = ['text-2', 'particle_widget-3'];
        $report = (new WidgetImporter())->import($archive);
        self::assertSame([['sidebar-1', 'text-2', 'unchanged'], ['sidebar-1', 'particle_widget-3', 'unchanged']], self::actions($report));
        self::assertSame(['text-2', 'particle_widget-3'], $this->sidebar('sidebar-1'));
        self::assertSame([], $this->sidebar('wp_inactive_widgets'));

        // Changed since the export: a conflict, the widget is not overwritten.
        $GLOBALS['wp_test_options']['widget_text'][2]['title'] = 'Changed after the export';
        $report = (new WidgetImporter())->import($archive);
        self::assertSame([['sidebar-1', 'text-2', 'conflict'], ['sidebar-1', 'particle_widget-3', 'unchanged']], self::actions($report));
        self::assertSame(['title' => 'Changed after the export', 'text' => 'World'], $this->widget('text', 2));
        self::assertSame([2, '_multiwidget'], array_keys($GLOBALS['wp_test_options']['widget_text']), 'No copy.');
    }

    public function testImportAsCopies(): void
    {
        $archive = $this->siteA();
        $this->siteB();

        (new WidgetImporter(true))->import($archive);
        $report = (new WidgetImporter(true))->import($archive);

        self::assertSame([['sidebar-1', 'text-4', 'copied'], ['sidebar-1', 'particle_widget-2', 'copied']], self::actions($report));
        self::assertSame([2, 3, 4, '_multiwidget'], array_keys($GLOBALS['wp_test_options']['widget_text']), 'Every import adds the widgets.');
        self::assertSame(['title' => 'Hello', 'text' => 'World'], $this->widget('text', 4), 'Copies are independent widgets.');
        self::assertSame(['text-4', 'particle_widget-2'], $this->sidebar('sidebar-1'));
        self::assertSame(['text-2', 'text-3', 'particle_widget-1'], $this->sidebar('wp_inactive_widgets'));
    }

    public function testArchivesWithoutSourcesDuplicatesAndUnknownSidebars(): void
    {
        $this->siteB();
        // Exported before the widgets had sources: identified by their settings.
        $archive = [
            'sidebar-1' => [['type' => 'wordpress.text', 'wordpress' => ['title' => 'Old', 'text' => 'Archive']]],
            'gone' => [['type' => 'wordpress.text', 'wordpress' => ['title' => 'Sidebar', 'text' => 'Missing']]],
            'footer' => [
                ['type' => 'wordpress.text', 'wordpress' => ['title' => 'Twice', 'text' => 'x'], 'source' => ['site' => 'site-a', 'widget' => 'text-8']],
                ['type' => 'wordpress.text', 'wordpress' => ['title' => 'Twice', 'text' => 'x'], 'source' => ['site' => 'site-a', 'widget' => 'text-8']],
                ['type' => 'wordpress.unknown', 'wordpress' => []],
                'not a widget',
            ],
        ];

        $report = (new WidgetImporter())->import($archive);
        self::assertSame([
            ['sidebar-1', 'text-3', 'created'],
            ['wp_inactive_widgets', 'text-4', 'created'],
            ['footer', 'text-5', 'created'],
            ['footer', 'text-6', 'copied'],
        ], self::actions($report));
        self::assertSame(['text-5', 'text-6'], $this->sidebar('footer'));
        self::assertSame(['text-2', 'footer-text-9', 'text-4'], $this->sidebar('wp_inactive_widgets'), 'Widgets of sidebars the site does not have are inactive.');

        $report = (new WidgetImporter())->import($archive);
        self::assertSame(['unchanged', 'unchanged', 'unchanged', 'copied'], array_column($report, 'action'));
        self::assertSame([2, 3, 4, 5, 6, 7, '_multiwidget'], array_keys($GLOBALS['wp_test_options']['widget_text']));
    }

    public function testTheImportPageImportsAsCopiesOnRequest(): void
    {
        $this->outlineSite();
        $this->removeSitePath('positions');
        $GLOBALS['wp_test_options'] += $this->siteAOptions();
        $folder = $this->extract($this->exportArchive());
        $this->siteB();

        $result = (new Importer($folder))->all();
        self::assertSame(['created', 'created'], array_column($result['widgets'], 'action'));
        $result = (new Importer($folder))->all();
        self::assertSame(['unchanged', 'unchanged'], array_column($result['widgets'], 'action'));
        $result = (new Importer($folder, ['widget_copies' => true]))->all();
        self::assertSame(['copied', 'copied'], array_column($result['widgets'], 'action'));
        self::assertSame([2, 3, 4, '_multiwidget'], array_keys($GLOBALS['wp_test_options']['widget_text']));
    }

    public function testTheSiteIdIsCreatedOnce(): void
    {
        unset($GLOBALS['wp_test_options'][WidgetImporter::SITE_OPTION]);
        $id = WidgetImporter::siteId();
        self::assertMatchesRegularExpression('/^[0-9a-f-]{32,36}$/', $id);
        self::assertSame($id, WidgetImporter::siteId());
        self::assertSame($id, $GLOBALS['wp_test_options'][WidgetImporter::SITE_OPTION]);
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Site A and its export: [sidebar => [widget data]], as read from an archive.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function siteA(): array
    {
        $GLOBALS['wp_test_options'] = $this->siteAOptions();

        // Through the archive format (positions files), as the Import page reads them.
        $positions = (new \Genesis\Component\Outline\OutlineArchive())->positionsForExport(Widgets::export(false), ['sidebar-1' => 'Sidebar']);
        $result = [];
        foreach ($positions as $sidebar => $position) {
            $result[$sidebar] = array_values(Yaml::parse(Yaml::dump($position['items'], 10)));
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function siteAOptions(): array
    {
        return [
            WidgetImporter::SITE_OPTION => 'site-a',
            'widget_text' => [2 => ['title' => 'Hello', 'text' => 'World'], '_multiwidget' => 1],
            'widget_particle_widget' => [3 => self::LOGO, '_multiwidget' => 1],
            'sidebars_widgets' => ['wp_inactive_widgets' => [], 'sidebar-1' => ['text-2', 'particle_widget-3'], 'footer' => [], 'array_version' => 3],
        ];
    }

    private function siteB(): void
    {
        $GLOBALS['wp_test_options'] = [
            WidgetImporter::SITE_OPTION => 'site-b',
            'widget_text' => [2 => ['title' => 'Mine', 'text' => 'Site B'], '_multiwidget' => 1],
            'sidebars_widgets' => ['wp_inactive_widgets' => [], 'sidebar-1' => ['text-2'], 'footer' => ['footer-text-9'], 'array_version' => 3],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function widget(string $type, int $number): array
    {
        return $GLOBALS['wp_test_options']["widget_{$type}"][$number] ?? [];
    }

    /**
     * Widget settings without the import identity.
     *
     * @return array<string, mixed>
     */
    private function settings(string $type, int $number): array
    {
        $widget = $this->widget($type, $number);
        self::assertArrayHasKey(WidgetImporter::MARKER, $widget, "{$type}-{$number} records its import identity.");
        unset($widget[WidgetImporter::MARKER]);

        return $widget;
    }

    /**
     * @return list<string>
     */
    private function sidebar(string $name): array
    {
        return $GLOBALS['wp_test_options']['sidebars_widgets'][$name] ?? [];
    }

    /**
     * @param list<array{sidebar: string, widget: string, type: string, action: string}> $report
     * @return list<array{string, string, string}>
     */
    private static function actions(array $report): array
    {
        return array_map(static fn (array $item): array => [$item['sidebar'], $item['widget'], $item['action']], $report);
    }

    private function extract(string $zipFile): string
    {
        $folder = $this->site . '/cache/import-' . bin2hex(random_bytes(3));
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipFile));
        self::assertTrue($zip->extractTo($folder));
        $zip->close();

        return $folder;
    }
}
