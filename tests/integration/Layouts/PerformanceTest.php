<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Component\Config\Config;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Performance budgets for page rendering with warm caches (compiled YAML, Twig and CSS):
 * generous limits that catch regressions such as recompiling stylesheets or templates on
 * every request (Genesis once recompiled CSS on every request), not machine speed.
 */
final class PerformanceTest extends IntegrationTestCase
{
    /** Seconds for a full page of a real theme with warm caches (measured ~0.3 s locally). */
    private const PAGE_BUDGET = 3.0;

    /** Additional memory for one page render, in bytes. */
    private const MEMORY_BUDGET = 64 * 1024 * 1024;

    public function testAWarmPageRendersWithinBudgetAndDoesNotRecompileStylesheets(): void
    {
        $this->renderPage(); // warm up: compiles YAML, Twig and the theme's stylesheets
        $css = glob(GENESIS_ROOT . '/tests/.sites/.cache/nectarion/media/css-compiled/*.css') ?: [];
        self::assertNotSame([], $css, 'Stylesheets were compiled.');
        $mtimes = array_map('filemtime', $css);
        clearstatcache();

        $memory = memory_get_usage();
        $start = microtime(true);
        $html = $this->renderPage();
        $seconds = microtime(true) - $start;

        self::assertStringContainsString('</html>', $html);
        self::assertLessThan(self::PAGE_BUDGET, $seconds, sprintf('Warm page render took %.2f s.', $seconds));
        self::assertLessThan(self::MEMORY_BUDGET, memory_get_usage() - $memory, 'Memory used by a warm page render.');
        clearstatcache();
        self::assertSame($mtimes, array_map('filemtime', $css), 'Stylesheets are not compiled again when nothing changed.');
    }

    public function testTheProductionParticleCacheMakesRenderingCheaper(): void
    {
        $global = new Config(['debug' => false, 'production' => true, 'use_media_folder' => false, 'asset_timestamps' => false, 'compile_yaml' => true, 'compile_twig' => true, 'offline_message' => '']);
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => $global;
        $theme = $this->bootTheme();

        $render = static fn () => $theme->getContent(['type' => 'particle', 'subtype' => 'accordion', 'id' => 'accordion-1', 'attributes' => []]);
        $render(); // compile the template and fill the cache
        $start = microtime(true);
        for ($i = 0; $i < 20; $i++) {
            $render();
        }
        $cached = microtime(true) - $start;

        self::assertLessThan(1.0, $cached, sprintf('20 cached renders took %.3f s.', $cached));
    }

    private function renderPage(): string
    {
        $details = Yaml::parseFile(GENESIS_ROOT . '/themes/nectarion/joomla/genesis/theme.yaml');
        $details['configuration']['css']['target'] = 'genesis-media://css-compiled';
        foreach (['files', 'persistent', 'overrides'] as $list) {
            $details['configuration']['css'][$list] = array_values(array_filter((array) ($details['configuration']['css'][$list] ?? []), static fn (string $f): bool => is_file(GENESIS_ROOT . "/themes/nectarion/common/scss/{$f}.scss") || is_file(GENESIS_ROOT . "/engines/common/genesis-core/scss/{$f}.scss")));
        }
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump($details, 10));
        Platform::$media = 'tests/.sites/.cache/nectarion/media';
        if (!is_dir(GENESIS_ROOT . '/' . Platform::$media)) {
            mkdir(GENESIS_ROOT . '/' . Platform::$media, 0777, true);
        }
        $this->bootTheme('default', 'nectarion')->setLayout('default', true);

        return $this->genesis['theme']->render('index.html.twig', ['page_content' => '<p>Page</p>']);
    }
}
