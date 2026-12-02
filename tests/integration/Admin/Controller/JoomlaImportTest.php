<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Importer;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Genesis\Tests\Integration\Support\UploadedArchiveImport;
use Symfony\Component\Yaml\Yaml;

/**
 * The Joomla outline import (src/platforms/joomla/.../Framework/Importer.php) through the Import
 * page: every outline of the archive becomes a new template style of the theme with its
 * configuration in genesis-config://<style id>/, the base and system outlines replace their
 * configuration, layout and atom inheritance follows the new style ids, and assignments, menus,
 * positions and articles are not imported.
 *
 * The Joomla class replaces the shared Importer (same class name) and creates the styles with the
 * Joomla ThemeInstaller: fixtures/joomla-theme-installer.php replaces that one (template styles in
 * memory). Each test runs in its own PHP process, which loads them before anything loads the
 * shared classes.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class JoomlaImportTest extends IntegrationTestCase
{
    use OutlineSite;
    use RendersAdmin;

    protected function setUp(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('The zip extension is not available.');
        }

        require_once __DIR__ . '/fixtures/joomla-theme-installer.php';
        require_once GENESIS_ROOT . '/src/platforms/joomla/classes/Genesis/Framework/Importer.php';
        self::assertStringContainsString('platforms/joomla', str_replace('\\', '/', (string) (new \ReflectionClass(Importer::class))->getFileName()));

        parent::setUp();
        $this->bootTheme();
        $this->adminTheme();
    }

    public function testJoomlaArchivesBecomeNewTemplateStyles(): void
    {
        $this->siteFile('theme/config/default/old.yaml', "old: true\n");
        $this->siteFile('theme/config/7/index.yaml', "name: '7'\n");
        $GLOBALS['joomla_test_styles'][7] = (object) ['id' => 7, 'template' => 'test', 'title' => 'Test - Existing', 'home' => 1, 'params' => '{"configuration":"7","preset":"default"}'];
        $entries = $this->joomlaArchive();

        $html = $this->importPage($entries);

        self::assertStringContainsString('alert-success', $html);
        self::assertSame([7, 20, 21], array_keys($GLOBALS['joomla_test_styles']));
        self::assertEquals((object) ['id' => 7, 'template' => 'test', 'title' => 'Test - Existing', 'home' => 1, 'params' => '{"configuration":"7","preset":"default"}'], $GLOBALS['joomla_test_styles'][7], 'The existing styles stay.');
        self::assertSame('Test - Blog 100%', $GLOBALS['joomla_test_styles'][20]->title, 'Titles of outlines.yaml; a "%" is not a format.');
        self::assertSame(['configuration' => '20', 'preset' => 'default'], json_decode($GLOBALS['joomla_test_styles'][20]->params, true));
        self::assertSame(0, $GLOBALS['joomla_test_styles'][20]->home);
        self::assertSame('Test - Home Page', $GLOBALS['joomla_test_styles'][21]->title);
        self::assertSame(['configuration' => '21', 'preset' => 'home'], json_decode($GLOBALS['joomla_test_styles'][21]->params, true));
        self::assertSame(0, $GLOBALS['joomla_test_styles'][21]->home, 'An imported style never becomes the default style.');

        $config = $this->site . '/theme/config';
        // The base and system outlines replace their folders.
        self::assertFileDoesNotExist("{$config}/default/old.yaml");
        self::assertSame(['base' => ['background' => '#000000']], Yaml::parseFile("{$config}/default/styles.yaml"));
        self::assertSame(['name' => '_error'], Yaml::parseFile("{$config}/_error/index.yaml"));
        // The other outlines are the folders of the new styles.
        self::assertSame("name: '7'\n", file_get_contents("{$config}/7/index.yaml"), 'The configuration of the existing styles stays.');
        self::assertDirectoryDoesNotExist("{$config}/blog");
        self::assertDirectoryDoesNotExist("{$config}/home_page");
        self::assertSame($entries['outlines/blog/particles/logo.yaml'], file_get_contents("{$config}/20/particles/logo.yaml"), 'Files without inheritance are copied as they are.');
        self::assertSame($entries['outlines/blog/layout.yaml'], file_get_contents("{$config}/20/layout.yaml"));

        // Inheritance from the outlines of the archive is inheritance from their new styles.
        $layout = Yaml::parseFile("{$config}/21/layout.yaml");
        self::assertSame(['outline' => '20', 'include' => ['attributes', 'children']], $layout['structure']['header']['inherit']);
        self::assertSame(['outline' => 'default', 'include' => ['attributes']], $layout['structure']['footer']['inherit']);
        self::assertSame(['outline' => 'elsewhere'], $layout['structure']['aside']['inherit'], 'Outlines that are not in the archive stay.');
        $index = Yaml::parseFile("{$config}/21/index.yaml");
        self::assertSame('21', $index['name']);
        self::assertSame(['20' => ['header' => 'header'], 'default' => ['footer' => 'footer']], $index['inherit']);
        self::assertSame(
            ['atoms' => [['id' => 'jquery-1', 'type' => 'jquery', 'inherit' => ['outline' => '20', 'atom' => 'jquery-7']]]],
            Yaml::parseFile("{$config}/21/page/head.yaml")
        );

        // Joomla keeps the assignments in its menu items; menus, modules and articles stay too.
        self::assertFileDoesNotExist("{$config}/21/assignments.yaml");
        self::assertDirectoryDoesNotExist("{$config}/menu");
        self::assertStringEqualsFile($this->site . '/media/images/logo.png', static::png());
        self::assertDirectoryDoesNotExist($this->site . '/cache/import', 'The extracted archive is removed.');
    }

    public function testArchivesOfOtherPlatformsBecomeStylesWithoutAssignments(): void
    {
        $result = (new Importer($this->extracted([
            'export.yaml' => Yaml::dump(['genesis' => ['version' => '1', 'format' => 1], 'platform' => ['name' => 'grav']]),
            'outlines/outlines.yaml' => Yaml::dump(['default' => ['title' => 'Default', 'preset' => null], 'blog' => ['title' => 'Blog', 'preset' => '../evil']]),
            'outlines/default/styles.yaml' => "base: {}\n",
            'outlines/blog/index.yaml' => "name: blog\n",
            'outlines/blog/layout.yaml' => Yaml::dump(['version' => 2, 'preset' => ['name' => 'evil preset']]),
            'outlines/blog/assignments.yaml' => Yaml::dump(['page' => [['blog' => true]]]),
            'outlines/landing_page/layout.yaml' => Yaml::dump(['version' => 2, 'preset' => ['name' => 'landing']]),
            'menus/mainmenu.yaml' => Yaml::dump(['config' => ['settings' => ['title' => 'Main']]]),
            'positions/header.yaml' => Yaml::dump(['title' => 'Header', 'ordering' => ['logo']]),
        ])))->all();

        self::assertSame(
            ['platform' => 'grav', 'outlines' => ['default', '20', '21'], 'menus' => [], 'files' => 0, 'styles' => ['blog' => '20', 'landing_page' => '21']],
            $result
        );
        self::assertSame('Test - Blog', $GLOBALS['joomla_test_styles'][20]->title);
        self::assertSame(['configuration' => '20', 'preset' => 'default'], json_decode($GLOBALS['joomla_test_styles'][20]->params, true), 'Presets are names.');
        self::assertSame('Test - Landing Page', $GLOBALS['joomla_test_styles'][21]->title, 'Titles of the outline names.');
        self::assertSame(['configuration' => '21', 'preset' => 'landing'], json_decode($GLOBALS['joomla_test_styles'][21]->params, true), 'The preset of the layout.');
        self::assertSame(['name' => '20'], Yaml::parseFile($this->site . '/theme/config/20/index.yaml'));
        self::assertFileDoesNotExist($this->site . '/theme/config/20/assignments.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/menu');
        self::assertDirectoryDoesNotExist($this->site . '/positions');
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidArchives(): array
    {
        $manifest = Yaml::dump(['genesis' => ['version' => '1', 'format' => 1], 'platform' => ['name' => 'joomla']]);

        return [
            'no outlines' => [['export.yaml' => $manifest, 'menus/mainmenu.yaml' => "id: 1\n"], 'The export file has no outlines.'],
            'invalid outline file' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "name: blog\n", 'outlines/zzz/layout.yaml' => "a: [\n"], 'Invalid export file.'],
            'outline file not a map' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "name: blog\n", 'outlines/zzz/layout.yaml' => "just text\n"], 'Invalid export file.'],
            'invalid outline list' => [['export.yaml' => $manifest, 'outlines/outlines.yaml' => "blog: [\n", 'outlines/blog/index.yaml' => "name: blog\n"], 'Invalid export file.'],
            'invalid menu' => [['export.yaml' => $manifest, 'outlines/blog/index.yaml' => "name: blog\n", 'menus/mainmenu.yaml' => "a: [\n"], 'Invalid export file.'],
            'no manifest' => [['outlines/blog/index.yaml' => "name: blog\n"], 'Invalid export file.'],
        ];
    }

    /**
     * @dataProvider invalidArchives
     * @param array<string, string> $entries
     */
    public function testInvalidArchivesCreateNoStyleAndWriteNothing(array $entries, string $message): void
    {
        $this->siteFile('theme/config/default/styles.yaml', "base: {}\n");

        try {
            (new Importer($this->extracted($entries)))->all();
            self::fail('The archive is refused.');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame($message, $e->getMessage());
        }

        self::assertSame([], $GLOBALS['joomla_test_styles']);
        self::assertSame(['default'], array_values(array_diff((array) scandir($this->site . '/theme/config'), ['.', '..'])));
        self::assertSame("base: {}\n", file_get_contents($this->site . '/theme/config/default/styles.yaml'));
    }

    public function testAStyleThatIsNotStoredStopsTheImport(): void
    {
        $GLOBALS['joomla_test_style_fails'] = true;

        try {
            (new Importer($this->extracted([
                'export.yaml' => Yaml::dump(['genesis' => ['version' => '1'], 'platform' => ['name' => 'joomla']]),
                'outlines/blog/index.yaml' => "name: blog\n",
            ])))->all();
            self::fail('No style was created.');
        } catch (\RuntimeException $e) {
            self::assertSame(500, $e->getCode());
            self::assertSame('Unable to create the template style of an imported outline.', $e->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->site . '/theme/config/0');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/blog');
    }

    /**
     * The archive of the Joomla Exporter: outline names (from the style titles) in outlines.yaml,
     * inheritance between them by name, assignments, menus and articles.
     *
     * @return array<string, string>
     */
    private function joomlaArchive(): array
    {
        return [
            'export.yaml' => Yaml::dump(['genesis' => ['version' => '1.0', 'format' => 1], 'platform' => ['name' => 'joomla', 'version' => '5.3'], 'theme' => ['name' => 'test']]),
            'outlines/outlines.yaml' => Yaml::dump([
                'default' => ['title' => 'Default', 'preset' => 'default'],
                '_error' => ['title' => 'Error', 'preset' => 'default'],
                'blog' => ['id' => 9, 'title' => 'Blog 100%', 'preset' => 'default'],
                'home_page' => ['id' => 12, 'title' => 'Home Page', 'home' => true, 'preset' => 'home'],
            ]),
            'outlines/default/styles.yaml' => Yaml::dump(['base' => ['background' => '#000000']]),
            'outlines/_error/index.yaml' => Yaml::dump(['name' => '_error']),
            'outlines/blog/layout.yaml' => Yaml::dump(['version' => 2, 'preset' => ['name' => 'default'], 'structure' => ['header' => ['attributes' => ['boxed' => '']]]], 10, 2),
            'outlines/blog/particles/logo.yaml' => "# Kept as it is.\nimage: 'genesis-media://images/logo.png'\n",
            'outlines/blog/assignments.yaml' => Yaml::dump(['menu' => ['/blog' => 1]]),
            'outlines/home_page/index.yaml' => Yaml::dump(['name' => 'home_page', 'inherit' => ['blog' => ['header' => 'header'], 'default' => ['footer' => 'footer']]], 10, 2),
            'outlines/home_page/layout.yaml' => Yaml::dump(['version' => 2, 'preset' => ['name' => 'home'], 'structure' => [
                'header' => ['inherit' => ['outline' => 'blog', 'include' => ['attributes', 'children']]],
                'footer' => ['inherit' => ['outline' => 'default', 'include' => ['attributes']]],
                'aside' => ['inherit' => ['outline' => 'elsewhere']],
            ]], 10, 2),
            'outlines/home_page/page/head.yaml' => Yaml::dump(['atoms' => [['id' => 'jquery-1', 'type' => 'jquery', 'inherit' => ['outline' => 'blog', 'atom' => 'jquery-7']]]], 10, 2),
            'outlines/home_page/assignments.yaml' => Yaml::dump(['menu' => ['/home' => 1]]),
            'menus/mainmenu.yaml' => Yaml::dump(['id' => 1, 'title' => 'Main Menu', 'items' => ['home' => ['type' => 'joomla.component', 'title' => 'Home']]], 10, 2),
            'content/1-hello.yaml' => Yaml::dump(['title' => 'Hello', 'alias' => 'hello']),
            'files/genesis-media/images/logo.png' => static::png(),
            'joomla/mysql/custom.sql' => "DELETE FROM `#__menu`;\n",
        ];
    }

    /**
     * Uploads an archive to the Import page.
     *
     * @param array<string, string> $entries
     */
    private function importPage(array $entries): string
    {
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->zipFile($entries), 'error' => UPLOAD_ERR_OK]];
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('POST');

        return (string) (new UploadedArchiveImport($this->genesis))->execute('POST', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);
    }

    /**
     * An extracted archive.
     *
     * @param array<string, string> $entries
     */
    private function extracted(array $entries): string
    {
        foreach ($entries as $name => $contents) {
            $this->siteFile('cache/import/' . $name, $contents);
        }

        return $this->site . '/cache/import';
    }
}
