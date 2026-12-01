<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Component\Config\Config;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Production particle cache (ThemeTrait::getContent()): particles with `caching: static`
 * (or matching `config_matches` values) are rendered once and their HTML and assets are
 * reused from genesis-cache://theme/html (cache/<theme>/html), keyed by the language, the particle settings
 * and the layout item. Never in development mode, never for dynamic particles.
 */
final class ParticleCacheTest extends IntegrationTestCase
{
    private const MARKER = '<p>served from the cache</p>';

    public function testStaticParticlesAreRenderedOnceInProduction(): void
    {
        $this->production(true);
        $first = $this->render('copyright', ['owner' => 'ACME']);
        self::assertStringContainsString('ACME', $first->toString());

        $files = $this->cacheFiles();
        self::assertCount(1, $files, 'The rendered particle was cached.');
        $this->tamper($files[0]);

        $second = $this->render('copyright', ['owner' => 'ACME'])->toString();
        self::assertCount(1, $this->cacheFiles(), 'The same cache entry.');
        self::assertSame(self::MARKER, $second, 'The second render comes from the cache.');
    }

    public function testChangedSettingsAreRenderedAgain(): void
    {
        $this->production(true);
        $this->render('copyright', ['owner' => 'ACME']);
        $this->tamper($this->cacheFiles()[0]);

        $html = $this->render('copyright', ['owner' => 'Other Owner'])->toString();

        self::assertStringContainsString('Other Owner', $html, 'Other settings: another cache entry.');
        self::assertCount(2, $this->cacheFiles());
    }

    public function testCachedParticlesKeepTheirAssets(): void
    {
        $this->production(true);
        $first = $this->render('accordion', []);
        $second = $this->render('accordion', []);

        self::assertSame($first->toArray(), $second->toArray(), 'HTML, scripts and styles are restored from the cache.');
        self::assertCount(1, $this->cacheFiles());
    }

    public function testNothingIsCachedInDevelopment(): void
    {
        $this->production(false);
        $this->render('copyright', ['owner' => 'ACME']);

        self::assertSame([], $this->cacheFiles());
    }

    public function testDynamicParticlesAreNotCached(): void
    {
        $this->production(true);
        // Particles without a caching setting are dynamic.
        $this->siteFile('theme/config/default/particles/copyright.yaml', "caching:\n  type: dynamic\n");
        $this->render('copyright', ['owner' => 'ACME']);

        self::assertSame([], $this->cacheFiles());
    }

    public function testConfigMatchesCachesOnlyMatchingSettings(): void
    {
        $this->production(true);
        $this->siteFile('theme/config/default/particles/copyright.yaml', "caching:\n  type: config_matches\n  values:\n    owner: Cached\n");

        $this->render('copyright', ['owner' => 'Not Cached']);
        self::assertSame([], $this->cacheFiles(), 'Values do not match.');

        $this->render('copyright', ['owner' => 'Cached']);
        self::assertCount(1, $this->cacheFiles(), 'Values match.');
    }

    // ---------------------------------------------------------------------------------

    private function production(bool $production): void
    {
        $global = new Config(['debug' => false, 'production' => $production, 'use_media_folder' => false, 'asset_timestamps' => false, 'compile_yaml' => true, 'compile_twig' => true, 'offline_message' => '']);
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => $global;
        $this->bootTheme();
    }

    private function render(string $particle, array $attributes): \Genesis\Component\Content\Block\ContentBlockInterface
    {
        return $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes]);
    }

    /**
     * @return list<string>
     */
    private function cacheFiles(): array
    {
        // genesis-cache://theme is the cache folder of the theme (cache/<theme name>).
        return glob($this->site . '/cache/test/html/*.php') ?: [];
    }

    private function tamper(string $file): void
    {
        $data = include $file;
        $data['content'] = self::MARKER;
        file_put_contents($file, '<?php return ' . var_export($data, true) . ';');
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }
        // As in a new request: the file object of this request keeps the content it read.
        // (The locator gives forward slashes; free both spellings of the path.)
        foreach (array_unique([$file, strtr($file, chr(92), '/')]) as $path) {
            \DazzleSoftware\Toolbox\File\PhpFile::instance($path)->free();
        }
    }
}
