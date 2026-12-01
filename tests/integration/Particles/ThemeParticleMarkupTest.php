<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Markup of every theme particle (themes/<theme>/common/particles), rendered with its
 * defaults and with every configuration of it in the theme's layout presets
 * (themes/<theme>/common/layouts/*.yaml, the demo content sites start from):
 *
 *  - balanced HTML: a particle that closes more elements than it opens closes the layout
 *    row / section around it (atelier comments did), one that leaves elements open swallows
 *    the following particles;
 *  - no empty id attribute (invalid HTML; several on a page are duplicates), no duplicate id
 *    inside a particle, and generated ids that differ between two instances of the particle
 *    on one page (prefixed with the particle id);
 *  - no unresolved stream URL (genesis-media://, genesis-theme://, ...) in an attribute: the
 *    browser cannot load them, they have to go through url().
 *
 * Group "theme-particles": one PHP process per theme (php bin/test --suite=themes).
 *
 * @group theme-particles
 */
final class ThemeParticleMarkupTest extends IntegrationTestCase
{
    /** Elements without an end tag. */
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr', 'param', 'keygen'];

    /** Elements whose end tag HTML allows to omit (closed by their parent's end tag). */
    private const OPTIONAL_END = ['li', 'p', 'option', 'optgroup', 'tr', 'td', 'th', 'dt', 'dd', 'thead', 'tbody', 'tfoot', 'colgroup', 'rp', 'rt'];

    /**
     * Fixed ids required by third-party scripts: Mailchimp's embedded signup form
     * (mc-validate.js looks them up by these ids). One signup form per page.
     */
    private const THIRD_PARTY_IDS = ['mc_embed_signup', 'mc-embedded-subscribe-form', 'mc-embedded-subscribe', 'mce-EMAIL', 'mce-FNAME', 'mce-LNAME', 'mce-responses', 'mce-error-response', 'mce-success-response'];

    /**
     * Fixed ids the theme's own stylesheet or a shared script selects by id: renaming them needs
     * SCSS / JavaScript changes (and changes the look of existing sites), so these particles can
     * only be used once per page. Known limitation, not fixed here.
     *
     * theme/particle => ids
     */
    private const SINGLE_INSTANCE_IDS = [
        'aeonix/lists' => ['lists'],            // #lists in scss/aeonix/particles/_lists.scss
        'carmine/lists' => ['lists'],           // #lists in scss/carmine/particles/_lists.scss, sections/_extension.scss
        'mosaic/lists' => ['lists'],            // #lists in scss/mosaic/particles/_lists.scss
        'mythara/lists' => ['lists'],           // #lists in scss/mythara/particles/_lists.scss
        'omicron/lists' => ['lists'],           // #lists in scss/omicron/particles/_lists.scss
        'valora/lists' => ['lists'],            // #lists in scss/valora/particles/_lists.scss
        'carmine/featureblocks' => ['feature-block'], // #feature-block in scss/carmine/sections/_feature.scss
        'mosaic/testimonials' => ['testimonials'],    // #testimonials in scss/mosaic/sections/_testimonials.scss
        'mosaic/stripsslider' => ['strips', 'strips-scroll'], // #strips, #strips-scroll in scss/mosaic/sections/_fullstrip.scss, _secondfullwidth.scss
        'mosaic/featuresslider' => ['slideshow', 'slideshow2'], // #slideshow in scss/mosaic/sections/_slideshow.scss
        'apogee/verticalmenu' => ['ml-menu'],         // assets/common/js/vertical-menu.js selects .menu[id="ml-menu"]
        'lilium/verticalmenu' => ['ml-menu'],         // same script
        'kovana/slidingmenu' => ['open-button', 'close-button'], // js/slidingmenu.init.js getElementById()
    ];

    /** @var array<string, array<string, list<array<string, mixed>>>> theme => particle => preset attributes */
    private static array $presets = [];

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function themeParticles(): iterable
    {
        return ThemeParticleRenderingTest::themeParticles();
    }

    /**
     * @dataProvider themeParticles
     */
    public function testMarkupIsBalancedAndUrlsAreResolved(string $theme, string $particle, string $type): void
    {
        $configurations = ['defaults' => []];
        foreach (self::presetAttributes($theme)[$particle] ?? [] as $name => $attributes) {
            $configurations[$name] = $attributes;
        }

        $renderer = $this->bootTheme('default', $theme);
        foreach ($configurations as $name => $attributes) {
            $html = $renderer->getContent(
                ['type' => $type, 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes],
                ['content' => '<p>Page content</p>']
            )->toString();

            $where = "{$theme}/{$particle} ({$name})";
            self::assertStringNotContainsString('Error</strong> while rendering', $html, $where);
            self::assertSame([], self::unbalanced($html), "{$where}: unbalanced HTML.\n{$html}");
            self::assertSame([], self::unresolvedUrls($html), "{$where}: stream URLs must go through url().");
            self::assertDoesNotMatchRegularExpression('/\sid\s*=\s*(""|\'\')/', $html, "{$where}: an empty id attribute is invalid HTML (omit it).");

            $ids = self::ids($html);
            self::assertSame([], array_values(array_unique(array_diff_assoc($ids, array_unique($ids)))), "{$where}: duplicate ids inside the particle.");

            // The same particle a second time on the page (another instance id): generated ids must differ.
            $second = $renderer->getContent(
                ['type' => $type, 'subtype' => $particle, 'id' => "{$particle}-2", 'attributes' => $attributes],
                ['content' => '<p>Page content</p>']
            )->toString();
            $shared = array_values(array_diff(array_intersect($ids, self::ids($second)), self::THIRD_PARTY_IDS, self::SINGLE_INSTANCE_IDS["{$theme}/{$particle}"] ?? []));
            $configured = self::configuredValues($attributes);
            // Ids built from configured values (a tab name, an element id option, ids in configured HTML).
            $shared = array_values(array_filter($shared, static function (string $id) use ($configured): bool {
                foreach ($configured as $value) {
                    if ($value === $id || str_contains($value, 'id="' . $id . '"') || (strlen($value) >= 3 && str_starts_with($id, $value))) {
                        return false;
                    }
                }

                return true;
            }));
            self::assertSame([], $shared, "{$where}: ids not prefixed with the particle id; two instances on one page have duplicate ids.");
        }
    }

    /**
     * Ids of the elements of an HTML fragment.
     *
     * @return list<string>
     */
    public static function ids(string $html): array
    {
        $html = (string) preg_replace(['/<!--.*?-->/s', '#<(script|style|template)\b[^>]*>.*?</\1\s*>#is'], '', $html);
        preg_match_all('#<[a-zA-Z][^>]*?\sid\s*=\s*("([^"]*)"|\'([^\']*)\')#', $html, $m, PREG_SET_ORDER);

        return array_map(static fn (array $match): string => html_entity_decode(($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? '')), $m);
    }

    /**
     * Ids chosen by the site builder (configured values, e.g. a tab name used as the panel id):
     * the same configuration twice gives the same ids by design.
     *
     * @param array<mixed> $attributes
     * @return list<string>
     */
    private static function configuredValues(array $attributes): array
    {
        $values = [];
        array_walk_recursive($attributes, static function ($value) use (&$values): void {
            if (is_string($value) && $value !== '') {
                $values[] = $value;
                $values[] = str_replace(' ', '', $value);
            }
        });

        return $values;
    }

    /**
     * Problems with the nesting of the elements of an HTML fragment.
     *
     * @return list<string>
     */
    public static function unbalanced(string $html): array
    {
        // Comments, and the raw text of scripts and styles, are not markup.
        $html = (string) preg_replace(['/<!--.*?-->/s', '#<(script|style|textarea)\b[^>]*>.*?</\1\s*>#is'], ['', '<$1></$1>'], $html);
        preg_match_all('#<(/?)([a-zA-Z][a-zA-Z0-9:-]*)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#', $html, $tags, PREG_SET_ORDER);

        $stack = [];
        $problems = [];
        foreach ($tags as [$tag, $closing, $name, $rest]) {
            $name = strtolower($name);
            if ($closing === '') {
                if (!in_array($name, self::VOID, true) && !str_ends_with(rtrim($rest), '/')) {
                    $stack[] = $name;
                }
                continue;
            }
            if (in_array($name, self::VOID, true)) {
                continue;
            }
            // Implicitly closed elements end with their parent.
            $open = $stack;
            while ($open && end($open) !== $name && in_array(end($open), self::OPTIONAL_END, true)) {
                array_pop($open);
            }
            if ($open && end($open) === $name) {
                array_pop($open);
                $stack = $open;
            } else {
                $problems[] = "</{$name}> without a matching <{$name}> (open: " . (implode(' > ', $stack) ?: 'none') . ')';
            }
        }
        foreach ($stack as $name) {
            if (!in_array($name, self::OPTIONAL_END, true)) {
                $problems[] = "<{$name}> is never closed";
            }
        }

        return $problems;
    }

    /**
     * Attribute values with a stream URL the browser cannot load.
     *
     * @return list<string>
     */
    public static function unresolvedUrls(string $html): array
    {
        $html = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
        preg_match_all('#\s([a-zA-Z:-]+)\s*=\s*("[^"]*"|\'[^\']*\')#', $html, $attributes, PREG_SET_ORDER);

        $found = [];
        foreach ($attributes as [, $name, $value]) {
            if (preg_match('#\b(?:genesis|gantry)[a-z0-9-]*://[^"\'\s)]*#i', html_entity_decode($value), $m)) {
                $found[] = "{$name}: {$m[0]}";
            }
        }

        return $found;
    }

    /**
     * Attributes of every instance of each particle in the theme's layout presets.
     *
     * @return array<string, array<string, array<string, mixed>>> particle => preset/instance => attributes
     */
    private static function presetAttributes(string $theme): array
    {
        if (!isset(self::$presets[$theme])) {
            self::$presets[$theme] = [];
            foreach (glob(GENESIS_ROOT . "/themes/{$theme}/common/layouts/*.yaml") ?: [] as $file) {
                try {
                    $layout = Yaml::parseFile($file);
                } catch (\Throwable $e) {
                    continue; // Broken presets are reported by the layout tests.
                }
                foreach ((array) ($layout['content'] ?? []) as $id => $item) {
                    if (!is_array($item) || !isset($item['attributes']) || !is_array($item['attributes'])) {
                        continue;
                    }
                    $particle = (string) ($item['type'] ?? preg_replace('/-\d+$/', '', (string) $id));
                    self::$presets[$theme][$particle][basename($file, '.yaml') . ':' . $id] = $item['attributes'];
                }
            }
        }

        return self::$presets[$theme];
    }
}
