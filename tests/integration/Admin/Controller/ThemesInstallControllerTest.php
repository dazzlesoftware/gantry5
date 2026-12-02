<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Platform;
use Genesis\Framework\ThemeInstaller;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The theme list ("themes", Html\Themes) and the sample data installation ("install",
 * Html\Install). The test platform uses the shared Framework\ThemeInstaller, whose getPath()
 * is not implemented (each CMS gives the theme folder): the installation runs the theme's
 * installer script and then fails when it copies the system outlines (finalize()). The e2e
 * suite (tests/e2e) covers the complete installation in each CMS.
 */
final class ThemesInstallControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const SCRIPT_THEME = 'genesisinstalltest';

    protected function setUp(): void
    {
        parent::setUp();
        $this->nextRequest();
    }

    public function testTheThemesPageListsTheInstalledThemes(): void
    {
        $this->siteFile('themes/second/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Second <Theme>', 'version' => '2.0.0', 'icon' => 'star']], 10));
        // Folders without genesis/theme.yaml are not themes.
        $this->siteFile('themes/other/readme.txt', 'Not a theme');
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'themes')->getContent();

        self::assertStringContainsString('Test <span class="theme-info">(v1.0.0 / test)</span>', $html);
        self::assertStringContainsString('Second &lt;Theme&gt; <span class="theme-info">(v2.0.0 / second)</span>', $html);
        self::assertStringContainsString('fa-star', $html);
        self::assertStringNotContainsString('/ other)', $html);
        self::assertStringNotContainsString('GENESIS_PLATFORM_NO_THEMES_INSTALLED', $html);
    }

    public function testTheInstallPageNeedsTheUpdatesPermission(): void
    {
        $this->denyUpdates();

        $this->assertAdminError(403, 'GET', 'install', [], 'html', 'Forbidden');
        self::assertSame([], InstallTestScript::$calls, 'Nothing was installed.');
    }

    public function testTheInstallPageRunsTheInstallerScriptOfTheTheme(): void
    {
        if (!class_exists(self::SCRIPT_THEME . 'InstallerScript', false)) {
            // A theme's installer script is a global class "<Theme>InstallerScript" (its install.php).
            class_alias(InstallTestScript::class, ucfirst(self::SCRIPT_THEME) . 'InstallerScript');
        }
        InstallTestScript::$calls = [];
        $this->genesis['theme.name'] = self::SCRIPT_THEME;

        // The shared installer has no theme folder: copying the system outlines fails.
        $this->assertAdminError(0, 'GET', 'install', [], 'html', 'Not Implemented');

        self::assertSame(['installDefaults', 'installSampleData'], array_keys(InstallTestScript::$calls));
        foreach (InstallTestScript::$calls as $installer) {
            self::assertInstanceOf(ThemeInstaller::class, $installer);
            self::assertTrue($installer->initialized);
        }
    }

    public function testTheInstallPageWithoutInstallerScriptNeedsTheThemeFolder(): void
    {
        // Without an installer script, the installer looks for the theme's install.php.
        $this->assertAdminError(0, 'GET', 'install', [], 'html', 'Not Implemented');
    }

    private function denyUpdates(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== 'updates.manage';
            }
        };
    }

    protected function tearDown(): void
    {
        InstallTestScript::$calls = [];

        parent::tearDown();
    }
}

/**
 * The installer script of a theme (themes ship it as install.php): records its calls.
 */
final class InstallTestScript
{
    /** @var array<string, ThemeInstaller> */
    public static array $calls = [];

    public function installDefaults(ThemeInstaller $installer): void
    {
        self::$calls[__FUNCTION__] = $installer;
    }

    public function installSampleData(ThemeInstaller $installer): void
    {
        self::$calls[__FUNCTION__] = $installer;
    }
}
