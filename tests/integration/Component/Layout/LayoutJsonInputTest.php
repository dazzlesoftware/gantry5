<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Layout;

use Genesis\Component\Layout\Layout;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The layout manager posts layouts as JSON, so nested attribute values
 * (responsive `columns`) arrive as objects instead of the arrays YAML gives.
 * Loading a preset with "keep particles" failed with
 * "Cannot use object of type stdClass as array".
 */
final class LayoutJsonInputTest extends IntegrationTestCase
{
    public function testColumnsFromJsonAreRebalancedLikeColumnsFromYaml(): void
    {
        $fromJson = new Layout('', $this->decode($this->section(['md' => 8], ['md' => 8])));
        $fromYaml = new Layout('', $this->decode($this->section(['md' => 8], ['md' => 8]), true));

        $fromJson->prepareColumns();
        $fromYaml->prepareColumns();

        self::assertSame([6, 6], $this->mdColumns($fromJson), 'Two md:8 blocks are rebalanced to 12.');
        self::assertSame($this->mdColumns($fromYaml), $this->mdColumns($fromJson));
    }

    public function testCopySectionsAcceptsPostedSectionsWithoutInheritOrChildren(): void
    {
        $preset = new Layout('', $this->decode($this->section(['md' => 6], ['md' => 6])));

        // As posted by the layout manager: a section without "inherit" or "children".
        $posted = $this->decode([['id' => 'header', 'type' => 'section', 'subtype' => 'header', 'title' => 'Header', 'attributes' => []]]);

        $leftover = $preset->copySections($posted);

        self::assertSame([], $leftover);
        $preset->prepareColumns();
        self::assertSame([], $this->mdColumns($preset), 'The posted (empty) section replaces the preset content.');
    }

    /**
     * @param array<string, int> $first
     * @param array<string, int> $second
     * @return list<array<string, mixed>>
     */
    private function section(array $first, array $second): array
    {
        return [[
            'id' => 'header',
            'type' => 'section',
            'subtype' => 'header',
            'title' => 'Header',
            'attributes' => [],
            'children' => [[
                'id' => 'grid-1',
                'type' => 'grid',
                'subtype' => 'grid',
                'attributes' => [],
                'children' => [
                    ['id' => 'block-1', 'type' => 'block', 'subtype' => 'block', 'attributes' => ['size' => 50, 'columns' => $first], 'children' => []],
                    ['id' => 'block-2', 'type' => 'block', 'subtype' => 'block', 'attributes' => ['size' => 50, 'columns' => $second], 'children' => []],
                ],
            ]],
        ]];
    }

    /**
     * Decode like the layout manager request (objects), or like the YAML reader
     * (items and attributes are objects, nested attribute values are arrays).
     */
    private function decode(array $items, bool $yamlStyle = false): array
    {
        $objects = json_decode((string) json_encode($items), false);
        if ($yamlStyle) {
            $walk = static function (array $items) use (&$walk): void {
                foreach ($items as $item) {
                    if (isset($item->attributes->columns)) {
                        $item->attributes->columns = (array) $item->attributes->columns;
                    }
                    $walk($item->children ?? []);
                }
            };
            $walk($objects);
        }

        return $objects;
    }

    /**
     * @return list<int>
     */
    private function mdColumns(Layout $layout): array
    {
        $columns = [];
        $walk = static function (array $items) use (&$walk, &$columns): void {
            foreach ($items as $item) {
                if (($item->type ?? '') === 'block' && isset($item->attributes->columns)) {
                    $columns[] = ((array) $item->attributes->columns)['md'] ?? null;
                }
                $walk($item->children ?? []);
            }
        };
        $walk($layout->toArray());

        return $columns;
    }
}
