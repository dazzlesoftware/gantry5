<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Renders every particle of the shared engine (engines/common/genesis-core/particles)
 * through the real pipeline, as the layout does: blueprint defaults from the
 * compiled blueprints, ThemeTrait::getContent() and the content template of
 * the item type (particle, atom, system, spacer, position).
 *
 * Runs in debug mode, where the {% try %} around particles rethrows errors:
 * in production the same errors would only show "Error while rendering ...".
 *
 * Particles are discovered, not listed: a new particle is tested automatically.
 */
final class ParticleRenderingTest extends IntegrationTestCase
{
    /** Particles without default content: they render nothing until configured. */
    private const EMPTY_BY_DEFAULT = [
        'custom' => 'Custom HTML has no HTML by default.',
    ];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function particles(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/engines/common/genesis-core/particles/*.yaml') ?: [] as $file) {
            $name = basename($file, '.yaml');
            $blueprint = Yaml::parseFile($file);
            yield $name => [$name, (string) ($blueprint['type'] ?? 'particle')];
        }
    }

    /**
     * @dataProvider particles
     */
    public function testRendersWithDefaults(string $particle, string $type): void
    {
        $theme = $this->bootTheme();

        $html = $theme->getContent(
            ['type' => $type, 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => []],
            ['content' => '<p>Page content</p>']
        )->toString();

        self::assertStringNotContainsString('Error</strong> while rendering', $html);
        self::assertStringNotContainsString('Missing content:', $html);
        self::assertStringNotContainsString('{{', $html, 'No unrendered Twig output.');
        self::assertStringNotContainsString('{%', $html, 'No unrendered Twig tags.');

        switch ($type) {
            case 'particle':
                if (isset(self::EMPTY_BY_DEFAULT[$particle])) {
                    self::assertSame('', trim($html), self::EMPTY_BY_DEFAULT[$particle]);
                } else {
                    self::assertStringContainsString("id=\"{$particle}-1-particle\"", $html, 'Visible particles render inside their wrapper.');
                }
                break;
            case 'system':
                // Content shows the page content; messages show the platform's system messages (none here).
                if ($particle === 'content') {
                    self::assertStringContainsString('<p>Page content</p>', $html);
                } else {
                    self::assertSame('', trim($html));
                }
                break;
            case 'spacer':
                self::assertStringContainsString('class="spacer', $html);
                break;
            case 'atom':
            case 'position':
                // Atoms only add scripts and styles to the document; positions show CMS modules.
                break;
            default:
                self::fail("Unknown particle type '{$type}' of {$particle}.");
        }
    }

    public function testCustomHtmlRendersItsHtml(): void
    {
        $theme = $this->bootTheme();

        $html = $theme->getContent(['type' => 'particle', 'subtype' => 'custom', 'id' => 'custom-1', 'attributes' => ['html' => '<p class="x">Hello</p>']])->toString();

        self::assertStringContainsString('<p class="x">Hello</p>', $html);
    }

    public function testDisabledParticlesRenderNothing(): void
    {
        $theme = $this->bootTheme();

        $html = $theme->getContent(['type' => 'particle', 'subtype' => 'copyright', 'id' => 'copyright-1', 'attributes' => ['enabled' => 0]])->toString();

        self::assertSame('', trim($html));
    }
}
