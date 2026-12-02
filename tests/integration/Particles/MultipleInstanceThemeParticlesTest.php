<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Theme particles that used fixed ids (#lists, #feature-block, #testimonials, #strips,
 * #strips-scroll, #slideshow, #slideshow2, ml-menu, open-button, close-button) because their
 * stylesheet or script selected them by id, so only one instance per page worked.
 *
 * Two instances of each on one page:
 *  - have no id in common (ids are prefixed with the particle id);
 *  - both carry the class or data attribute the theme stylesheet / script now selects;
 *  - the theme stylesheet and the script no longer select the former fixed id.
 *
 * Group theme-particles: one PHP process per theme (the data set names start with "<theme>/").
 *
 * @group theme-particles
 */
final class MultipleInstanceThemeParticlesTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string, string, list<string>, list<string>}>
     *   theme, particle, attributes, id suffix of the root element, XPath condition of the hook on
     *   the root, former ids (no longer selected), files that used to select them
     */
    public static function particles(): iterable
    {
        foreach (['aeonix', 'carmine', 'mosaic', 'mythara', 'omicron', 'valora'] as $theme) {
            $files = ["themes/{$theme}/common/scss/{$theme}/particles/_lists.scss"];
            if ($theme === 'carmine') {
                $files[] = 'themes/carmine/common/scss/carmine/sections/_extension.scss';
            }
            yield "{$theme}/lists" => [$theme, 'lists', [], 'lists', self::hasClass('g-lists-particle'), ['lists'], $files];
        }

        yield 'carmine/featureblocks' => ['carmine', 'featureblocks', [], 'feature-block', self::hasClass('g-feature-block'), ['feature-block'],
            ['themes/carmine/common/scss/carmine/sections/_feature.scss']];
        yield 'mosaic/testimonials' => ['mosaic', 'testimonials', [], 'testimonials', self::hasClass('g-testimonials-particle'), ['testimonials'],
            ['themes/mosaic/common/scss/mosaic/sections/_testimonials.scss']];

        $mosaic = glob(GENESIS_ROOT . '/themes/mosaic/common/scss/mosaic/sections/*.scss') ?: [];
        $mosaic = array_map(static fn (string $file): string => substr($file, strlen(GENESIS_ROOT) + 1), $mosaic);
        $mosaic[] = 'themes/mosaic/common/scss/mosaic/particles/_swipercarousel.scss';
        yield 'mosaic/stripsslider (scroll theme)' => ['mosaic', 'stripsslider', ['scrolltheme' => 'enabled'], 'strips', self::hasClass('g-strips-scroll'), ['strips', 'strips-scroll'], $mosaic];
        yield 'mosaic/stripsslider (no scroll theme)' => ['mosaic', 'stripsslider', ['scrolltheme' => 'disabled'], 'strips', self::hasClass('g-strips'), ['strips', 'strips-scroll'], $mosaic];
        yield 'mosaic/featuresslider (image background)' => ['mosaic', 'featuresslider', ['imagebackground' => 'enabled'], 'slideshow', self::hasClass('g-featuresslider-slideshow'), ['slideshow', 'slideshow2'], $mosaic];
        yield 'mosaic/featuresslider (image tag)' => ['mosaic', 'featuresslider', ['imagebackground' => 'disabled'], 'slideshow', self::hasClass('g-featuresslider-slideshow2'), ['slideshow', 'slideshow2'], $mosaic];

        foreach (['apogee', 'lilium'] as $theme) {
            yield "{$theme}/verticalmenu" => [$theme, 'verticalmenu', [], 'ml-menu', '@data-vertical-menu and contains(concat(" ", normalize-space(@class), " "), " menu ")', ['ml-menu'],
                ['assets/common/js/vertical-menu.js']];
        }

        foreach (['sideslide', 'elastic', 'bubble'] as $animation) {
            yield "kovana/slidingmenu ({$animation})" => ['kovana', 'slidingmenu', ['animation' => $animation], 'slidingmenu', 'contains(@class, "slidingmenu")', ['open-button', 'close-button', 'morph-shape'],
                ['themes/kovana/common/js/slidingmenu.init.js', 'themes/kovana/common/scss/kovana/particles/_slidingmenu.scss']];
        }
    }

    /**
     * @dataProvider particles
     * @param array<string, mixed> $attributes
     * @param list<string> $formerIds
     * @param list<string> $files
     */
    public function testTwoInstancesOnOnePageHaveUniqueIdsAndTheirOwnHooks(string $theme, string $particle, array $attributes, string $suffix, string $hook, array $formerIds, array $files): void
    {
        $renderer = $this->bootTheme('default', $theme);
        $html = '';
        foreach (["{$particle}-1", "{$particle}-2"] as $id) {
            $html .= $renderer->getContent(
                ['type' => 'particle', 'subtype' => $particle, 'id' => $id, 'attributes' => $attributes],
                ['content' => '<p>Page content</p>']
            )->toString();
        }
        self::assertStringNotContainsString('Error</strong> while rendering', $html);

        $ids = ThemeParticleMarkupTest::ids($html);
        self::assertSame([], array_values(array_unique(array_diff_assoc($ids, array_unique($ids)))), "Duplicate ids on a page with two {$theme}/{$particle} particles.\n{$html}");
        foreach ($formerIds as $former) {
            self::assertNotContains($former, $ids, "The fixed id \"{$former}\" is not used any more.");
        }

        $xpath = self::xpath($html);
        foreach (["{$particle}-1", "{$particle}-2"] as $id) {
            $root = $xpath->query("//*[@id='{$id}-{$suffix}'][{$hook}]");
            self::assertSame(1, $root->length, "Instance {$id}: the element #{$id}-{$suffix} has the hook the stylesheet / script selects ({$hook}).");
        }

        if ($particle === 'slidingmenu') {
            foreach (["{$particle}-1", "{$particle}-2"] as $id) {
                // The script finds each menu from its open button, the close button inside it.
                self::assertSame(1, $xpath->query("//button[@id='{$id}-open-button'][@data-slidingmenu-open='{$id}-slidingmenu']")->length, "{$id}: open button names its menu.");
                self::assertSame(1, $xpath->query("//*[@id='{$id}-slidingmenu']//button[contains(@class, 'close-button')][@id='{$id}-close-button']")->length, "{$id}: close button inside its menu.");
                if ($attributes['animation'] !== 'sideslide') {
                    self::assertSame(1, $xpath->query("//*[@id='{$id}-morph-shape']")->length, "{$id}: morph shape id.");
                }
            }

            // Each menu opens on its own: the open state (show-menu) is set on the menu and its
            // overlay, not on the page, and the stylesheet only reads it from the menu itself.
            $script = (string) file_get_contents(GENESIS_ROOT . '/themes/kovana/common/js/slidingmenu.init.js');
            self::assertStringNotContainsString('document.body.classList', $script, 'slidingmenu.init.js keeps the open state on the page body.');
            self::assertStringContainsString("container.classList.toggle('show-menu'", $script);
            $stylesheet = (string) file_get_contents(GENESIS_ROOT . '/themes/kovana/common/scss/kovana/particles/_slidingmenu.scss');
            self::assertDoesNotMatchRegularExpression('/\.show-menu\s+&/', $stylesheet, '_slidingmenu.scss reads the open state from an ancestor of the menu.');
            self::assertGreaterThan(10, preg_match_all('/&(\.menu-wrap)?\.show-menu\b/', $stylesheet));
        }

        // The stylesheet / script no longer selects the fixed ids.
        foreach ($files as $file) {
            $source = (string) file_get_contents(GENESIS_ROOT . '/' . $file);
            foreach ($formerIds as $former) {
                $quoted = preg_quote($former, '/');
                self::assertDoesNotMatchRegularExpression("/#{$quoted}(?![\\w-])|id=\"{$quoted}\"|getElementById\\(['\"]{$quoted}['\"]\\)/", $source, "{$file} selects the former fixed id \"{$former}\".");
            }
        }
    }

    private static function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    private static function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
