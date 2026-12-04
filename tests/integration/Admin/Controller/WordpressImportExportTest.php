<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Exporter;
use Genesis\Framework\Importer;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Genesis\Tests\Integration\Support\UploadedArchiveImport;
use Symfony\Component\Yaml\Yaml;

/**
 * The WordPress outline export and import (src/platforms/wordpress/.../Framework/Exporter.php and
 * Importer.php, ported from Gantry 5 acf718a85) through the Export and Import pages: outlines,
 * Genesis menu settings and the widgets of the sidebars.
 *
 * The WordPress classes replace the shared Exporter and Importer (same class names), and need the
 * WordPress functions (fixtures/wordpress-functions.php: options in memory): each test runs in
 * its own PHP process, which loads the WordPress classes before anything loads the shared ones.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class WordpressImportExportTest extends IntegrationTestCase
{
    use OutlineSite;
    use RendersAdmin;

    private const CLASSES = '/src/platforms/wordpress/classes/Genesis';

    protected function setUp(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        require_once __DIR__ . '/fixtures/wordpress-functions.php';
        require_once GENESIS_ROOT . self::CLASSES . '/WordPress/Widgets.php';
        require_once GENESIS_ROOT . self::CLASSES . '/WordPress/WidgetImporter.php';
        require_once GENESIS_ROOT . self::CLASSES . '/Framework/Exporter.php';
        require_once GENESIS_ROOT . self::CLASSES . '/Framework/Importer.php';
        self::assertStringContainsString('platforms/wordpress', str_replace('\\', '/', (string) (new \ReflectionClass(Importer::class))->getFileName()));

        parent::setUp();

        // Two widget types (a WordPress widget and the Genesis particle widget) and two sidebars.
        $GLOBALS['wp_widget_factory'] = (object) ['widgets' => [
            'WP_Widget_Text' => (object) ['id_base' => 'text', 'name' => 'Text', 'widget_options' => []],
            'Genesis_Particle_Widget' => (object) ['id_base' => 'particle_widget', 'name' => 'Particle', 'widget_options' => []],
        ]];
        $GLOBALS['wp_registered_widget_controls'] = [['id_base' => 'text'], ['id_base' => 'particle_widget']];
        $GLOBALS['wp_registered_sidebars'] = ['sidebar-1' => ['name' => 'Sidebar'], 'footer' => ['name' => 'Footer']];
        $GLOBALS['wp_test_options'] = [
            'widget_text' => [2 => ['title' => 'Hello', 'text' => 'World'], '_multiwidget' => 1],
            'widget_particle_widget' => [3 => ['type' => 'logo', 'particle' => ['image' => 'genesis-media://images/logo.png'], 'genesis_classes' => 'box'], '_multiwidget' => 1],
            'sidebars_widgets' => ['wp_inactive_widgets' => [], 'sidebar-1' => ['text-2', 'particle_widget-3'], 'footer' => []],
            'genesis_site_id' => 'site-a',
        ];

        $this->bootTheme();
        $this->adminTheme();
    }

    public function testExportAndImportRestoreTheOutlinesMenusAndWidgets(): void
    {
        $files = $this->outlineSite();
        // On WordPress, the positions are the sidebars: no genesis-positions:// files.
        $this->removeSitePath('positions');
        $archive = $this->exportArchive();
        $entries = self::zipEntries($archive);

        $manifest = Yaml::parse($entries['export.yaml']);
        self::assertSame(['name' => 'wordpress', 'version' => '6.8'], $manifest['platform']);
        self::assertSame(['title' => 'Sidebar', 'ordering' => ['01-wordpress-text', '02-genesis-particle']], Yaml::parse($entries['positions/sidebar-1.yaml']));
        self::assertSame(
            ['type' => 'wordpress.text', 'wordpress' => ['title' => 'Hello', 'text' => 'World'], 'source' => ['site' => 'site-a', 'widget' => 'text-2']],
            Yaml::parse($entries['positions/sidebar-1/01-wordpress-text.yaml'])
        );
        self::assertSame(
            ['type' => 'genesis.particle', 'particle' => ['type' => 'logo', 'particle' => ['image' => 'genesis-media://images/logo.png']], 'wordpress' => ['genesis_classes' => 'box'], 'source' => ['site' => 'site-a', 'widget' => 'particle_widget-3']],
            Yaml::parse($entries['positions/sidebar-1/02-genesis-particle.yaml'])
        );
        self::assertArrayNotHasKey('positions/footer.yaml', $entries, 'Sidebars without widgets.');
        self::assertSame(['config' => $files['theme/config/menu/mainmenu.yaml'], 'title' => 'Main Menu'], Yaml::parse($entries['menus/mainmenu.yaml']));
        self::assertArrayHasKey('outlines/blog/assignments.yaml', $entries);
        self::assertArrayHasKey('files/genesis-media/images/logo.png', $entries, 'Files that the widgets refer to.');

        // Changes after the export.
        $this->removeSitePath('theme/config/blog');
        $this->siteFile('theme/config/menu/mainmenu.yaml', Yaml::dump(['settings' => ['title' => 'Changed']]));
        $GLOBALS['wp_test_options']['widget_text'][5] = ['title' => 'New', 'text' => 'Widget'];
        $GLOBALS['wp_test_options']['widget_text'][7] = ['title' => 'Footer', 'text' => 'Widget'];
        $GLOBALS['wp_test_options']['sidebars_widgets']['sidebar-1'] = ['text-5'];
        $GLOBALS['wp_test_options']['sidebars_widgets']['footer'] = ['text-7'];
        $GLOBALS['wp_test_options']['sidebars_widgets']['wp_inactive_widgets'] = ['text-2'];
        $widgetsBefore = [$GLOBALS['wp_test_options']['widget_text'], $GLOBALS['wp_test_options']['widget_particle_widget']];

        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $archive, 'error' => UPLOAD_ERR_OK]];
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('POST');
        $html = (string) (new UploadedArchiveImport($this->genesis))->execute('POST', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);

        self::assertStringContainsString('alert-success', $html);
        self::assertSame(['genesis-layout-manager'], $GLOBALS['wp_test_referer_checks'], 'The WordPress nonce is checked.');
        foreach ($files as $path => $data) {
            if (str_starts_with($path, 'theme/config/')) {
                self::assertSame($data, Yaml::parseFile($this->site . '/' . $path), $path);
            }
        }

        $sidebars = $GLOBALS['wp_test_options']['sidebars_widgets'];
        self::assertSame(['text-5'], $sidebars['wp_inactive_widgets'], 'The other widgets of the imported sidebars become inactive.');
        self::assertSame(['text-7'], $sidebars['footer'], 'Sidebars that are not in the archive keep their widgets.');
        self::assertSame(['text-2', 'particle_widget-3'], $sidebars['sidebar-1'], 'The widgets of this site that the archive has are put back, not added again.');
        self::assertSame($widgetsBefore, [$GLOBALS['wp_test_options']['widget_text'], $GLOBALS['wp_test_options']['widget_particle_widget']], 'No widget was added or changed.');
        self::assertStringContainsString('data-genesis-import-widgets', $html);
        self::assertStringContainsString('<li data-action="unchanged">Widgets already up to date: 2</li>', $html);
    }

    public function testArchivesOfOtherPlatformsKeepTheWidgetsAndMenus(): void
    {
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->zipFile([
            'export.yaml' => "genesis:\n  version: 1\nplatform:\n  name: grav\n",
            'outlines/blog/index.yaml' => "name: blog\n",
            'outlines/blog/assignments.yaml' => "page: []\n",
            'menus/mainmenu.yaml' => "config:\n  settings: {}\n",
            'positions/sidebar-1.yaml' => "title: Sidebar\nordering: [a]\n",
            'positions/sidebar-1/a.yaml' => "type: wordpress.text\nwordpress: {title: X}\n",
        ]), 'error' => UPLOAD_ERR_OK]];
        $before = $GLOBALS['wp_test_options'];

        $result = (new Importer($this->extract($_FILES['file']['tmp_name'])))->all();

        self::assertSame(['platform' => 'grav', 'outlines' => ['blog'], 'menus' => [], 'files' => 0, 'widgets' => []], $result);
        self::assertSame($before, $GLOBALS['wp_test_options'], 'No widgets of another platform.');
        self::assertFileExists($this->site . '/theme/config/blog/index.yaml');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/menu');
    }

    public function testOnlyAdministratorsExportAndImport(): void
    {
        $GLOBALS['wp_test_admin'] = false;

        foreach ([static fn () => (new Exporter())->all(), static fn () => (new Importer(__DIR__))->all()] as $i => $call) {
            try {
                $call();
                self::fail("Call {$i} without manage_options.");
            } catch (\RuntimeException $e) {
                self::assertSame(403, $e->getCode());
            }
        }
    }

    public function testAMissingArchiveFolderIsRefused(): void
    {
        $this->expectExceptionCode(400);

        (new Importer(null))->all();
    }

    private function extract(string $zipFile): string
    {
        $folder = $this->site . '/cache/import';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipFile));
        self::assertTrue($zip->extractTo($folder));
        $zip->close();

        return $folder;
    }
}
