<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Event\Event;
use Genesis\Tests\Integration\Support\TestTheme;

/**
 * Output tests of the particles with a content source (Manual Content or a CMS
 * provider, docs/architecture/content-providers.md).
 *
 * The test platform registers no content provider. useProvider() registers
 * FakeContentProvider ("test.posts") through the "content.providers" event,
 * as a theme or extension would, for every container the test boots.
 */
abstract class ContentParticleOutputTestCase extends ParticleOutputTestCase
{
    protected ?FakeContentProvider $provider = null;

    /**
     * @param list<ContentItem>|null $items default: three items (ids 1-3)
     */
    protected function useProvider(?array $items = null): FakeContentProvider
    {
        return $this->provider = new FakeContentProvider($items ?? [FakeContentProvider::item(1), FakeContentProvider::item(2), FakeContentProvider::item(3)]);
    }

    protected function bootTheme(string $outline = 'default', ?string $theme = null): TestTheme
    {
        $renderer = parent::bootTheme($outline, $theme);
        if ($this->provider) {
            $provider = $this->provider;
            $this->genesis['events']->addListener('content.providers', static function (Event $event) use ($provider): void {
                $event['registry']->register($provider);
            });
        }

        return $renderer;
    }

    /**
     * Content settings selecting the fake provider.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    protected static function cmsSource(array $settings = []): array
    {
        return ['source' => FakeContentProvider::NAME] + $settings;
    }

    /**
     * Renders the particle with a CMS source on the test platform and checks platform isolation:
     * no Joomla, WordPress or Grav class is loaded while rendering.
     *
     * @param array<string, mixed> $attributes
     */
    protected function renderIsolated(string $particle, array $attributes = []): RenderedParticle
    {
        $before = get_declared_classes();
        $out = $this->renderParticle($particle, $attributes);
        $loaded = array_diff(get_declared_classes(), $before);
        $foreign = array_values(array_filter($loaded, static fn (string $class): bool => (bool) preg_match('/^(Genesis\\(Joomla|WordPress|Grav|Phpbb)\\|Joomla\\|WP_|Grav\\|phpbb\\)/i', $class)));
        self::assertSame([], $foreign, 'Rendering on the test platform loads no CMS-specific class.');

        return $out;
    }

    /**
     * The query the provider received (first one) has these ContentQuery properties.
     *
     * @param array<string, mixed> $expected
     */
    protected static function assertQuery(FakeContentProvider $provider, array $expected): void
    {
        self::assertNotEmpty($provider->queries, 'The particle queried the content source.');
        $query = $provider->queries[0]->toArray();
        $actual = array_intersect_key($query, $expected);
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual);
    }

    /**
     * Normalized text of every matching element.
     *
     * @return list<string>
     */
    protected static function texts(RenderedParticle $out, string $xpath): array
    {
        return array_map(static fn (\DOMElement $e): string => RenderedParticle::normalize($e->textContent), $out->all($xpath));
    }

    /**
     * The particle added a script (path below the Genesis assets) to the page footer.
     */
    protected static function assertScriptAdded(RenderedParticle $out, string $path, string $location = 'footer'): void
    {
        $scripts = $out->scripts($location);
        $found = array_filter($scripts, static fn (string $url): bool => str_ends_with(strtok($url, '?'), '/' . $path));
        self::assertNotEmpty($found, "Script {$path} added to {$location}: " . implode(', ', $scripts));
        foreach ($found as $url) {
            self::assertStringNotContainsString('://', $url, 'Stream URLs are resolved to site URLs.');
        }
    }

    /**
     * The template uses genesis.content, not the CMS Twig globals.
     */
    protected static function assertTemplateIsPlatformNeutral(string $particle): void
    {
        $source = (string) file_get_contents(GENESIS_ROOT . "/engines/common/genesis-core/particles/{$particle}.html.twig");
        self::assertStringContainsString('genesis.content.', $source);
        self::assertDoesNotMatchRegularExpression('/\b(joomla|wordpress|grav|phpbb)\s*(\.|is defined)/i', $source, 'No CMS Twig globals in shared particles.');
    }
}
