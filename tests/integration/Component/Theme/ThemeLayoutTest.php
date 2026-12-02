<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Preparing the layout for the page (ThemeTrait::segments()): particles are rendered,
 * empty particles, sections and blocks are removed, the remaining blocks fill the row
 * again and sections in rows of fixed blocks only are kept (sticky).
 */
final class ThemeLayoutTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump([
            'version' => 3,
            'preset' => ['name' => 'test'],
            'layout' => [
                '/container-main/' => [[
                    ['sidebar 3' => []],
                    ['mainbar 6' => [['custom-1001'], ['custom-1003'], ['custom-1004'], ['spacer-1005']]],
                    ['aside 3' => [['custom-1002']]],
                ]],
                '/container-top/' => [[
                    ['left 6' => []],
                    ['right 6' => []],
                ]],
                '/container-bottom/' => [[
                    ['first 4' => [['custom-1006']]],
                    ['second 8' => [['custom-1007']]],
                ]],
                // Blocks without a width.
                '/container-auto/' => [[
                    ['one' => [['custom-1008']]],
                    ['two' => [['custom-1009']]],
                ]],
                'empty' => [],
            ],
            'structure' => [
                'aside' => ['block' => ['fixed' => '1']],
                'left' => ['block' => ['fixed' => '1']],
                'right' => ['block' => ['fixed' => '1']],
            ],
            'content' => [
                'custom-1001' => ['attributes' => ['html' => '<p>Main</p>']],
                'custom-1002' => ['attributes' => ['html' => '<p>Aside</p>']],
                // Renders nothing: removed.
                'custom-1003' => ['attributes' => ['html' => '']],
                // Rendered later (e.g. the page content of some platforms): kept without content.
                'custom-1004' => ['attributes' => ['html' => '@@DEFERRED@@']],
                'custom-1006' => ['attributes' => ['html' => '<p>First</p>']],
                'custom-1007' => ['attributes' => ['html' => '<p>Second</p>']],
                'custom-1008' => ['attributes' => ['html' => '<p>One</p>']],
                'custom-1009' => ['attributes' => ['html' => '<p>Two</p>']],
            ],
        ], 8));
    }

    public function testEmptyPartsAreRemovedAndBlocksFillTheRow(): void
    {
        $theme = $this->bootTheme();
        $segments = $theme->segments();

        // Prepared once.
        $theme->prepare();
        self::assertSame($segments, $theme->segments());

        // Empty section without children: removed.
        self::assertNull($this->find($segments, 'empty'));

        // The empty sidebar block is removed; the main block takes its columns (fixed blocks keep theirs).
        self::assertNull($this->find($segments, 'sidebar'));
        $main = $this->parentOf($segments, 'mainbar');
        self::assertSame(9, $main->attributes->columns['xs']);
        $aside = $this->parentOf($segments, 'aside');
        self::assertSame(3, $aside->attributes->columns['xs']);

        // Rendered particles.
        self::assertStringContainsString('<p>Main</p>', $this->find($segments, 'custom-1001')->content);
        self::assertStringContainsString('<p>Aside</p>', $this->find($segments, 'custom-1002')->content);
        self::assertNull($this->find($segments, 'custom-1003'));
        $deferred = $this->find($segments, 'custom-1004');
        self::assertNotNull($deferred);
        self::assertNull($deferred->content);
        self::assertNotNull($this->find($segments, 'spacer-1005'));

        // Rows that already fill 12 columns are kept as they are.
        self::assertSame(4, $this->parentOf($segments, 'first')->attributes->columns['xs']);
        self::assertSame(8, $this->parentOf($segments, 'second')->attributes->columns['xs']);

        // Blocks without a width share the row.
        self::assertSame(6, $this->parentOf($segments, 'one')->attributes->columns['xs']);
        self::assertSame(6, $this->parentOf($segments, 'two')->attributes->columns['xs']);
    }

    public function testSectionsInRowsOfFixedBlocksAreSticky(): void
    {
        $segments = $this->bootTheme()->segments();

        foreach (['left', 'right'] as $id) {
            $section = $this->find($segments, $id);
            self::assertNotNull($section, "{$id} is kept although it is empty.");
            self::assertSame(1, $section->attributes->sticky);
        }
    }

    /**
     * @param array<int|string, mixed> $items
     */
    private function find(array $items, string $id): ?object
    {
        foreach ($items as $item) {
            if (!is_object($item)) {
                continue;
            }
            if ($item->id === $id) {
                return $item;
            }
            if (!empty($item->children) && ($found = $this->find($item->children, $id))) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param array<int|string, mixed> $items
     */
    private function parentOf(array $items, string $id): ?object
    {
        foreach ($items as $item) {
            if (!is_object($item) || empty($item->children)) {
                continue;
            }
            foreach ($item->children as $child) {
                if (is_object($child) && $child->id === $id) {
                    return $item;
                }
            }
            if ($found = $this->parentOf($item->children, $id)) {
                return $found;
            }
        }

        return null;
    }
}
