<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Layout\Version;

/**
 * Bootstrap column based compact layout format.
 *
 * Format 3 keeps Format 2's compact YAML structure, but the number appended
 * to a block is a Bootstrap span from 1 to 12 instead of a percentage. The
 * runtime uses the responsive `columns` map directly.
 */
class Format3 extends CompactFormat
{
    /**
     * @return array
     */
    public function load(): array
    {
        $result = parent::load();

        foreach ($result as $key => $item) {
            if ($key === 'preset') {
                continue;
            }

            $this->loadColumns($item);
        }

        return $result;
    }

    /**
     * @param array $preset
     * @param array $structure
     * @return array
     */
    public function store(array $preset, array $structure): array
    {
        $structure = json_decode(json_encode($structure), true);
        // The structure is a list of sections (regression: the list itself was passed, which has no
        // type, so no block got its span: an empty span was saved as 1 and one over 12 as "12").
        foreach ($structure as &$section) {
            if (is_array($section)) {
                $this->storeColumns($section);
            }
        }
        unset($section);

        $result = parent::store($preset, $structure);
        $result['version'] = 3;

        return $result;
    }

    /**
     * Convert compact v3 spans into runtime column maps.
     *
     * @param object $item
     * @return void
     */
    protected function loadColumns(object $item): void
    {
        if (!is_object($item)) {
            return;
        }

        if ($item->type === 'block') {
            $existing = isset($item->attributes->columns)
                ? (array) $item->attributes->columns
                : [];
            $span = !empty($existing['xs']) ? (int) $existing['xs'] : 12;
            $span = \max(1, \min(12, $span));

            $existing['xs'] = $span;
            $item->attributes->columns = $existing;
        }

        foreach ($item->children ?? [] as $child) {
            $this->loadColumns($child);
        }
    }

    /**
     * Replace runtime percentages with compact v3 spans before Format 2's
     * serializer embeds them into layout strings.
     *
     * @param array $item
     * @return void
     */
    protected function storeColumns(array &$item): void
    {
        if (($item['type'] ?? null) === 'block') {
            $xs = $item['attributes']['columns']['xs'] ?? null;
            $size = $item['attributes']['size'] ?? null;
            if (\is_numeric($xs) && (int) $xs > 0) {
                $span = (int) $xs;
            } elseif (\is_numeric($size) && (float) $size > 0) {
                // A block without a span (older layouts): its width in percent.
                $span = (int) round((float) $size * 12 / 100);
            } else {
                $span = 12;
            }
            $span = \max(1, \min(12, $span));

            if (!isset($item['attributes']) || !is_array($item['attributes'])) {
                $item['attributes'] = [];
            }
            if (!isset($item['attributes']['columns']) || !is_array($item['attributes']['columns'])) {
                $item['attributes']['columns'] = [];
            }
            $item['attributes']['columns']['xs'] = $span;
        }

        // By reference on the item itself: `$item['children'] ?? []` would loop over a copy.
        if (isset($item['children']) && is_array($item['children'])) {
            foreach ($item['children'] as &$child) {
                if (is_array($child)) {
                    $this->storeColumns($child);
                }
            }
            unset($child);
        }
    }

    /**
     * Format 3 embeds the Bootstrap xs span, not a percentage.
     *
     * @param array $attributes
     * @return int|null
     */
    protected function getCompactWidth(array $attributes): ?int
    {
        $span = (int) ($attributes['columns']['xs'] ?? 12);

        return $span === 12 ? null : \max(1, \min(12, $span));
    }
}
