<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Particles\Output\RenderedParticle;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Content Tabs (theme particle): panel ids are prefixed with the particle id.
 *
 * They were "g-contenttabs-item-<n>" in ten themes: two Content Tabs particles on one
 * page (nectarion home, particles_1, particles_3 presets) had duplicate ids, and the
 * tabs of the second particle opened the panels of the first.
 *
 * @group theme-particles
 */
final class ThemeContentTabsTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/contenttabs.html.twig') ?: [] as $template) {
            $theme = basename(dirname($template, 3));
            yield "{$theme}/contenttabs-ids" => [$theme];
        }
    }

    /**
     * @dataProvider themes
     */
    public function testTwoParticlesOnOnePageHaveDistinctPanelIds(string $theme): void
    {
        $renderer = $this->bootTheme('default', $theme);
        $items = [['title' => 'One', 'content' => 'First'], ['title' => 'Two', 'content' => 'Second']];

        $html = '';
        $scripts = [];
        foreach (['contenttabs-1111', 'contenttabs-2222'] as $id) {
            $block = $renderer->getContent(['type' => 'particle', 'subtype' => 'contenttabs', 'id' => $id, 'attributes' => ['items' => $items]]);
            $html .= $block->toString();
            $scripts[$id] = implode(' ', (new RenderedParticle('', $block, $id))->inlineScripts('footer'));
        }
        $page = new RenderedParticle($html, new \Genesis\Component\Content\Block\HtmlBlock(), 'page');

        $ids = array_map(static fn (\DOMElement $e): string => $e->getAttribute('id'), $page->all('//*[@id]'));
        self::assertSame(array_unique($ids), $ids, 'Element ids are unique on the page.');

        foreach (['contenttabs-1111', 'contenttabs-2222'] as $id) {
            // The container the tab script works in ("g-contenttabs-<id>" or "<id>", depending on the theme).
            $container = "//div[@id='{$id}-particle']//div[contains(concat(' ', @class, ' '), ' g-contenttabs-container ')]";
            self::assertSame(1, $page->count($container), $id);
            $script = $scripts[$id];
            $containerId = $page->one($container)->getAttribute('id');
            if ($script !== '') {
                self::assertStringContainsString("getElementById('{$containerId}')", $script, 'The tab script finds its container.');
            }
            $links = $page->all("{$container}//a[contains(@class, 'g-contenttabs-tab')]");
            self::assertCount(2, $links, $id);
            foreach ($links as $link) {
                $target = substr($link->getAttribute('href'), 1);
                self::assertSame(1, $page->count("{$container}//*[@id='{$target}']"), "{$id}: tab {$target} opens a panel of its own particle.");
            }
        }
    }
}
