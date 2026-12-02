<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework\Base;

use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Component\Content\Provider\NullContentCache;
use Genesis\Framework\Base\Platform as BasePlatform;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The defaults of the platform adapter, for the parts a CMS does not override.
 */
final class PlatformTest extends IntegrationTestCase
{
    public function testDefaults(): void
    {
        $platform = $this->platform();

        self::assertSame('minimal', $platform->getName());
        self::assertSame('', $platform->getThemeFolderPrefix());
        self::assertSame($platform, $platform->init());
        self::assertSame(['' => []], $platform->getThemePaths());
        self::assertSame(['' => []], $platform->getEnginesPaths());
        self::assertSame(['' => ['genesis-theme://engine', 'genesis-engines://genesis-core']], $platform->getEnginePaths());
        self::assertSame(['' => ['genesis-theme://engine', 'genesis-engines://custom']], $platform->getEnginePaths('custom'));
        self::assertSame([], $platform->errorHandlerPaths());
        self::assertNull($platform->settings());
        self::assertSame('', $platform->settings_key());
        self::assertFalse($platform->listModules());
        self::assertNull($platform->getEditor('content', 'text', 100, '50%'));
        self::assertSame('<b>x</b>', $platform->filter('<b>x</b>'));
        self::assertTrue($platform->authorize('outline.edit', 3));
        self::assertFalse($platform->canViewErrorDetails());
        self::assertNull($platform->storeUploadedFile('a', 'b'));
        self::assertInstanceOf(NullContentCache::class, $platform->getContentCache());

        $registry = new ContentProviderRegistry();
        $platform->registerContentProviders($registry);
        self::assertSame([], $registry->all());

        // The cache folder is created, so the cache stream finds it.
        self::assertDirectoryExists($this->site . '/minimal-cache');
        self::assertSame(['' => [$this->site . '/minimal-cache']], $platform->get('streams.genesis-cache.prefixes'));
    }

    public function testFeatures(): void
    {
        $platform = $this->platform(['modules' => true, 'widgets' => false]);

        self::assertTrue($platform->has('modules'));
        self::assertFalse($platform->has('widgets'));
        self::assertFalse($platform->has('missing'));
    }

    public function testVersionChecks(): void
    {
        $platform = $this->platform();

        self::assertTrue($platform->checkVersion('4.0'));
        self::assertTrue($platform->checkVersion('4.2.1'));
        self::assertFalse($platform->checkVersion('5.0'));
        self::assertTrue($platform->checkVersion('4.0', '5.0'));
        self::assertFalse($platform->checkVersion('4.0', '4.2'));
    }

    public function testDependencies(): void
    {
        $platform = $this->platform();

        self::assertTrue($platform->checkDependencies('minimal'));
        self::assertFalse($platform->checkDependencies('joomla'));
        self::assertTrue($platform->checkDependencies([]));
        self::assertTrue($platform->checkDependencies(['platform' => 'minimal']));
        self::assertFalse($platform->checkDependencies(['platform' => 'joomla']));
        self::assertTrue($platform->checkDependencies(['platform' => ['joomla', 'minimal']]));
        self::assertTrue($platform->checkDependencies(['platform' => ['minimal' => ['version' => '1']]]));
        self::assertFalse($platform->checkDependencies(['platform' => ['joomla', 'wordpress']]));
        self::assertTrue($platform->checkDependencies(['platform' => 5]));
    }

    public function testTruncate(): void
    {
        $platform = $this->platform();

        self::assertSame('Fish & Chips', $platform->truncate('<p>Fish &amp; Chips</p>', 20));
        self::assertSame('<p>Fish &amp; Chips</p>', $platform->truncate('<p>Fish &amp; Chips</p>', 20, true));
        self::assertSame('Fish & Chips', $platform->truncate('<p>Fish &amp; Chips</p>', 0));
        self::assertSame('<p>Fish &amp; Chips</p>', $platform->truncate('<p>Fish &amp; Chips</p>', 0, true));
        self::assertSame('Fish…', $platform->truncate('<p>Fish &amp; Chips</p>', 5));
        // HTML is cut as plain text.
        self::assertSame('Fish…', $platform->truncate('<p>Fish &amp; Chips</p>', 5, true));
    }

    public function testCall(): void
    {
        $platform = $this->platform();

        self::assertSame('a-b', $platform->call('implode', '-', ['a', 'b']));
        self::assertNull($platform->call('genesis_no_such_function', 1));
    }

    public function testFinalizeRegistersTheDocumentAssets(): void
    {
        $this->bootTheme();
        $this->genesis['document'];
        // A new document: an empty asset stack, as on each request.
        new \Genesis\Framework\Document();

        try {
            // A framework is only registered as assets when the platform finalizes the page.
            self::assertTrue($this->genesis->load('lightcase'));
            self::assertSame([], $this->genesis->scripts('footer'));
            self::assertSame([], $this->genesis->styles());

            /** @var Platform $platform */
            $platform = $this->genesis['platform'];
            $platform->finalize();

            $scripts = $this->genesis->scripts('footer');
            self::assertCount(1, $scripts);
            self::assertMatchesRegularExpression('#<script type="text/javascript" src="[^"]*/js/lightcase\.js"></script>#', $scripts[0]);
            $styles = $this->genesis->styles();
            self::assertCount(1, $styles);
            self::assertStringContainsString('/css/lightcase.css', $styles[0]);
        } finally {
            new \Genesis\Framework\Document();
        }
    }

    /**
     * @param array<string, bool> $features
     */
    private function platform(array $features = []): BasePlatform
    {
        $cache = $this->site . '/minimal-cache';

        return new class($this->genesis, $cache, $features) extends BasePlatform {
            protected string $name = 'minimal';

            public function __construct(\DazzleSoftware\Toolbox\DI\Container $container, private string $cache, array $features)
            {
                $this->features = $features;
                parent::__construct($container);
            }

            public function getVersion(): string
            {
                return '4.2.1';
            }

            public function getCachePath(): string
            {
                return $this->cache;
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
        };
    }
}
