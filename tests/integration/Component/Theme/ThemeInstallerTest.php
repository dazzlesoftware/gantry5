<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Component\File\CompiledYamlFile;
use Genesis\Framework\Genesis;
use Genesis\Framework\ThemeInstaller;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Installing a theme's outlines (Genesis\Component\Theme\ThemeInstaller, used by the
 * platform installers on theme install and update): outlines come from the theme's
 * install folder (install/outlines.yaml, install/outlines/<outline>/) and are written to
 * custom/config/<outline> with the layout of their preset.
 *
 * The theme is a temporary theme in the site folder (theme/), never a repository theme:
 * the installer writes into the theme folder it installs.
 */
final class ThemeInstallerTest extends IntegrationTestCase
{
    private string $theme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->theme = $this->site . '/themes/test';
        foreach (['default', 'home'] as $preset) {
            $this->siteFile("themes/test/layouts/{$preset}.yaml", Yaml::dump([
                'version' => 3,
                'preset' => ['name' => $preset, 'title' => ucfirst($preset)],
                'layout' => [
                    '/header/' => [['logo-1111 3', 'position-1112 9']],
                    '/mainbar/' => [["custom-{$preset}"]],
                ],
            ], 5));
        }
        $this->siteFile('themes/test/install/outlines.yaml', Yaml::dump([
            'home' => ['title' => 'Home - Particles', 'preset' => 'home'],
            'about_us' => ['preset' => 'default'],
        ]));
        // Configuration shipped with the "home" outline and the base outline.
        $this->siteFile('themes/test/install/outlines/home/page/assets.yaml', "css:\n  - location: 'home.css'\n");
        $this->siteFile('themes/test/install/outlines/home/particles/logo.yaml', "text: Home Logo\n");
        $this->siteFile('themes/test/install/outlines/default/styles.yaml', "accent:\n  color-1: '#ff0000'\n");
        $this->siteFile('themes/test/install/templates/install.html.twig', "<h1>{{ name }}</h1><ul>{% for action in actions %}<li class=\"{{ action.action }}\">{{ action.text }}</li>{% endfor %}</ul>{{ extra }}");
    }

    public function testOutlinesAreListedFromTheInstallFile(): void
    {
        $installer = $this->installer();

        self::assertSame([
            'home' => ['title' => 'Home - Particles', 'preset' => 'home'],
            'about_us' => ['preset' => 'default'],
            'default' => [], '_body_only' => [], '_error' => [], '_offline' => [],
        ], $installer->getOutlines(), 'The theme outlines, then the system outlines.');
        self::assertSame(['about_us' => ['preset' => 'default'], '_error' => []], $installer->getOutlines(['_error', 'about_us', 'missing']));
        self::assertSame(['title' => 'Home - Particles', 'preset' => 'home'], $installer->getOutline('home'));
        self::assertFalse($installer->getOutline('missing'));
        self::assertFalse($installer->getOutline(''));
        self::assertFalse($installer->getOutline(null));

        // A list set by the platform installer replaces the file.
        $installer->setOutlines(['only' => []]);
        self::assertSame(['only' => []], $installer->getOutlines());
    }

    public function testWithoutInstallFileTheOutlineFoldersAreTheOutlines(): void
    {
        unlink($this->theme . '/install/outlines.yaml');

        $outlines = $this->installer()->getOutlines();
        self::assertSame(['default', 'home', '_body_only', '_error', '_offline'], array_keys($outlines), 'Folders (sorted by the file system), then system outlines.');
        self::assertSame([], $outlines['home']);

        // No install folder at all: only the system outlines.
        $this->removeFolder($this->theme . '/install');
        self::assertSame(['default', '_body_only', '_error', '_offline'], array_keys($this->installer()->getOutlines()));
    }

    public function testCreateOutlineCopiesItsConfigurationAndSavesTheLayoutOfItsPreset(): void
    {
        $installer = $this->installer();

        self::assertSame('home', $installer->createOutline('home', ['title' => 'Home - Particles', 'preset' => 'home']));

        $config = $this->theme . '/custom/config/home';
        self::assertSame("css:\n  - location: 'home.css'\n", file_get_contents($config . '/page/assets.yaml'), 'Configuration of the outline is copied.');
        self::assertSame("text: Home Logo\n", file_get_contents($config . '/particles/logo.yaml'));

        $layout = Yaml::parseFile($config . '/layout.yaml');
        self::assertSame('home', $layout['preset']['name'], 'Layout of the preset.');
        self::assertStringContainsString('custom-home', file_get_contents($config . '/layout.yaml'));
        $index = Yaml::parseFile($config . '/index.yaml');
        self::assertSame('home', $index['preset']['name']);

        self::assertSame([['action' => 'outline_created', 'text' => 'GENESIS_INSTALLER_ACTION_OUTLINE_CREATED']], $installer->actions, 'Reported to the administrator.');
        self::assertTrue($installer->initialized);

        // Installed outlines are never replaced (theme updates keep the user's changes).
        file_put_contents($config . '/page/assets.yaml', "css: []\n");
        $installer->createOutline('home', ['preset' => 'default']);
        self::assertSame("css: []\n", file_get_contents($config . '/page/assets.yaml'));
        self::assertSame('home', Yaml::parseFile($config . '/layout.yaml')['preset']['name']);
        self::assertCount(1, $installer->actions, 'Nothing created.');
    }

    public function testOutlinesWithoutInstalledConfigurationGetTheirPresetAndTitle(): void
    {
        $installer = $this->installer();

        // No install/outlines/about_us folder; the default preset; the title from the folder name.
        $installer->createOutline('about_us');

        $config = $this->theme . '/custom/config/about_us';
        self::assertSame('default', Yaml::parseFile($config . '/layout.yaml')['preset']['name']);
        self::assertSame(['layout.yaml', 'index.yaml'], array_values(array_diff(scandir($config, SCANDIR_SORT_DESCENDING), ['.', '..'])));
    }

    public function testAnOutlineNeedsAFolderName(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot create outline without folder name');

        $this->installer()->createOutline('');
    }

    public function testInstallDefaultsCreatesEveryOutline(): void
    {
        $installer = $this->installer();
        $installer->installDefaults();
        $installer->installSampleData();

        foreach (['home', 'about_us', 'default', '_body_only', '_error', '_offline'] as $outline) {
            self::assertFileExists($this->theme . "/custom/config/{$outline}/layout.yaml", $outline);
        }
        self::assertSame("accent:\n  color-1: '#ff0000'\n", file_get_contents($this->theme . '/custom/config/default/styles.yaml'));
        self::assertCount(6, $installer->actions);

        // The installer reports what it did with the theme's template.
        $html = $installer->render('install.html.twig', ['extra' => '<b>x</b>']);
        self::assertStringStartsWith('<h1>test</h1><ul>', $html, 'Theme name, translated.');
        self::assertSame(6, substr_count($html, '<li class="outline_created">'));
        self::assertStringEndsWith('&lt;b&gt;x&lt;/b&gt;', $html, 'Autoescaped.');
        self::assertSame('', $installer->render('missing.html.twig'), 'Errors are not shown to the administrator.');
    }

    public function testFinalizeCopiesTheSystemOutlinesOnly(): void
    {
        $installer = $this->installer();
        $installer->finalize();

        self::assertSame(['_body_only', '_error', '_offline', 'default'], $this->folders($this->theme . '/custom/config'));
        self::assertSame("accent:\n  color-1: '#ff0000'\n", file_get_contents($this->theme . '/custom/config/default/styles.yaml'));
        self::assertTrue($installer->initialized);
    }

    public function testInitializeClearsCompiledFilesAndRestartsGenesisForTheTheme(): void
    {
        $this->siteFile('themes/test/custom/css-compiled/genesis.css', 'old');
        $this->siteFile('themes/test/MD5SUM', 'x');
        $this->siteFile('cache/test/compiled/old.php', '<?php');
        $before = Genesis::instance();

        $installer = $this->installer();
        $installer->initialize();

        self::assertDirectoryDoesNotExist($this->theme . '/custom/css-compiled');
        self::assertFileDoesNotExist($this->theme . '/MD5SUM');
        self::assertFileDoesNotExist($this->site . '/cache/test/compiled/old.php', 'Theme cache cleared.');
        self::assertDirectoryExists($this->site . '/cache/test');

        $genesis = Genesis::instance();
        self::assertNotSame($before, $genesis, 'Genesis restarted.');
        self::assertSame('test', $genesis['theme.name']);
        $locator = $genesis['locator'];
        self::assertSame(
            str_replace('\\', '/', realpath($this->site . '/cache/test') . '/compiled/yaml'),
            str_replace('\\', '/', (string) CompiledYamlFile::$defaultCachePath),
            'Compiled YAML goes to the theme cache.'
        );
        self::assertSame(
            str_replace('\\', '/', realpath($this->theme . '/install/outlines.yaml')),
            str_replace('\\', '/', (string) realpath((string) $locator->findResource('genesis-theme://install/outlines.yaml')))
        );

        // Only once.
        file_put_contents($this->theme . '/MD5SUM', 'x');
        $installer->initialize();
        self::assertFileExists($this->theme . '/MD5SUM');
        self::assertSame($genesis, Genesis::instance());
    }

    public function testCompiledCssFileIsRemovedToo(): void
    {
        $this->siteFile('themes/test/custom/css-compiled', 'not a folder');
        $this->installer()->initialize();
        self::assertFileDoesNotExist($this->theme . '/custom/css-compiled');
    }

    public function testOutlineConfigurationThatCannotBeCreatedFails(): void
    {
        // A file where the configuration folder should be.
        $this->siteFile('themes/test/custom/config', 'not a folder');

        try {
            $this->installer()->createOutline('home');
            self::fail('The outline cannot be created.');
        } catch (\RuntimeException $e) {
            self::assertSame('Creating configuration for outline failed.', $e->getMessage());
            self::assertSame(500, $e->getCode());
            self::assertNotNull($e->getPrevious());
        }
    }

    public function testInitializeNeedsATheme(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Theme name has not been initialized.');

        (new SiteThemeInstaller($this->theme))->initialize();
    }

    public function testTheThemeInstallerScriptReplacesTheDefaults(): void
    {
        // install.php of the theme: <Name>InstallerScript.
        $path = $this->site . '/themes/scripted';
        rename($this->theme, $path);
        $this->siteFile('themes/scripted/genesis/theme.yaml', "details:\n  name: Scripted\n");
        $this->siteFile('themes/scripted/install.php', <<<'PHP'
<?php
class ScriptedInstallerScript
{
    public static array $calls = [];

    public function installDefaults($installer): void
    {
        self::$calls[] = 'defaults';
        $installer->createOutline('home', ['preset' => 'home']);
    }

    public function installSampleData($installer): void
    {
        self::$calls[] = 'sample';
    }
}
PHP);
        $installer = new SiteThemeInstaller($path, 'scripted');
        $installer->installDefaults();
        $installer->installSampleData();

        self::assertSame(['defaults', 'sample'], \ScriptedInstallerScript::$calls);
        self::assertSame(['home'], $this->folders($path . '/custom/config'), 'Only what the script created.');
        self::assertSame('home', Yaml::parseFile($path . '/custom/config/home/layout.yaml')['preset']['name']);
    }

    public function testTheFrameworkInstallerHasNoThemeFolder(): void
    {
        $installer = new ThemeInstaller('test');
        $installer->loadExtension(1);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Not Implemented');
        $installer->getPath();
    }

    // ---------------------------------------------------------------------------------

    private function installer(): SiteThemeInstaller
    {
        return new SiteThemeInstaller($this->theme, 'test');
    }

    /**
     * @return list<string>
     */
    private function folders(string $path): array
    {
        $folders = array_values(array_filter(scandir($path), static fn ($name) => $name !== '.' && $name !== '..' && is_dir("{$path}/{$name}")));
        sort($folders);

        return $folders;
    }

    private function removeFolder(string $path): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($path);
    }
}

/**
 * A platform installer for a theme folder of the temporary site (as the WordPress
 * installer returns get_theme_root() . '/' . name).
 */
final class SiteThemeInstaller extends ThemeInstaller
{
    public function __construct(private string $path, ?string $extension = null)
    {
        parent::__construct($extension);
    }

    public function getPath(): string
    {
        return $this->path;
    }
}
