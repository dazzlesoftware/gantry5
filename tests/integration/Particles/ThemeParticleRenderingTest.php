<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Renders every particle template a theme ships (themes/<theme>/common/particles)
 * with that theme's blueprints and configuration, in debug mode.
 *
 * Theme particles override or extend the shared engine; they had their own
 * bugs (e.g. accordion overrides loading a removed script). Discovered, not
 * listed: new themes and new theme particles are tested automatically.
 *
 * Group "theme-particles": run one PHP process per theme (php bin/test --suite=themes).
 * Every rendered template stays in memory as a compiled class, and 46 themes'
 * templates do not fit in one process.
 *
 * @group theme-particles
 */
final class ThemeParticleRenderingTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function themeParticles(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/*.html.twig') ?: [] as $template) {
            $theme = basename(dirname($template, 3));
            $particle = basename($template, '.html.twig');
            $blueprint = dirname($template) . "/{$particle}.yaml";
            if (!is_file($blueprint)) {
                $blueprint = GENESIS_ROOT . "/engines/common/genesis-core/particles/{$particle}.yaml";
            }
            if (!is_file($blueprint)) {
                continue; // Partials included by other particles, not particles of their own.
            }
            // Only the top-level "type:" is needed; parsing ~1,900 blueprints with the YAML parser
            // took longer than rendering every particle.
            $type = preg_match('/^type:\s*([a-z]+)/m', (string) file_get_contents($blueprint), $m) ? $m[1] : 'particle';
            yield "{$theme}/{$particle}" => [$theme, $particle, $type];
        }
    }

    /**
     * @dataProvider themeParticles
     */
    public function testRendersWithDefaults(string $theme, string $particle, string $type): void
    {
        $renderer = $this->bootTheme('default', $theme);

        $html = $renderer->getContent(
            ['type' => $type, 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => []],
            ['content' => '<p>Page content</p>']
        )->toString();

        self::assertStringNotContainsString('Error</strong> while rendering', $html);
        self::assertStringNotContainsString('Missing content:', $html);
        self::assertStringNotContainsString('{{', $html, 'No unrendered Twig output.');
        self::assertStringNotContainsString('{%', $html, 'No unrendered Twig tags.');
    }
}
