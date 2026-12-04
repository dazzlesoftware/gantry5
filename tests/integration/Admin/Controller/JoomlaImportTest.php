<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Importer;
use Genesis\Framework\Platform;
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
 * configuration, layout and atom inheritance follows the new style ids. Positions and articles
 * are not imported; the menus, the assignments and the SQL of the archive only with the options of
 * the Import page (menus, assignments, sql: MenuImport, AssignmentImport, SqlImportValidator).
 *
 * The Joomla class replaces the shared Importer (same class name) and creates the styles with the
 * Joomla ThemeInstaller: fixtures/joomla-theme-installer.php replaces that one (template styles in
 * memory), fixtures/joomla-import-stores.php the Joomla MenuStore (site menus in memory) and
 * SqlRunner (records the statements). Each test runs in its own PHP process, which loads them before anything loads the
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
        require_once __DIR__ . '/fixtures/joomla-import-stores.php';
        require_once GENESIS_ROOT . '/src/platforms/joomla/classes/Genesis/Framework/Importer.php';
        self::assertStringContainsString('platforms/joomla', str_replace('\\', '/', (string) (new \ReflectionClass(Importer::class))->getFileName()));

        parent::setUp();
        $this->bootTheme();
        $this->adminTheme();
    }

    /**
     * Regression: Joomla exports the titles of the styles ("Argon - Blog"); the new style got the theme
     * name before it again ("tpl_argon - Argon - Blog").
     */
    public function testTheThemeNameIsNotRepeatedInTheTitlesOfNewStyles(): void
    {
        $entries = $this->joomlaArchive();
        $entries['export.yaml'] = Yaml::dump(['genesis' => ['version' => '1.0', 'format' => 1], 'platform' => ['name' => 'joomla', 'version' => '5.3'], 'theme' => ['name' => 'test', 'title' => 'Argon']]);
        $entries['outlines/outlines.yaml'] = Yaml::dump([
            'default' => ['title' => 'Default', 'preset' => 'default'],
            'blog' => ['id' => 9, 'title' => 'Argon - Blog', 'preset' => 'default'],
            'home_page' => ['id' => 12, 'title' => 'Argonaut - Home', 'preset' => 'home'],
        ]);

        $this->importPage($entries);

        self::assertSame('Test - Blog', $GLOBALS['joomla_test_styles'][20]->title);
        self::assertSame('Test - Argonaut - Home', $GLOBALS['joomla_test_styles'][21]->title, 'Only the theme name followed by " - " is removed.');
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
            'outlines/blog/layout.yaml' => Yaml::dump(['version' => 3, 'preset' => ['name' => 'evil preset'], 'layout' => []]),
            'outlines/blog/assignments.yaml' => Yaml::dump(['page' => [['blog' => true]]]),
            'outlines/landing_page/layout.yaml' => Yaml::dump(['version' => 3, 'preset' => ['name' => 'landing'], 'layout' => []]),
            'menus/mainmenu.yaml' => Yaml::dump(['config' => ['settings' => ['title' => 'Main']]]),
            'positions/header.yaml' => Yaml::dump(['title' => 'Header', 'ordering' => ['logo']]),
        ])))->all();

        self::assertSame(
            ['platform' => 'grav', 'outlines' => ['default', '20', '21'], 'menus' => [], 'files' => 0, 'styles' => ['blog' => '20', 'landing_page' => '21'], 'messages' => []],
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
     * The Joomla options of the Import page: menus, assignments and SQL.
     */
    private function joomlaOptions(): void
    {
        Platform::$testFeatures = ['outline_import_menus' => true, 'outline_import_assignments' => true, 'outline_import_sql' => true];
    }

    public function testTheImportPageOffersTheJoomlaOptionsThatTheUserMayUse(): void
    {
        $this->joomlaOptions();
        Platform::$deniedActions = ['import.sql'];
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('GET');

        $html = (string) (new UploadedArchiveImport($this->genesis))->execute('GET', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);

        self::assertMatchesRegularExpression('#<input type="checkbox" id="genesis-import-menus" name="menus" value="1"[^>]*data-genesis-import-menus>#', $html, 'Menus: off by default.');
        self::assertMatchesRegularExpression('#<input type="checkbox" id="genesis-import-assignments" name="assignments" value="1"[^>]*data-genesis-import-assignments>#', $html, 'Assignments: off by default.');
        self::assertStringNotContainsString('name="sql"', $html, 'Only Super Users may run the SQL of an archive.');

        Platform::$deniedActions = [];
        $html = (string) (new UploadedArchiveImport($this->genesis))->execute('GET', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);
        self::assertMatchesRegularExpression('#<input type="checkbox" id="genesis-import-sql" name="sql" value="1"[^>]*data-genesis-import-sql>#', $html, 'SQL: off by default.');
    }

    public function testMenusAndAssignmentsAreImportedAndReported(): void
    {
        $this->joomlaOptions();
        $site = $GLOBALS['joomla_test_menus'];
        // The site has a Main Menu with its own home page (id 101, as in the archive).
        $site->addItem(101, 'mainmenu', 1, 'home', ['title' => 'Site home']);

        $html = $this->importPage($this->joomlaArchiveWithMenus(), ['menus' => '1', 'assignments' => '1']);

        self::assertStringContainsString('alert-success', $html);
        self::assertSame([20, 21], array_keys($GLOBALS['joomla_test_styles']));
        // Home was matched (same menu and path), Blog and Archive created with new ids.
        self::assertSame([101, 102, 103], array_keys($site->items));
        self::assertSame('Site home', $site->items[101]['title']);
        self::assertSame(['blog', 'blog/archive'], [$site->items[102]['path'], $site->items[103]['path']]);
        // Blog (style 20) has the new Blog and Archive, Home Page (style 21) the site's home.
        self::assertSame([101 => 21, 102 => 20, 103 => 20], array_map(static fn (array $item): int => $item['template_style_id'], $site->items));
        self::assertSame(1, $site->cacheCleaned);

        self::assertStringContainsString('data-genesis-import-report', $html);
        self::assertStringContainsString('Menus: 2 menu item(s) created, 1 already on the site, 0 not imported.', $html);
        self::assertStringContainsString('Assignments: 3 menu item(s) assigned, 1 not found on this site.', $html);
        self::assertMatchesRegularExpression('#<li class="alert alert-warning" data-genesis-import-message="warning">Assignment of menu item landing/promo was not imported: the site has no such menu item.</li>#', $html);
        self::assertSame([], $GLOBALS['joomla_test_sql'], 'The SQL runs only when asked.');
    }

    public function testRepeatedImportsDoNotDuplicateMenus(): void
    {
        $this->joomlaOptions();
        $site = $GLOBALS['joomla_test_menus'];

        $this->importPage($this->joomlaArchiveWithMenus(), ['menus' => '1', 'assignments' => '1']);
        $items = array_map(static fn (array $item): array => array_diff_key($item, ['template_style_id' => 0]), $site->items);
        $html = $this->importPage($this->joomlaArchiveWithMenus(), ['menus' => '1', 'assignments' => '1']);

        self::assertSame($items, array_map(static fn (array $item): array => array_diff_key($item, ['template_style_id' => 0]), $site->items), 'The second import creates no menu item.');
        self::assertSame(['mainmenu'], array_keys($site->menus));
        self::assertStringContainsString('Menus: 0 menu item(s) created, 3 already on the site, 0 not imported.', $html);
        // Each import creates new styles; the items are assigned to the newest ones.
        self::assertSame([20, 21, 22, 23], array_keys($GLOBALS['joomla_test_styles']));
        self::assertSame([101 => 23, 102 => 22, 103 => 22], array_map(static fn (array $item): int => $item['template_style_id'], $site->items));
    }

    public function testAssignmentsToMenuItemsThatTheSiteDoesNotHaveAreReported(): void
    {
        $this->joomlaOptions();
        $site = $GLOBALS['joomla_test_menus'];
        $site->addItem(40, 'mainmenu', 1, 'blog');

        // The menus are not imported: only Blog is on the site.
        $html = $this->importPage($this->joomlaArchiveWithMenus(), ['assignments' => '1']);

        self::assertStringContainsString('alert-success', $html);
        self::assertSame([40 => 20], array_map(static fn (array $item): int => $item['template_style_id'], $site->items));
        self::assertSame(['mainmenu'], array_keys($site->menus));
        self::assertStringContainsString('Assignments: 1 menu item(s) assigned, 3 not found on this site.', $html);
        self::assertStringContainsString('Assignment of menu item mainmenu/blog/archive was not imported: the site has no such menu item.', $html);
    }

    public function testOptionsThatThePlatformDoesNotHaveAreIgnored(): void
    {
        $html = $this->importPage($this->joomlaArchiveWithMenus(), ['menus' => '1', 'assignments' => '1', 'sql' => '1']);

        self::assertStringContainsString('alert-success', $html);
        self::assertSame([], $GLOBALS['joomla_test_menus']->items);
        self::assertSame([], $GLOBALS['joomla_test_sql']);
        self::assertStringNotContainsString('data-genesis-import-report', $html);
    }

    public function testArchivesOfOtherPlatformsHaveNoJoomlaMenus(): void
    {
        $this->joomlaOptions();
        $entries = $this->joomlaArchiveWithMenus();
        $entries['export.yaml'] = Yaml::dump(['genesis' => ['version' => '1.0'], 'platform' => ['name' => 'wordpress']]);

        $html = $this->importPage($entries, ['menus' => '1', 'assignments' => '1']);

        self::assertSame([], $GLOBALS['joomla_test_menus']->items);
        self::assertStringContainsString('Menus: the export file has no Joomla menus.', $html);
        self::assertStringNotContainsString('Assignments:', $html);
    }

    public function testTheSqlRunsWhenASuperUserAsksForIt(): void
    {
        $this->joomlaOptions();

        $html = $this->importPage($this->joomlaArchiveWithMenus(), ['sql' => '1']);

        self::assertCount(1, $GLOBALS['joomla_test_sql']);
        self::assertSame([
            ['type' => 'INSERT', 'table' => 'content', 'ignore' => false, 'columns' => ['title', 'alias', 'state'], 'rows' => [['Hello', 'hello', 1]], 'set' => [], 'where' => [], 'line' => 2],
            ['type' => 'UPDATE', 'table' => 'menu', 'ignore' => false, 'columns' => [], 'rows' => [], 'set' => ['published' => 1], 'where' => ['id' => 102], 'line' => 3],
        ], $GLOBALS['joomla_test_sql'][0]);
        self::assertStringContainsString('SQL: 2 statement(s) run, 2 row(s) changed.', $html);
        self::assertSame([20, 21], array_keys($GLOBALS['joomla_test_styles']), 'The outlines are imported too.');
    }

    public function testADatabaseErrorOfTheSqlIsReported(): void
    {
        $this->joomlaOptions();
        $GLOBALS['joomla_test_sql_error'] = 'Line 2: the database refused the statement, nothing was changed (Duplicate entry).';

        $html = $this->importPage($this->joomlaArchiveWithMenus(), ['sql' => '1']);

        self::assertMatchesRegularExpression('#data-genesis-import-message="warning">SQL: Line 2: the database refused the statement, nothing was changed \(Duplicate entry\).</li>#', $html);
    }

    public function testRefusedSqlRefusesTheArchiveBeforeAnythingIsWritten(): void
    {
        $this->joomlaOptions();
        $this->siteFile('theme/config/default/styles.yaml', "base: {}\n");
        $entries = $this->joomlaArchiveWithMenus();
        $entries['joomla/mysql/custom.sql'] = "INSERT INTO `#__content` (`title`) VALUES ('a');\nDROP TABLE `#__users`;\nINSERT INTO `#__users` (`id`) VALUES (1);\n";

        try {
            $this->importPage($entries, ['menus' => '1', 'assignments' => '1', 'sql' => '1']);
            self::fail('The archive is refused.');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('The SQL of the export file was refused, nothing was imported. Line 2: only INSERT and UPDATE statements are allowed (found DROP). Line 3: the table #__users is not allowed.', $e->getMessage());
        }

        self::assertSame([], $GLOBALS['joomla_test_styles']);
        self::assertSame([], $GLOBALS['joomla_test_menus']->items);
        self::assertSame([], $GLOBALS['joomla_test_sql']);
        self::assertSame("base: {}\n", file_get_contents($this->site . '/theme/config/default/styles.yaml'));
    }

    /**
     * The site checks of the SQL (columns, parents of menu items and categories, field contexts:
     * SqlRunner::check()) run before a style is created or a file written.
     */
    public function testSqlThatDoesNotFitTheSiteRefusesTheArchiveBeforeAnythingIsWritten(): void
    {
        $this->joomlaOptions();
        $this->siteFile('theme/config/default/styles.yaml', "base: {}
");
        $GLOBALS['joomla_test_sql_check_error'] = 'Line 3: #__menu has no item 999 (parent_id).';

        try {
            $this->importPage($this->joomlaArchiveWithMenus(), ['menus' => '1', 'assignments' => '1', 'sql' => '1']);
            self::fail('The archive is refused.');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('The SQL of the export file was refused, nothing was imported. Line 3: #__menu has no item 999 (parent_id).', $e->getMessage());
        }

        self::assertSame([], $GLOBALS['joomla_test_styles']);
        self::assertSame([], $GLOBALS['joomla_test_menus']->items);
        self::assertSame([], $GLOBALS['joomla_test_sql']);
        self::assertSame("base: {}
", file_get_contents($this->site . '/theme/config/default/styles.yaml'));
    }

    public function testOnlySuperUsersMayRunTheSql(): void
    {
        $this->joomlaOptions();
        Platform::$deniedActions = ['import.sql'];

        try {
            $this->importPage($this->joomlaArchiveWithMenus(), ['menus' => '1', 'sql' => '1']);
            self::fail('The import is refused.');
        } catch (\RuntimeException $e) {
            self::assertSame(403, $e->getCode());
        }

        self::assertSame([], $GLOBALS['joomla_test_styles']);
        self::assertSame([], $GLOBALS['joomla_test_menus']->items);
        self::assertSame([], $GLOBALS['joomla_test_sql']);
    }

    public function testInvalidJoomlaMenusRefuseTheArchive(): void
    {
        $this->joomlaOptions();
        $entries = $this->joomlaArchiveWithMenus();
        $entries['joomla/menus.yaml'] = Yaml::dump(['menus' => ['mainmenu' => ['title' => 'Main']], 'items' => [['id' => 1, 'menutype' => 'mainmenu', 'alias' => 'x', 'type' => 'php']]]);

        try {
            $this->importPage($entries, ['menus' => '1']);
            self::fail('The archive is refused.');
        } catch (\RuntimeException $e) {
            self::assertSame([400, 'Invalid export file.'], [$e->getCode(), $e->getMessage()]);
        }

        self::assertSame([], $GLOBALS['joomla_test_styles']);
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
            'outlines/blog/layout.yaml' => Yaml::dump(['version' => 3, 'preset' => ['name' => 'default'], 'layout' => ['/header/' => []], 'structure' => ['header' => ['attributes' => ['boxed' => '']]]], 10, 2),
            'outlines/blog/particles/logo.yaml' => "# Kept as it is.\nimage: 'genesis-media://images/logo.png'\n",
            'outlines/blog/assignments.yaml' => Yaml::dump(['menu' => ['/blog' => 1]]),
            'outlines/home_page/index.yaml' => Yaml::dump(['name' => 'home_page', 'inherit' => ['blog' => ['header' => 'header'], 'default' => ['footer' => 'footer']]], 10, 2),
            'outlines/home_page/layout.yaml' => Yaml::dump(['version' => 3, 'preset' => ['name' => 'home'], 'layout' => ['/header/' => [], '/footer/' => [], '/aside/' => []], 'structure' => [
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
     * The archive of the Joomla Exporter of this version: the menus (joomla/menus.yaml) and the
     * assignments by menu, path and language; SQL that the import accepts.
     *
     * @return array<string, string>
     */
    private function joomlaArchiveWithMenus(): array
    {
        return [
            'outlines/blog/assignments.yaml' => Yaml::dump(['menu' => [
                ['id' => 102, 'menutype' => 'mainmenu', 'path' => 'blog', 'alias' => 'blog', 'language' => '*', 'link' => 'index.php?option=com_content&view=category&layout=blog&id=8', 'title' => 'Blog'],
                ['id' => 105, 'menutype' => 'mainmenu', 'path' => 'blog/archive', 'alias' => 'archive', 'language' => '*', 'link' => 'index.php?option=com_content&view=archive', 'title' => 'Archive'],
            ]], 10, 2),
            'outlines/home_page/assignments.yaml' => Yaml::dump(['menu' => [
                ['id' => 101, 'menutype' => 'mainmenu', 'path' => 'home', 'alias' => 'home', 'language' => '*', 'link' => 'index.php?option=com_content&view=featured', 'title' => 'Home'],
                ['id' => 120, 'menutype' => 'landing', 'path' => 'promo', 'alias' => 'promo', 'language' => '*', 'link' => 'index.php?option=com_content&view=article&id=3', 'title' => 'Promo'],
            ]], 10, 2),
            'joomla/menus.yaml' => Yaml::dump([
                'menus' => ['mainmenu' => ['title' => 'Main Menu', 'description' => '']],
                'items' => [
                    ['id' => 101, 'menutype' => 'mainmenu', 'parent' => 0, 'title' => 'Home', 'alias' => 'home', 'path' => 'home', 'type' => 'component', 'link' => 'index.php?option=com_content&view=featured', 'component' => 'com_content', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 1, 'img' => '', 'note' => '', 'params' => []],
                    ['id' => 102, 'menutype' => 'mainmenu', 'parent' => 0, 'title' => 'Blog', 'alias' => 'blog', 'path' => 'blog', 'type' => 'component', 'link' => 'index.php?option=com_content&view=category&layout=blog&id=8', 'component' => 'com_content', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []],
                    ['id' => 105, 'menutype' => 'mainmenu', 'parent' => 102, 'title' => 'Archive', 'alias' => 'archive', 'path' => 'blog/archive', 'type' => 'component', 'link' => 'index.php?option=com_content&view=archive', 'component' => 'com_content', 'language' => '*', 'published' => 1, 'access' => 1, 'browserNav' => 0, 'home' => 0, 'img' => '', 'note' => '', 'params' => []],
                ],
            ], 10, 2),
            'joomla/mysql/custom.sql' => "# Demo content\nINSERT INTO `#__content` (`title`, `alias`, `state`) VALUES ('Hello', 'hello', 1);\nUPDATE `#__menu` SET `published` = 1 WHERE `id` = 102;\n",
        ] + $this->joomlaArchive();
    }

    /**
     * Uploads an archive to the Import page.
     *
     * @param array<string, string> $entries
     * @param array<string, string> $post options of the form
     */
    private function importPage(array $entries, array $post = []): string
    {
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->zipFile($entries), 'error' => UPLOAD_ERR_OK]];
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('POST', [], $post);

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
