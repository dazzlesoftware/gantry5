<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Admin;

/**
 * Text colour over a colour swatch (the admin colour fields): black or white, whichever contrasts more
 * with what is drawn under the text, by the WCAG 2 relative luminance and contrast ratio. A colour that
 * is not fully opaque is composited over the checkerboard the field is drawn on. Same rule as
 * platforms/common/application/utils/color-contrast.js, which updates the field when the colour changes.
 *
 * @package Genesis\Component\Admin
 */
class ColorContrast
{
    /** @var array<int, array{float, float, float}> The two squares of the checkerboard under the colour fields (%g-transparent-bg). */
    public const CHECKERBOARD = [[255.0, 255.0, 255.0], [202.0, 202.0, 202.0]];

    /** @var array<string, string> CSS named colours (CSS Color Module Level 4). */
    private const NAMED = [
        'aliceblue' => 'f0f8ff', 'antiquewhite' => 'faebd7', 'aqua' => '00ffff', 'aquamarine' => '7fffd4',
        'azure' => 'f0ffff', 'beige' => 'f5f5dc', 'bisque' => 'ffe4c4', 'black' => '000000',
        'blanchedalmond' => 'ffebcd', 'blue' => '0000ff', 'blueviolet' => '8a2be2', 'brown' => 'a52a2a',
        'burlywood' => 'deb887', 'cadetblue' => '5f9ea0', 'chartreuse' => '7fff00', 'chocolate' => 'd2691e',
        'coral' => 'ff7f50', 'cornflowerblue' => '6495ed', 'cornsilk' => 'fff8dc', 'crimson' => 'dc143c',
        'cyan' => '00ffff', 'darkblue' => '00008b', 'darkcyan' => '008b8b', 'darkgoldenrod' => 'b8860b',
        'darkgray' => 'a9a9a9', 'darkgreen' => '006400', 'darkgrey' => 'a9a9a9', 'darkkhaki' => 'bdb76b',
        'darkmagenta' => '8b008b', 'darkolivegreen' => '556b2f', 'darkorange' => 'ff8c00', 'darkorchid' => '9932cc',
        'darkred' => '8b0000', 'darksalmon' => 'e9967a', 'darkseagreen' => '8fbc8f', 'darkslateblue' => '483d8b',
        'darkslategray' => '2f4f4f', 'darkslategrey' => '2f4f4f', 'darkturquoise' => '00ced1',
        'darkviolet' => '9400d3', 'deeppink' => 'ff1493', 'deepskyblue' => '00bfff', 'dimgray' => '696969',
        'dimgrey' => '696969', 'dodgerblue' => '1e90ff', 'firebrick' => 'b22222', 'floralwhite' => 'fffaf0',
        'forestgreen' => '228b22', 'fuchsia' => 'ff00ff', 'gainsboro' => 'dcdcdc', 'ghostwhite' => 'f8f8ff',
        'gold' => 'ffd700', 'goldenrod' => 'daa520', 'gray' => '808080', 'green' => '008000',
        'greenyellow' => 'adff2f', 'grey' => '808080', 'honeydew' => 'f0fff0', 'hotpink' => 'ff69b4',
        'indianred' => 'cd5c5c', 'indigo' => '4b0082', 'ivory' => 'fffff0', 'khaki' => 'f0e68c',
        'lavender' => 'e6e6fa', 'lavenderblush' => 'fff0f5', 'lawngreen' => '7cfc00', 'lemonchiffon' => 'fffacd',
        'lightblue' => 'add8e6', 'lightcoral' => 'f08080', 'lightcyan' => 'e0ffff',
        'lightgoldenrodyellow' => 'fafad2', 'lightgray' => 'd3d3d3', 'lightgreen' => '90ee90',
        'lightgrey' => 'd3d3d3', 'lightpink' => 'ffb6c1', 'lightsalmon' => 'ffa07a', 'lightseagreen' => '20b2aa',
        'lightskyblue' => '87cefa', 'lightslategray' => '778899', 'lightslategrey' => '778899',
        'lightsteelblue' => 'b0c4de', 'lightyellow' => 'ffffe0', 'lime' => '00ff00', 'limegreen' => '32cd32',
        'linen' => 'faf0e6', 'magenta' => 'ff00ff', 'maroon' => '800000', 'mediumaquamarine' => '66cdaa',
        'mediumblue' => '0000cd', 'mediumorchid' => 'ba55d3', 'mediumpurple' => '9370db',
        'mediumseagreen' => '3cb371', 'mediumslateblue' => '7b68ee', 'mediumspringgreen' => '00fa9a',
        'mediumturquoise' => '48d1cc', 'mediumvioletred' => 'c71585', 'midnightblue' => '191970',
        'mintcream' => 'f5fffa', 'mistyrose' => 'ffe4e1', 'moccasin' => 'ffe4b5', 'navajowhite' => 'ffdead',
        'navy' => '000080', 'oldlace' => 'fdf5e6', 'olive' => '808000', 'olivedrab' => '6b8e23',
        'orange' => 'ffa500', 'orangered' => 'ff4500', 'orchid' => 'da70d6', 'palegoldenrod' => 'eee8aa',
        'palegreen' => '98fb98', 'paleturquoise' => 'afeeee', 'palevioletred' => 'db7093', 'papayawhip' => 'ffefd5',
        'peachpuff' => 'ffdab9', 'peru' => 'cd853f', 'pink' => 'ffc0cb', 'plum' => 'dda0dd',
        'powderblue' => 'b0e0e6', 'purple' => '800080', 'rebeccapurple' => '663399', 'red' => 'ff0000',
        'rosybrown' => 'bc8f8f', 'royalblue' => '4169e1', 'saddlebrown' => '8b4513', 'salmon' => 'fa8072',
        'sandybrown' => 'f4a460', 'seagreen' => '2e8b57', 'seashell' => 'fff5ee', 'sienna' => 'a0522d',
        'silver' => 'c0c0c0', 'skyblue' => '87ceeb', 'slateblue' => '6a5acd', 'slategray' => '708090',
        'slategrey' => '708090', 'snow' => 'fffafa', 'springgreen' => '00ff7f', 'steelblue' => '4682b4',
        'tan' => 'd2b48c', 'teal' => '008080', 'thistle' => 'd8bfd8', 'tomato' => 'ff6347', 'turquoise' => '40e0d0',
        'violet' => 'ee82ee', 'wheat' => 'f5deb3', 'white' => 'ffffff', 'whitesmoke' => 'f5f5f5',
        'yellow' => 'ffff00', 'yellowgreen' => '9acd32',
    ];

    /**
     * Whether black text contrasts more than white text with the colour, composited over each background
     * (the checkerboard by default); the text has to be readable on all of them. A value that is not a
     * colour draws nothing: the backgrounds show (black text on the checkerboard). On an opaque colour the
     * better of black and white always reaches 4.5:1 (WCAG AA).
     *
     * @param string|null $value A CSS colour.
     * @param array<int, array{float, float, float}> $backgrounds Opaque backgrounds as [r, g, b] (0..255).
     * @return bool
     */
    public static function prefersDarkText(?string $value, array $backgrounds = self::CHECKERBOARD): bool
    {
        $colour = self::parse($value) ?? [0.0, 0.0, 0.0, 0.0];

        $black = self::worstContrast([0.0, 0.0, 0.0], $colour, $backgrounds);

        return $black >= self::worstContrast([255.0, 255.0, 255.0], $colour, $backgrounds);
    }

    /**
     * Parses a CSS colour: hex with 3, 4, 6 or 8 digits, rgb()/rgba(), hsl()/hsla() (comma or space
     * separated), a named colour or "transparent".
     *
     * @param string|null $value
     * @return array{float, float, float, float}|null [r, g, b] 0..255 and the alpha 0..1, null when it is not a colour.
     */
    public static function parse(?string $value): ?array
    {
        $value = \strtolower(\trim((string) $value));
        if ($value === '') {
            return null;
        }
        if ($value === 'transparent') {
            return [0.0, 0.0, 0.0, 0.0];
        }
        if (isset(self::NAMED[$value])) {
            $value = '#' . self::NAMED[$value];
        }

        if (\preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value, $match)) {
            $hex = $match[1];
            if (\strlen($hex) <= 4) {
                $hex = \implode('', array_map(static fn (string $digit): string => $digit . $digit, str_split($hex)));
            }

            return [
                (float) hexdec(\substr($hex, 0, 2)),
                (float) hexdec(\substr($hex, 2, 2)),
                (float) hexdec(\substr($hex, 4, 2)),
                \strlen($hex) === 8 ? hexdec(\substr($hex, 6, 2)) / 255 : 1.0,
            ];
        }

        if (!\preg_match('/^(rgba?|hsla?)\((.*)\)$/', $value, $match)) {
            return null;
        }
        $parts = self::arguments($match[2]);
        if (\count($parts) !== 3 && \count($parts) !== 4) {
            return null;
        }
        $alpha = \count($parts) === 4 ? self::component($parts[3], 1) : 1.0;

        if ($match[1][0] === 'r') {
            $rgb = [self::component($parts[0], 255), self::component($parts[1], 255), self::component($parts[2], 255)];
        } elseif (
            \preg_match('/^([+-]?(?:\d+\.?\d*|\.\d+))(deg)?$/', $parts[0], $hue)
            && \substr($parts[1], -1) === '%'
            && \substr($parts[2], -1) === '%'
        ) {
            $s = self::component($parts[1], 100);
            $l = self::component($parts[2], 100);
            $rgb = $s === null || $l === null ? [null, null, null] : self::hsl2rgb((float) $hue[1], $s, $l);
        } else {
            return null;
        }

        if (\in_array(null, $rgb, true) || $alpha === null) {
            return null;
        }
        $clamp = static fn (float $v, float $max): float => \max(0.0, \min($max, $v));

        return [$clamp($rgb[0], 255), $clamp($rgb[1], 255), $clamp($rgb[2], 255), $clamp($alpha, 1)];
    }

    /**
     * WCAG relative luminance of an opaque [r, g, b] colour (0 black .. 1 white).
     *
     * @param array{float, float, float} $rgb
     * @return float
     */
    public static function luminance(array $rgb): float
    {
        $channel = static function (float $value): float {
            $value /= 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
    }

    /**
     * WCAG contrast ratio of two opaque [r, g, b] colours (1 .. 21).
     *
     * @param array{float, float, float} $first
     * @param array{float, float, float} $second
     * @return float
     */
    public static function contrastRatio(array $first, array $second): float
    {
        $a = self::luminance($first);
        $b = self::luminance($second);

        return (\max($a, $b) + 0.05) / (\min($a, $b) + 0.05);
    }

    /**
     * The colour drawn when [r, g, b, a] is painted over an opaque background (source-over).
     *
     * @param array{float, float, float, float} $colour
     * @param array{float, float, float} $background
     * @return array{float, float, float}
     */
    public static function composite(array $colour, array $background): array
    {
        $a = $colour[3];

        return [
            $colour[0] * $a + $background[0] * (1 - $a),
            $colour[1] * $a + $background[1] * (1 - $a),
            $colour[2] * $a + $background[2] * (1 - $a),
        ];
    }

    /**
     * @param array{float, float, float} $text
     * @param array{float, float, float, float} $colour
     * @param array<int, array{float, float, float}> $backgrounds
     */
    private static function worstContrast(array $text, array $colour, array $backgrounds): float
    {
        $worst = INF;
        foreach ($backgrounds as $background) {
            $worst = \min($worst, self::contrastRatio($text, self::composite($colour, $background)));
        }

        return $worst;
    }

    /**
     * The arguments of rgb()/hsl(): comma separated ("1, 2, 3, .5") or space separated ("1 2 3 / .5").
     *
     * @return string[]
     */
    private static function arguments(string $body): array
    {
        $body = \trim($body);
        if (\strpos($body, ',') !== false) {
            return array_map('trim', explode(',', $body));
        }
        $split = explode('/', $body);
        $parts = preg_split('/\s+/', \trim($split[0])) ?: [];
        if (\count($split) > 1) {
            $parts[] = \trim(\implode('/', \array_slice($split, 1)));
        }

        return $parts;
    }

    /**
     * A number, or a percentage of $full ("50%" of 255 is 127.5); null when it is neither.
     */
    private static function component(string $value, float $full): ?float
    {
        if (!\preg_match('/^([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)(%?)$/', $value, $match)) {
            return null;
        }

        return $match[2] === '%' ? (float) $match[1] * $full / 100 : (float) $match[1];
    }

    /**
     * @return array{float, float, float}
     */
    private static function hsl2rgb(float $h, float $s, float $l): array
    {
        $h = fmod(fmod($h, 360) + 360, 360);
        $s = \max(0.0, \min(100.0, $s)) / 100;
        $l = \max(0.0, \min(100.0, $l)) / 100;
        $a = $s * \min($l, 1 - $l);
        $f = static function (int $n) use ($h, $l, $a): float {
            $k = fmod($n + $h / 30, 12);

            return 255 * ($l - $a * \max(-1, \min($k - 3, 9 - $k, 1)));
        };

        return [$f(0), $f(8), $f(4)];
    }
}
