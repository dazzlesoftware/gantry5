<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Component\Config\Config;
use Genesis\Framework\Base\Platform as BasePlatform;
use Genesis\Framework\Genesis;
use Genesis\Framework\Page;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The shared framework classes: the Genesis container (instance, locking values, admin
 * routes, the wrapper, Unicode-safe path helpers, compatibility checks, deprecated
 * services), the platform base class (paths, features, versions, dependencies, text
 * helpers) and the page (doctype, preset class, HTML and body attributes).
 *
 * Separate processes: the tests define GENESIS_DEBUG (or GENESIS_ADMIN_PATH, or reset the
 * container instance), which would leak into the other tests of the run.
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class GenesisBranchesTest extends IntegrationTestCase
{
    /**
     * instance() returns the current container, and creates one when there is none.
     */
    public function testInstance(): void
    {
        self::assertSame($this->genesis, Genesis::instance());

        // GENESIS_DEBUG is set once per request (ResponseTest sets it the same way).
        if (!defined('GENESIS_DEBUG')) {
            define('GENESIS_DEBUG', true);
        }
        (new \ReflectionProperty(\Genesis\Framework\Base\Genesis::class, 'instance'))->setValue(null, null);
        $created = Genesis::instance();
        self::assertInstanceOf(Genesis::class, $created);
        self::assertNotSame($this->genesis, $created);
        self::assertSame($created, Genesis::instance());
        $this->genesis = $created;
    }

    /**
     * lock(): the value cannot be replaced afterwards; services that are already in use are
     * returned as they are.
     */
    public function testLock(): void
    {
        $this->genesis['configuration'] = 'home';
        self::assertSame('home', $this->genesis->lock('configuration'));
        try {
            $this->genesis['configuration'] = 'other';
            self::fail('A locked value cannot be replaced.');
        } catch (\RuntimeException $e) {
            self::assertSame('home', $this->genesis['configuration']);
        }

        $global = $this->genesis['global'];
        self::assertSame($global, $this->genesis->lock('global'), 'A service in use (already frozen).');
    }

    /**
     * route(): admin URLs from the platform routes, encoded; no route: the base URL.
     */
    public function testRoute(): void
    {
        $this->genesis['base_url'] = 'admin/index.php?option=com_genesis';
        $this->genesis['routes'] = ['1' => '&view=%s&theme=test', 'themes' => '&view=themes', 'none' => ''];

        self::assertSame('/admin/index.php?option=com_genesis&view=configurations/default/layout&theme=test', $this->genesis->route('configurations/default', 'layout'));
        self::assertSame('/admin/index.php?option=com_genesis&view=a%20b/%C3%A9&theme=test', $this->genesis->route('a b', '', 'é'), 'Encoded; empty parts are dropped.');
        self::assertSame('/admin/index.php?option=com_genesis&view=themes', $this->genesis->route('themes'));
        self::assertSame('admin/index.php?option=com_genesis', $this->genesis->route('none'), 'An empty route: the base URL.');
    }

    /**
     * Container helpers: admin, wrapper, debug, document shortcuts, authorization, events.
     */
    public function testContainerHelpers(): void
    {
        self::assertSame(defined('GENESIS_ADMIN_PATH') || defined('GENESISADMIN_PATH'), $this->genesis->admin());

        self::assertNull($this->genesis->wrapper());
        $wrapper = new \stdClass();
        self::assertSame($wrapper, $this->genesis->wrapper($wrapper));
        self::assertSame($wrapper, $this->genesis->wrapper(), 'Kept.');

        self::assertTrue($this->genesis->debug());
        self::assertSame('', $this->genesis->siteUrl());
        self::assertTrue($this->genesis->authorize('outline.edit'));
        $fired = [];
        $this->genesis['events']->addListener('test.event', static function (\Genesis\Component\Event\Event $event) use (&$fired): void {
            $fired[] = $event;
        });
        $event = $this->genesis->fireEvent('test.event');
        self::assertSame([$event], $fired, 'A new event is dispatched to the listeners.');
    }

    /**
     * The deprecated "configurations" service: the outlines, a copy on every use.
     */
    public function testDeprecatedConfigurationsService(): void
    {
        $this->bootTheme();
        $outlines = $this->genesis['configurations'];
        self::assertSame(iterator_to_array($this->genesis['outlines']), iterator_to_array($outlines));
        self::assertNotSame($outlines, $this->genesis['configurations'], 'A new copy every time.');    }

    /**
     * Unicode-safe pathinfo() and basename().
     */
    public function testPathHelpers(): void
    {
        self::assertSame(['dirname' => 'images/été', 'basename' => 'ça va.png', 'extension' => 'png', 'filename' => 'ça va'], Genesis::pathinfo('images/été/ça va.png'));
        self::assertSame('ça va', Genesis::pathinfo('images/été/ça va.png', PATHINFO_FILENAME));
        self::assertSame('png', Genesis::pathinfo('a\\b\\c.png', PATHINFO_EXTENSION));
        self::assertSame('ça va.png', Genesis::basename('images/été/ça va.png'));
        self::assertSame('ça va', Genesis::basename('images\\été\\ça va.png', '.png'));
    }

    /**
     * isCompatible(): versions older than 5.0-rc are not, newer than this version are not
     * (development builds accept everything).
     */
    public function testIsCompatible(): void
    {
        self::assertSame('@version@' === GENESIS_VERSION || str_starts_with(GENESIS_VERSION, 'dev-'), $this->genesis->isDev());
        self::assertFalse($this->genesis->isCompatible('4.1'));
        self::assertTrue($this->genesis->isCompatible('5.3'));
        self::assertTrue($this->genesis->isCompatible('5.0.0'));
        self::assertTrue($this->genesis->isCompatible(GENESIS_VERSION));
        self::assertSame($this->genesis->isDev(), $this->genesis->isCompatible('99.0'), 'A future version.');
    }

    /**
     * The platform base class: defaults of the paths and features, versions, dependencies,
     * text helpers.
     */
    public function testBasePlatform(): void
    {
        $platform = new GenesisTestPlatform($this->genesis, $this->site . '/cache/base');
        self::assertDirectoryExists($this->site . '/cache/base', 'The cache folder is created.');

        self::assertSame('', $platform->getName());
        self::assertSame(['' => []], $platform->getThemePaths());
        self::assertSame(['' => []], $platform->getEnginesPaths());
        self::assertSame(['' => ['genesis-theme://engine', 'genesis-engines://other']], $platform->getEnginePaths('other'));
        self::assertSame('', $platform->getThemeFolderPrefix());
        self::assertSame($platform, $platform->init());
        self::assertFalse($platform->has('modules'));
        self::assertSame([], $platform->errorHandlerPaths());
        self::assertNull($platform->settings());
        self::assertSame('', $platform->settings_key());
        self::assertFalse($platform->listModules());
        self::assertNull($platform->getEditor('text'));
        self::assertSame('<b>x</b>', $platform->filter('<b>x</b>'));
        self::assertTrue($platform->authorize('anything'));
        self::assertFalse($platform->canViewErrorDetails());
        self::assertNull($platform->storeUploadedFile('a', 'b'));
        self::assertSame([['cachePath' => $this->site . '/cache/base']], [['cachePath' => $platform->getCachePath()]]);
        self::assertSame(['genesis-cache', 'genesis-themes', 'genesis-theme'], array_slice(array_keys($platform->get('streams')), 0, 3));

        // Versions: at least the first, below the second.
        self::assertTrue($platform->checkVersion('4.0'));
        self::assertTrue($platform->checkVersion('4.2.1'));
        self::assertFalse($platform->checkVersion('4.3'));
        self::assertTrue($platform->checkVersion('4.0', '5.0'));
        self::assertFalse($platform->checkVersion('4.0', '4.2'));

        // call(): only callables.
        self::assertSame('A', $platform->call('strtoupper', 'a'));
        self::assertNull($platform->call('genesis_no_such_function', 'a'));

        // Dependencies on the platform.
        $named = new GenesisTestPlatform($this->genesis, $this->site . '/cache/base', 'joomla');
        self::assertTrue($named->checkDependencies('joomla'));
        self::assertFalse($named->checkDependencies('wordpress'));
        self::assertTrue($named->checkDependencies([]));
        self::assertTrue($named->checkDependencies(['platform' => 'joomla']));
        self::assertFalse($named->checkDependencies(['platform' => 'grav']));
        self::assertTrue($named->checkDependencies(['platform' => ['joomla', 'wordpress']]));
        self::assertTrue($named->checkDependencies(['platform' => ['joomla' => ['version' => '5']]]));
        self::assertFalse($named->checkDependencies(['platform' => ['grav', 'wordpress']]));
        self::assertTrue($named->checkDependencies(['platform' => 5]), 'An invalid platform value: no restriction.');

        // truncate(): plain text, or the HTML when it is short enough.
        self::assertSame('Fish & Chips', $platform->truncate('<b>Fish &amp; Chips</b>', 0));
        self::assertSame('Fish & Chips', $platform->truncate('<b>Fish &amp; Chips</b>', 20));
        self::assertSame('<b>Fish &amp; Chips</b>', $platform->truncate('<b>Fish &amp; Chips</b>', 20, true));
        self::assertSame('<b>Fish &amp; Chips</b>', $platform->truncate('<b>Fish &amp; Chips</b>', 0, true));
        self::assertSame('Fish…', $platform->truncate('<b>Fish &amp; Chips</b>', 5));
        self::assertSame('Fish &…', $platform->truncate('<b>Fish &amp; Chips</b>', 6, true), 'Too long HTML: shortened plain text.');
    }

    /**
     * The page: doctype, preset class from the theme type, HTML and body attributes.
     */
    public function testPage(): void
    {
        $this->siteFile('theme/config/default/page/body.yaml', "attribs:\n  class: [site, '', site]\n  id: main\n  empty: ''\n");
        $this->siteFile('theme/config/default/page/html.yaml', "lang: en\ndata:\n  - { theme: dark }\n  - { mode: 'a & b' }\n");
        $this->bootTheme();

        /** @var Page $page */
        $page = $this->genesis['page'];
        self::assertSame('html', $page->doctype());
        // The preset of the current layout, as a class name.
        $this->genesis->offsetUnset('theme');
        $this->genesis['theme'] = new class () {
            public function type(): string
            {
                return 'my-Preset_2';
            }
        };
        self::assertSame('g-my-reset2', $page->preset(), 'Only lowercase letters, digits and dashes.');
        self::assertSame(' lang="en" theme="dark" mode="a &amp; b"', $page->htmlAttributes(), 'Nested lists are flattened into attributes.');
        self::assertSame(' class="site extra" id="main" dir="rtl"', $page->bodyAttributes(['class' => 'extra', 'dir' => 'rtl', 'none' => []]));

        // The test platform page (platforms replace Genesis\Framework\Page).
        self::assertSame('/home?a=1', $page->url(['a' => 1]));
    }

    /**
     * Without page settings there are no attributes.
     */
    public function testPageWithoutAttributes(): void
    {
        $this->bootTheme();
        $this->genesis['config'] = new Config([]);

        $page = new Page($this->genesis);
        self::assertSame('', $page->htmlAttributes());
        self::assertSame('', $page->bodyAttributes());
        self::assertSame('xhtml', (new Page($this->withConfig(['page' => ['doctype' => 'xhtml']])))->doctype());
    }

    private function withConfig(array $config): Genesis
    {
        $this->genesis->offsetUnset('config');
        $this->genesis['config'] = new Config($config);

        return $this->genesis;
    }
}

/**
 * The platform base class with only the paths a platform must give.
 */
final class GenesisTestPlatform extends BasePlatform
{
    public function __construct(\Pimple\Container $container, private string $cachePath, string $name = '')
    {
        $this->name = $name;
        parent::__construct($container);
    }

    public function getVersion(): string
    {
        return '4.2.1';
    }

    public function getCachePath(): string
    {
        return $this->cachePath;
    }

    public function getThemesPaths(): array
    {
        return ['' => []];
    }

    public function getAssetsPaths(): array
    {
        return ['' => []];
    }

    public function getMediaPaths(): array
    {
        return ['' => []];
    }

    public function getThemePreviewUrl(string $theme): ?string
    {
        return null;
    }

    public function getThemeAdminUrl(string $theme): ?string
    {
        return null;
    }
}
