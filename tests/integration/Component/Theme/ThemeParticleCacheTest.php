<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use DazzleSoftware\Toolbox\File\PhpFile;
use Genesis\Component\Config\Config;
use Genesis\Component\Content\Block\ContentBlockInterface;
use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Content\Provider\ContentProviderRegistry;
use Genesis\Tests\Integration\Component\Content\Provider\TestContentProvider;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * More of the production particle cache (ThemeTrait::getContent(); the basics are in
 * Particles\ParticleCacheTest): disabled particles, the language of the cache key,
 * broken cache files, menus and particles showing CMS content.
 */
final class ThemeParticleCacheTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $global = new Config(['debug' => false, 'production' => true, 'use_media_folder' => false, 'asset_timestamps' => false, 'compile_yaml' => true, 'compile_twig' => true, 'offline_message' => '']);
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => $global;
    }

    public function testParticlesDisabledInTheOutlineRenderNothing(): void
    {
        $this->siteFile('theme/config/default/particles/copyright.yaml', "enabled: 0\n");
        $this->bootTheme();

        $block = $this->render('copyright', ['owner' => 'ACME']);

        self::assertInstanceOf(HtmlBlock::class, $block);
        self::assertSame('', $block->toString());
        self::assertSame([], $this->cacheFiles());
    }

    public function testTheLanguageOfThePageIsPartOfTheCacheKey(): void
    {
        $this->bootTheme();
        $this->language('page', 'fr-FR');
        $this->render('copyright', ['owner' => 'ACME']);
        $this->language('page', 'de-DE');
        $this->render('copyright', ['owner' => 'ACME']);

        self::assertCount(2, $this->cacheFiles());
    }

    public function testTheLanguageOfTheSiteIsUsedWithoutAPageLanguage(): void
    {
        $this->bootTheme();
        $this->language('site', 'fr-FR');
        $this->render('copyright', ['owner' => 'ACME']);
        $this->language('site', 'de-DE');
        $this->render('copyright', ['owner' => 'ACME']);
        // The same language again: the same entry.
        $this->render('copyright', ['owner' => 'ACME']);

        self::assertCount(2, $this->cacheFiles());
    }

    public function testABrokenCacheFileIsRenderedAgain(): void
    {
        $this->bootTheme();
        $this->render('copyright', ['owner' => 'ACME']);
        $files = $this->cacheFiles();
        self::assertCount(1, $files);
        file_put_contents($files[0], "<?php\nreturn ['_type' => 'stdClass', 'id' => 'broken'];\n");
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($files[0], true);
        }
        // As in a new request: the file object of this request keeps the content it read.
        foreach (array_unique([$files[0], strtr($files[0], chr(92), '/')]) as $path) {
            PhpFile::instance($path)->free();
        }

        $html = $this->render('copyright', ['owner' => 'ACME'])->toString();

        self::assertStringContainsString('ACME', $html);
        // Saved again.
        $saved = (string) file_get_contents($files[0]);
        self::assertStringContainsString('ACME', $saved);
        self::assertStringNotContainsString('stdClass', $saved);
    }

    public function testMenusAreNotCached(): void
    {
        $this->siteFile('theme/config/default/particles/menu.yaml', "caching:\n  type: menu\n");
        $this->bootTheme();

        $html = $this->render('menu', ['menu' => 'mainmenu'])->toString();

        self::assertStringContainsString('About', $html);
        self::assertSame([], $this->cacheFiles());
    }

    public function testParticlesShowingCmsContentAreNotCached(): void
    {
        $this->bootTheme();
        $this->genesis['content'] = fn () => new ContentManager(static function (ContentProviderRegistry $registry): void {
            $registry->register(new TestContentProvider('posts'));
        });

        $this->render('copyright', ['owner' => 'ACME', 'content' => ['source' => 'posts']]);
        self::assertSame([], $this->cacheFiles());

        // Manual content is cached.
        $this->render('copyright', ['owner' => 'ACME', 'content' => ['source' => 'manual']]);
        self::assertCount(1, $this->cacheFiles());
    }

    private function language(string $service, string $language): void
    {
        unset($this->genesis[$service]);
        $this->genesis[$service] = static fn () => (object) ['language' => $language];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function render(string $particle, array $attributes): ContentBlockInterface
    {
        return $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes]);
    }

    /**
     * @return list<string>
     */
    private function cacheFiles(): array
    {
        return glob($this->site . '/cache/test/html/*.php') ?: [];
    }
}
