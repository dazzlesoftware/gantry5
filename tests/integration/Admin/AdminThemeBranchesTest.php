<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Theme as AdminTheme;
use Genesis\Admin\ThemeList;
use Genesis\Component\Admin\ModuleEditorAccess;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The administration theme (Admin\Theme: admin streams, cache folder, Twig template paths),
 * the list of installed themes (Admin\ThemeList) and the views a restricted module editor
 * may reach (Component\Admin\ModuleEditorAccess).
 */
final class AdminThemeBranchesTest extends IntegrationTestCase
{
    public function testAThemeGivenAsAStreamIsUsedAsIs(): void
    {
        $this->bootTheme();
        $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/common']);

        $theme = new AdminTheme('genesis-engine://admin');

        $prefixes = $this->genesis['platform']->get('streams.genesis-admin.prefixes');
        self::assertContains('genesis-engine://admin', $prefixes[''], 'The stream path is not made relative.');
        self::assertContains('genesis-engine://admin/common', $prefixes['']);
        self::assertSame('admin', $theme->name);
    }

    public function testCacheFolderAndTwigPaths(): void
    {
        $this->bootTheme();
        $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/common']);
        $theme = new AdminTheme(GENESIS_ROOT . '/tests/integration/Support/admin');

        $cache = new \ReflectionMethod($theme, 'getCachePath');
        $root = str_replace('\\', '/', $this->genesis['platform']->getCachePath());
        self::assertSame($root . '/admin', str_replace('\\', '/', $cache->invoke($theme)));
        self::assertSame($root . '/admin/twig', str_replace('\\', '/', $cache->invoke($theme, 'twig')));

        $paths = new \ReflectionMethod($theme, 'setTwigLoaderPaths');
        self::assertNull($paths->invoke($theme, new ArrayLoader()), 'Only filesystem loaders get paths.');

        $loader = $paths->invoke($theme, new FilesystemLoader());
        self::assertInstanceOf(FilesystemLoader::class, $loader);
        self::assertNotEmpty($loader->getPaths('genesis-admin'));
    }

    public function testBrokenThemesAreLeftOutOfTheThemeList(): void
    {
        $this->siteFile('themes/broken/genesis/theme.yaml', "details: [unclosed\n");
        $this->siteFile('themes/nodetails/readme.txt', 'Not a theme.');
        $this->bootTheme();
        (new \ReflectionProperty(ThemeList::class, 'items'))->setValue(null, null);

        self::assertNotNull(ThemeList::getTheme('test'), 'The list is loaded on first use.');
        self::assertNull(ThemeList::getTheme('broken'));
        self::assertNull(ThemeList::getTheme('nodetails'));
        self::assertSame(['test'], array_keys(ThemeList::getThemes()));

        // The theme file that failed to parse is still open (locked compiled file): release it
        // so that the temporary site can be removed on Windows.
        \Genesis\Component\File\CompiledYamlFile::instance($this->genesis['locator']->findResource('genesis-themes://broken/genesis/theme.yaml'))->free();
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function moduleEditorRequests(): array
    {
        return [
            'particle form' => ['particle/logo', 'json', 'GET', true],
            'particle render' => ['particle/logo', 'json', 'post', true],
            'particle validate' => ['particle/logo/validate', 'json', 'POST', true],
            'particle other action' => ['particle/logo/save', 'json', 'POST', false],
            'particle delete' => ['particle/logo', 'json', 'DELETE', false],
            'html' => ['particle/logo', 'html', 'GET', false],
            'backslash' => ['filepicker\\x', 'json', 'GET', false],
            'nul byte' => ["filepicker\0", 'json', 'GET', false],
            'empty' => ['/', 'json', 'GET', false],
            'dot dot' => ['filepicker/../menu', 'json', 'GET', false],
            'encoded dot dot' => ['filepicker/%2e%2e/menu', 'json', 'GET', false],
            'other view' => ['menu', 'json', 'GET', false],
            'icons' => ['icons', 'JSON', 'GET', true],
            'filepicker upload' => ['filepicker/upload/x', 'json', 'POST', true],
            'filepicker delete' => ['filepicker/x', 'json', 'DELETE', false],
        ];
    }

    /**
     * @dataProvider moduleEditorRequests
     */
    public function testModuleEditorAccess(string $view, string $format, string $method, bool $allowed): void
    {
        self::assertSame($allowed, ModuleEditorAccess::isAllowed($view, $format, $method));
    }
}
