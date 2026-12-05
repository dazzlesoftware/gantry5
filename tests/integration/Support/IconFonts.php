<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

/**
 * Which loaded web font draws an icon glyph (a Private Use Area character) of a page, as a browser chooses it.
 *
 * The fonts are the @font-face rules of the page's stylesheets. For each family of the computed font-family list
 * in turn, the faces of the family whose font-weight matches the computed weight best (CSS Fonts 4 font matching;
 * faces of the same weight form one composite font, split by unicode-range) are asked for the character; the first
 * face that has it draws it. When none has it the browser draws the next family's glyph or, at the end of the list,
 * an empty box ("tofu"), which is what the checks report.
 *
 * Whether a face has a character:
 * - a face with a unicode-range: the characters of its range (Font Awesome's version 4 faces, whose files map the
 *   old codepoints as second codepoints of their icons);
 * - else the character map of its font file, when the file (or a TrueType file of the same name beside it) is in
 *   the repository: the theme's fonts (themes/<theme>/common/fonts), Font Awesome 5 and 6
 *   (assets/common/webfonts);
 * - Font Awesome 7 (WOFF2 files only): the codepoints of the icons of the file's style (the icon picker's list,
 *   src/classes/Genesis/Admin/Controller/Json/Icons/FontAwesome7.php, and the codepoints of
 *   assets/common/css/font-awesome7-all.min.css). Font Awesome Free's regular face (weight 400) has a few hundred
 *   icons, the solid face (900) all of them: a Font Awesome family at weight 400 draws most icons as boxes;
 * - another file: an icon font (family or file named "icon", "awesome", "glyph" or "symbol") is taken to have
 *   every character, a text font none.
 */
final class IconFonts
{
    /** @var array<string, array<int, true>|null> font file => icon codepoints (null: unknown) */
    private static array $coverage = [];

    /** Empties the cache (IntegrationTestCase::tearDownAfterClass(): it is shared by the tests of a class only). */
    public static function clearCache(): void
    {
        self::$coverage = [];
    }

    /** @var array<string, list<array{weights: array{0: int, 1: int}, range: ?list<array{0: int, 1: int}>, src: string, icons: bool}>> lower-case family => faces in definition order */
    private array $faces = [];

    /**
     * @param list<string> $stylesheets the CSS texts of the page
     */
    public function __construct(array $stylesheets)
    {
        foreach ($stylesheets as $css) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
            preg_match_all('/@font-face\s*\{([^}]*)\}/i', $css, $rules);
            foreach ($rules[1] as $block) {
                $descriptors = [];
                foreach (explode(';', $block) as $declaration) {
                    $colon = strpos($declaration, ':');
                    if ($colon !== false) {
                        $descriptors[strtolower(trim(substr($declaration, 0, $colon)))] = trim(substr($declaration, $colon + 1));
                    }
                }
                $family = strtolower(trim($descriptors['font-family'] ?? '', " \t\n\r\"'"));
                if ($family === '' || !isset($descriptors['src'])) {
                    continue;
                }
                $this->faces[$family][] = [
                    'weights' => self::weights($descriptors['font-weight'] ?? 'normal'),
                    'range' => isset($descriptors['unicode-range']) ? self::ranges($descriptors['unicode-range']) : null,
                    'src' => $descriptors['src'],
                    'icons' => (bool) preg_match('/icon|awesome|glyph|symbol/i', $family . ' ' . $descriptors['src']),
                ];
            }
        }
    }

    /**
     * The icon glyphs (Private Use Area characters) of a text that no loaded font draws with this font-family list
     * and weight.
     *
     * @param list<string> $families lower-case family names
     * @return list<int> codepoints
     */
    public function missing(string $text, array $families, int $weight): array
    {
        $missing = [];
        foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
            $codepoint = (int) mb_ord($character, 'UTF-8');
            if (!self::isIcon($codepoint)) {
                continue;
            }
            foreach ($families as $family) {
                foreach ($this->matching($family, $weight) as $face) {
                    if (self::has($face, $codepoint)) {
                        continue 3;
                    }
                }
            }
            $missing[] = $codepoint;
        }

        return $missing;
    }

    /** Private Use Area (icon fonts put their glyphs there). */
    public static function isIcon(int $codepoint): bool
    {
        return ($codepoint >= 0xE000 && $codepoint <= 0xF8FF) || $codepoint >= 0xF0000;
    }

    /**
     * The faces of a family with the weight that font matching chooses for the wanted weight.
     *
     * @return list<array{weights: array{0: int, 1: int}, range: ?list<array{0: int, 1: int}>, src: string, icons: bool}>
     */
    private function matching(string $family, int $weight): array
    {
        $faces = $this->faces[$family] ?? [];
        if ($faces === []) {
            return [];
        }
        // Distance of a face's weight (range) from the wanted weight, in CSS Fonts 4 order: a range that contains
        // it first; for 400-500 heavier up to 500, then lighter, then heavier; below 400 lighter, then heavier;
        // above 500 heavier, then lighter.
        $rank = static function (array $weights) use ($weight): float {
            [$low, $high] = $weights;
            if ($low <= $weight && $weight <= $high) {
                return 0.0;
            }
            if ($weight >= 400 && $weight <= 500) {
                if ($low > $weight && $low <= 500) {
                    return $low - $weight;
                }

                return $high < $weight ? 1000 + $weight - $high : 2000 + $low - $weight;
            }
            if ($weight < 400) {
                return $high < $weight ? $weight - $high : 1000 + $low - $weight;
            }

            return $low > $weight ? $low - $weight : 1000 + $weight - $high;
        };
        $best = min(array_map(static fn (array $face): float => $rank($face['weights']), $faces));

        // The last defined face is asked first.
        return array_reverse(array_values(array_filter($faces, static fn (array $face): bool => $rank($face['weights']) === $best)));
    }

    /**
     * @param array{weights: array{0: int, 1: int}, range: ?list<array{0: int, 1: int}>, src: string, icons: bool} $face
     */
    private static function has(array $face, int $codepoint): bool
    {
        if ($face['range'] !== null) {
            foreach ($face['range'] as [$low, $high]) {
                if ($low <= $codepoint && $codepoint <= $high) {
                    return true;
                }
            }

            return false;
        }
        $coverage = self::coverage($face['src']);

        return $coverage !== null ? isset($coverage[$codepoint]) : $face['icons'];
    }

    /**
     * The icon codepoints of the font file of a face (its src descriptor), null when the file is not known.
     *
     * @return array<int, true>|null
     */
    private static function coverage(string $src): ?array
    {
        if (array_key_exists($src, self::$coverage)) {
            return self::$coverage[$src];
        }
        self::$coverage[$src] = null;
        preg_match_all('/url\(\s*[\'"]?([^\'")?#]+)/i', $src, $urls);
        foreach ($urls[1] as $url) {
            if (preg_match('#(?:^|/)(themes/.+)$#', $url, $m)) {
                $file = GENESIS_ROOT . '/' . $m[1];
            } elseif (preg_match('#(?:^|/)webfonts/(.+)$#', $url, $m)) {
                $file = GENESIS_ROOT . '/assets/common/webfonts/' . $m[1];
            } else {
                continue;
            }
            $truetype = (string) preg_replace('/\.\w+$/', '.ttf', $file);
            if (is_file($truetype)) {
                return self::$coverage[$src] = self::truetype((string) file_get_contents($truetype));
            }
            if (preg_match('#webfonts/fa7/fa-(solid-900|regular-400|brands-400)\.#', $url, $m)) {
                return self::$coverage[$src] = self::fontAwesome7(['solid-900' => 'fas', 'regular-400' => 'far', 'brands-400' => 'fab'][$m[1]]);
            }
        }

        return null;
    }

    /**
     * The icon codepoints of a TrueType/OpenType font (its Unicode character map, formats 4 and 12).
     *
     * @return array<int, true>
     */
    private static function truetype(string $font): array
    {
        $u16 = static fn (int $offset): int => (int) unpack('n', $font, $offset)[1];
        $u32 = static fn (int $offset): int => (int) unpack('N', $font, $offset)[1];
        $cmap = null;
        for ($i = 0, $tables = $u16(4); $i < $tables; $i++) {
            if (substr($font, 12 + 16 * $i, 4) === 'cmap') {
                $cmap = $u32(12 + 16 * $i + 8);
            }
        }
        if ($cmap === null) {
            return [];
        }
        // The best Unicode subtable: full repertoire (format 12) before the BMP (format 4).
        $subtables = [];
        for ($i = 0, $count = $u16($cmap + 2); $i < $count; $i++) {
            $record = $cmap + 4 + 8 * $i;
            $offset = $cmap + $u32($record + 4);
            $subtables[$u16($offset)] ??= $offset;
        }
        $codepoints = [];
        if (isset($subtables[12])) {
            $table = $subtables[12];
            for ($i = 0, $groups = $u32($table + 12); $i < $groups; $i++) {
                $group = $table + 16 + 12 * $i;
                for ($c = max($u32($group), 0xE000), $end = $u32($group + 4); $c <= $end; $c++) {
                    if (self::isIcon($c)) {
                        $codepoints[$c] = true;
                    }
                }
            }

            return $codepoints;
        }
        if (isset($subtables[4])) {
            $table = $subtables[4];
            $segments = $u16($table + 6) >> 1;
            $ends = $table + 14;
            $starts = $ends + 2 * $segments + 2;
            $deltas = $starts + 2 * $segments;
            $rangeOffsets = $deltas + 2 * $segments;
            for ($s = 0; $s < $segments; $s++) {
                $end = $u16($ends + 2 * $s);
                $start = $u16($starts + 2 * $s);
                $delta = $u16($deltas + 2 * $s);
                $rangeOffset = $u16($rangeOffsets + 2 * $s);
                for ($c = max($start, 0xE000); $c <= min($end, 0xF8FF); $c++) {
                    $glyph = $rangeOffset === 0 ? ($c + $delta) & 0xFFFF : $u16($rangeOffsets + 2 * $s + $rangeOffset + 2 * ($c - $start));
                    if ($rangeOffset !== 0 && $glyph !== 0) {
                        $glyph = ($glyph + $delta) & 0xFFFF;
                    }
                    if ($glyph !== 0) {
                        $codepoints[$c] = true;
                    }
                }
            }
        }

        return $codepoints;
    }

    /**
     * The codepoints of the icons of a Font Awesome 7 style (fas, far, fab).
     *
     * @return array<int, true>
     */
    private static function fontAwesome7(string $style): array
    {
        $css = (string) file_get_contents(GENESIS_ROOT . '/assets/common/css/font-awesome7-all.min.css');
        $list = (string) file_get_contents(GENESIS_ROOT . '/src/classes/Genesis/Admin/Controller/Json/Icons/FontAwesome7.php');

        // Icon name => codepoint: ".fa-name{--fa:"\f107"}", with selector lists for aliases.
        $codepoints = [];
        preg_match_all('/([^{}]+)\{--fa:\s*"\\\\([0-9a-f]{4,6})/i', $css, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selectors, $hex]) {
            preg_match_all('/\.fa-([a-z0-9-]+)/', $selectors, $names);
            foreach ($names[1] as $icon) {
                $codepoints[$icon] ??= (int) hexdec($hex);
            }
        }
        $coverage = [];
        preg_match_all("/'{$style} fa-([a-z0-9-]+)'/", $list, $icons);
        foreach ($icons[1] as $icon) {
            if (isset($codepoints[$icon])) {
                $coverage[$codepoints[$icon]] = true;
            }
        }

        return $coverage;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function weights(string $value): array
    {
        $values = array_map(
            static fn (string $weight): int => match (strtolower($weight)) {
                'normal' => 400,
                'bold' => 700,
                default => (int) $weight,
            },
            preg_split('/\s+/', trim($value)) ?: ['normal']
        );

        return [min($values), max($values)];
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private static function ranges(string $value): array
    {
        $ranges = [];
        foreach (explode(',', $value) as $range) {
            $range = strtolower(trim($range));
            if (!preg_match('/^u\+([0-9a-f?]+)(?:-([0-9a-f]+))?$/', $range, $m)) {
                continue;
            }
            $low = (int) hexdec(str_replace('?', '0', $m[1]));
            $high = isset($m[2]) ? (int) hexdec($m[2]) : (int) hexdec(str_replace('?', 'f', $m[1]));
            $ranges[] = [$low, $high];
        }

        return $ranges;
    }
}
