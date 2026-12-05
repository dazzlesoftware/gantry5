<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Layout;

use Genesis\Component\Layout\Version\Format3;
use PHPUnit\Framework\TestCase;

/**
 * Layout format 3 stores the Bootstrap span (1-12) of each block in the compact layout key.
 *
 * Regression: storeColumns() was called on the list of sections (which has no type) and recursed
 * over a copy of the children, so no block got a span: a block without a span was saved as span 1,
 * a span over 12 as "12", and blocks with a width in percent only lost their width.
 */
final class Format3Test extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function blocks(): iterable
    {
        // [block attributes, expected compact layout entry of the particle]
        yield 'span 6' => [['columns' => ['xs' => 6]], 'logo-1 6'];
        yield 'full width' => [['columns' => ['xs' => 12]], 'logo-1'];
        yield 'no span: full width' => [[], 'logo-1'];
        yield 'span 0: full width' => [['columns' => ['xs' => 0]], 'logo-1'];
        yield 'span over 12: 12' => [['columns' => ['xs' => 15]], 'logo-1'];
        yield 'width in percent only' => [['size' => 50], 'logo-1 6'];
        yield 'percent and span: the span' => [['size' => 50, 'columns' => ['xs' => 4]], 'logo-1 4'];
        yield 'tiny percent: at least 1' => [['size' => 1], 'logo-1 1'];
    }

    /**
     * @dataProvider blocks
     * @param array<string, mixed> $attributes
     */
    public function testBlockSpans(array $attributes, string $expected): void
    {
        $stored = (new Format3())->store(['name' => 'test'], [$this->section([$this->block($attributes, 'logo-1')])]);

        self::assertSame(3, $stored['version']);
        self::assertSame([[$expected]], $stored['layout']['header'] ?? null, 'Compact layout: ' . json_encode($stored['layout']));
    }

    public function testNestedBlocksGetTheirSpans(): void
    {
        $inner = ['id' => 'block-inner', 'type' => 'block', 'subtype' => false, 'attributes' => ['size' => 25], 'children' => [
            ['id' => 'logo-2', 'type' => 'particle', 'subtype' => 'logo', 'title' => 'Logo', 'attributes' => [], 'children' => []],
        ]];
        $container = ['id' => 'block-outer', 'type' => 'block', 'subtype' => false, 'attributes' => ['columns' => ['xs' => 15]], 'children' => [
            ['id' => 'grid-inner', 'type' => 'grid', 'subtype' => false, 'attributes' => [], 'children' => [$inner]],
        ]];

        $stored = (new Format3())->store(['name' => 'test'], [$this->section([$container])]);
        $json = json_encode($stored);

        self::assertStringContainsString('"logo-2 3"', $json, 'The inner block (25 %) is span 3: ' . $json);
        self::assertStringNotContainsString('15', $json, 'The outer span is limited to 12.');
    }

    public function testTheStoredLayoutLoadsWithTheSameSpans(): void
    {
        $stored = (new Format3())->store(['name' => 'test'], [$this->section([
            $this->block(['columns' => ['xs' => 8]], 'logo-1'),
            $this->block(['size' => 33.3], 'logo-2'),
        ])]);

        $loaded = (new Format3($stored))->load();
        $spans = [];
        $walk = static function ($item) use (&$walk, &$spans): void {
            if (($item->type ?? null) === 'block') {
                $child = $item->children[0] ?? null;
                $spans[$child->id ?? '?'] = $item->attributes->columns['xs'] ?? null;
            }
            foreach ($item->children ?? [] as $next) {
                $walk($next);
            }
        };
        foreach ($loaded as $key => $item) {
            if ($key !== 'preset') {
                $walk($item);
            }
        }

        self::assertSame(['logo-1' => 8, 'logo-2' => 4], $spans);
    }

    /**
     * The Bootstrap settings of the layout manager (row gutters and alignment, column sizing,
     * offsets, order and alignment) are saved with the layout and come back unchanged.
     */
    public function testRowAndColumnLayoutSettingsSurviveStoreAndLoad(): void
    {
        $column = ['columns' => ['xs' => 6, 'lg' => 4], 'sizing' => ['md' => 'auto'], 'offset' => ['lg' => 2], 'order' => ['xs' => 'last', 'md' => 1], 'align' => 'center'];
        $row = ['gutter' => ['x' => 2, 'y' => 4], 'justify' => 'between', 'align' => 'end', 'class' => 'my-row'];
        $section = $this->section([$this->block($column, 'logo-1'), $this->block(['columns' => ['xs' => 6]], 'logo-2')]);
        $section['children'][0]['attributes'] = $row;

        $stored = (new Format3())->store(['name' => 'test'], [$section]);
        $loaded = (new Format3($stored))->load();

        $grid = $loaded[0]->children[0];
        self::assertSame('grid', $grid->type);
        $attributes = json_decode((string) json_encode($grid->attributes), true);
        self::assertSame($row, array_intersect_key($attributes, $row), 'Row: ' . json_encode($stored));

        $block = json_decode((string) json_encode($grid->children[0]->attributes), true);
        self::assertSame(6, $block['columns']['xs']);
        self::assertSame(4, $block['columns']['lg']);
        foreach (['sizing', 'offset', 'order', 'align'] as $key) {
            self::assertSame($column[$key], $block[$key] ?? null, $key . ': ' . json_encode($stored));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<string, mixed>
     */
    private function section(array $blocks): array
    {
        return ['id' => 'header', 'type' => 'section', 'subtype' => false, 'title' => 'Header', 'attributes' => [], 'children' => [
            ['id' => 'grid-1', 'type' => 'grid', 'subtype' => false, 'attributes' => [], 'children' => $blocks],
        ]];
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function block(array $attributes, string $particle): array
    {
        return ['id' => 'block-' . $particle, 'type' => 'block', 'subtype' => false, 'attributes' => $attributes, 'children' => [
            ['id' => $particle, 'type' => 'particle', 'subtype' => 'logo', 'title' => 'Logo', 'attributes' => [], 'children' => []],
        ]];
    }
}
