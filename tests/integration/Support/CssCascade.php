<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

/**
 * A small CSS cascade for colour checks of rendered pages, in PHP (no browser).
 *
 * It parses stylesheets (the compiled CSS of a page) and computes, for an element of a DOMDocument, its text
 * colour, its submenu indicator colour (::before/::after glyph or border caret) and the background behind it
 * (the background colours of the element and its ancestors, composited). It implements what the colour checks
 * need: selectors (type, id, class, attribute, :not/:is/:where/:has, structural and state pseudo-classes, the
 * four combinators, pseudo-elements), specificity, !important, source order, inheritance, custom properties
 * with var() fallbacks, the background, border and font shorthands, opacity, the font family and weight of the
 * text of ::before/::after (pseudoTexts, for the icon font checks), and @media for one viewport width. A state
 * (:hover) is given as a set of elements. Layout is not computed: the background of an element is the one of
 * its ancestors in the document, which is what a dropdown or an offcanvas panel shows when it paints its own
 * background (the checks require that, see ThemeMenuContrastTest).
 */
final class CssCascade
{
    private const NAMED = [
        'aliceblue' => 'f0f8ff', 'antiquewhite' => 'faebd7', 'aqua' => '00ffff', 'aquamarine' => '7fffd4', 'azure' => 'f0ffff',
        'beige' => 'f5f5dc', 'bisque' => 'ffe4c4', 'black' => '000000', 'blanchedalmond' => 'ffebcd', 'blue' => '0000ff',
        'blueviolet' => '8a2be2', 'brown' => 'a52a2a', 'burlywood' => 'deb887', 'cadetblue' => '5f9ea0', 'chartreuse' => '7fff00',
        'chocolate' => 'd2691e', 'coral' => 'ff7f50', 'cornflowerblue' => '6495ed', 'cornsilk' => 'fff8dc', 'crimson' => 'dc143c',
        'cyan' => '00ffff', 'darkblue' => '00008b', 'darkcyan' => '008b8b', 'darkgoldenrod' => 'b8860b', 'darkgray' => 'a9a9a9',
        'darkgreen' => '006400', 'darkgrey' => 'a9a9a9', 'darkkhaki' => 'bdb76b', 'darkmagenta' => '8b008b', 'darkolivegreen' => '556b2f',
        'darkorange' => 'ff8c00', 'darkorchid' => '9932cc', 'darkred' => '8b0000', 'darksalmon' => 'e9967a', 'darkseagreen' => '8fbc8f',
        'darkslateblue' => '483d8b', 'darkslategray' => '2f4f4f', 'darkslategrey' => '2f4f4f', 'darkturquoise' => '00ced1',
        'darkviolet' => '9400d3', 'deeppink' => 'ff1493', 'deepskyblue' => '00bfff', 'dimgray' => '696969', 'dimgrey' => '696969',
        'dodgerblue' => '1e90ff', 'firebrick' => 'b22222', 'floralwhite' => 'fffaf0', 'forestgreen' => '228b22', 'fuchsia' => 'ff00ff',
        'gainsboro' => 'dcdcdc', 'ghostwhite' => 'f8f8ff', 'gold' => 'ffd700', 'goldenrod' => 'daa520', 'gray' => '808080',
        'green' => '008000', 'greenyellow' => 'adff2f', 'grey' => '808080', 'honeydew' => 'f0fff0', 'hotpink' => 'ff69b4',
        'indianred' => 'cd5c5c', 'indigo' => '4b0082', 'ivory' => 'fffff0', 'khaki' => 'f0e68c', 'lavender' => 'e6e6fa',
        'lavenderblush' => 'fff0f5', 'lawngreen' => '7cfc00', 'lemonchiffon' => 'fffacd', 'lightblue' => 'add8e6', 'lightcoral' => 'f08080',
        'lightcyan' => 'e0ffff', 'lightgoldenrodyellow' => 'fafad2', 'lightgray' => 'd3d3d3', 'lightgreen' => '90ee90', 'lightgrey' => 'd3d3d3',
        'lightpink' => 'ffb6c1', 'lightsalmon' => 'ffa07a', 'lightseagreen' => '20b2aa', 'lightskyblue' => '87cefa',
        'lightslategray' => '778899', 'lightslategrey' => '778899', 'lightsteelblue' => 'b0c4de', 'lightyellow' => 'ffffe0',
        'lime' => '00ff00', 'limegreen' => '32cd32', 'linen' => 'faf0e6', 'magenta' => 'ff00ff', 'maroon' => '800000',
        'mediumaquamarine' => '66cdaa', 'mediumblue' => '0000cd', 'mediumorchid' => 'ba55d3', 'mediumpurple' => '9370db',
        'mediumseagreen' => '3cb371', 'mediumslateblue' => '7b68ee', 'mediumspringgreen' => '00fa9a', 'mediumturquoise' => '48d1cc',
        'mediumvioletred' => 'c71585', 'midnightblue' => '191970', 'mintcream' => 'f5fffa', 'mistyrose' => 'ffe4e1', 'moccasin' => 'ffe4b5',
        'navajowhite' => 'ffdead', 'navy' => '000080', 'oldlace' => 'fdf5e6', 'olive' => '808000', 'olivedrab' => '6b8e23',
        'orange' => 'ffa500', 'orangered' => 'ff4500', 'orchid' => 'da70d6', 'palegoldenrod' => 'eee8aa', 'palegreen' => '98fb98',
        'paleturquoise' => 'afeeee', 'palevioletred' => 'db7093', 'papayawhip' => 'ffefd5', 'peachpuff' => 'ffdab9', 'peru' => 'cd853f',
        'pink' => 'ffc0cb', 'plum' => 'dda0dd', 'powderblue' => 'b0e0e6', 'purple' => '800080', 'rebeccapurple' => '663399',
        'red' => 'ff0000', 'rosybrown' => 'bc8f8f', 'royalblue' => '4169e1', 'saddlebrown' => '8b4513', 'salmon' => 'fa8072',
        'sandybrown' => 'f4a460', 'seagreen' => '2e8b57', 'seashell' => 'fff5ee', 'sienna' => 'a0522d', 'silver' => 'c0c0c0',
        'skyblue' => '87ceeb', 'slateblue' => '6a5acd', 'slategray' => '708090', 'slategrey' => '708090', 'snow' => 'fffafa',
        'springgreen' => '00ff7f', 'steelblue' => '4682b4', 'tan' => 'd2b48c', 'teal' => '008080', 'thistle' => 'd8bfd8',
        'tomato' => 'ff6347', 'turquoise' => '40e0d0', 'violet' => 'ee82ee', 'wheat' => 'f5deb3', 'white' => 'ffffff',
        'whitesmoke' => 'f5f5f5', 'yellow' => 'ffff00', 'yellowgreen' => '9acd32',
        // System colours of the user agent stylesheet (Chromium, light scheme).
        'canvas' => 'ffffff', 'canvastext' => '000000', 'buttontext' => '000000', 'buttonface' => 'efefef', 'fieldtext' => '000000',
        'field' => 'ffffff', 'linktext' => '0000ee',
    ];

    /** Properties whose cascaded value is kept (custom properties are always kept). */
    private const PROPERTIES = ['color', 'background-color', 'background-image', 'border-top-color', 'border-top-style', 'border-top-width', 'content', 'display', 'visibility', 'opacity', 'font-family', 'font-weight',
        // Where a frame image sits around a glyph (backdrops()).
        'background-position', 'background-size', 'background-repeat', 'width', 'height', 'box-sizing', 'text-align',
        'padding-top', 'padding-right', 'padding-bottom', 'padding-left'];

    /** @var list<array{parts: list<array{0: string, 1: array<string, mixed>}>, specificity: int, pseudo: ?string, decls: list<array{0: string, 1: string, 2: bool}>, order: int}> */
    private array $selectors = [];

    /** @var array<string, list<int>> rightmost key (#id, .class, tag, *) => selector indexes */
    private array $index = [];

    /** @var array<string, array{0: list<array<string, mixed>>, 1: int}> parsed stylesheets (md5 => selectors, rule count) */
    private static array $parsed = [];

    /** Empties the cache (IntegrationTestCase::tearDownAfterClass(): it is shared by the tests of a class only). */
    public static function clearCache(): void
    {
        self::$parsed = [];
    }

    /** @var list<array<string, mixed>> selectors of the stylesheet being parsed */
    private array $sheet = [];

    /** @var array<string, array<string, mixed>> */
    private array $memo = [];

    /**
     * Elements in the :hover state (spl_object_id => element). The elements are kept: PHP reuses the object id
     * of a DOM node wrapper that was freed for another node.
     *
     * @var array<int, \DOMElement>
     */
    private array $hover = [];

    /** @var array<string, true> pseudo-classes the selectors used that this cascade does not know (never match) */
    public array $unknownPseudoClasses = [];

    /**
     * @param list<string> $stylesheets CSS texts in document order
     * @param float $width the viewport width in CSS pixels (@media)
     */
    public function __construct(array $stylesheets, private float $width)
    {
        $offset = 0;
        $media = [];
        foreach ($stylesheets as $css) {
            // A parsed stylesheet is shared by the cascades of every width (@media is evaluated here).
            $key = md5($css);
            if (!isset(self::$parsed[$key])) {
                $this->sheet = [];
                $order = 0;
                $this->parseBlock((string) preg_replace('#/\*.*?\*/#s', '', $css), $order, []);
                self::$parsed[$key] = [$this->sheet, $order];
                $this->sheet = [];
            }
            [$entries, $count] = self::$parsed[$key];
            foreach ($entries as $entry) {
                foreach ($entry['media'] as $condition) {
                    if (!($media[$condition] ??= $this->mediaMatches($condition))) {
                        continue 2;
                    }
                }
                $entry['order'] += $offset;
                $index = count($this->selectors);
                $this->selectors[] = $entry;
                $this->index[$entry['key']][] = $index;
            }
            $offset += $count;
        }
    }

    /**
     * Elements in the :hover state (an element and its ancestors, as a pointer over the element).
     *
     * @param list<\DOMElement> $elements
     */
    public function setHover(array $elements): void
    {
        $this->hover = [];
        foreach ($elements as $element) {
            for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
                $this->hover[spl_object_id($node)] = $node;
            }
        }
        $this->memo = [];
    }

    /** Call after changing the document (classes, moved elements). */
    public function reset(): void
    {
        $this->memo = [];
    }

    /**
     * The text colour of an element, its alpha multiplied by the opacity of the element and its ancestors.
     *
     * @return array{float, float, float, float} r, g, b (0-255), alpha (0-1)
     */
    public function color(\DOMElement $element, ?string $pseudo = null): array
    {
        return $this->faded($this->style($element, $pseudo)['color'], $element, $pseudo);
    }

    /**
     * The colour of a glyph drawn by ::after or ::before: its text colour when it has text content (an icon font),
     * else its top border colour (Bootstrap's caret). Null when neither pseudo-element draws anything.
     *
     * @return array{float, float, float, float}|null
     */
    public function glyphColor(\DOMElement $element): ?array
    {
        foreach (['after', 'before'] as $pseudo) {
            $style = $this->style($element, $pseudo);
            $content = trim((string) $style['content']);
            if ($content === '' || $content === 'none' || $content === 'normal' || $style['display'] === 'none') {
                continue;
            }
            if (!preg_match('/^(["\'])\1$/', $content)) {
                return $this->faded($style['color'], $element, $pseudo);
            }
            if ($style['border-top-style'] !== 'none' && $style['border-top-style'] !== 'hidden' && !preg_match('/^0(\.0*)?([a-z%]*)$/', (string) $style['border-top-width'])) {
                return $this->faded($style['border-top-color'], $element, $pseudo);
            }
        }

        return null;
    }

    /**
     * The text that the ::before and ::after pseudo-elements of an element draw (the strings of their content,
     * CSS escapes decoded; not alternative text after "/"), with the font that draws it.
     *
     * @return list<array{pseudo: string, text: string, family: list<string>, weight: int, rules: string}>
     */
    public function pseudoTexts(\DOMElement $element): array
    {
        $texts = [];
        foreach (['before', 'after'] as $pseudo) {
            $style = $this->style($element, $pseudo);
            $content = trim((string) $style['content']);
            if ($style['display'] === 'none' || !preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'|(\/)/s', $content, $matches, PREG_SET_ORDER)) {
                continue;
            }
            $text = '';
            foreach ($matches as $match) {
                if (($match[3] ?? '') === '/') {
                    break;
                }
                $text .= self::unescape($match[1] !== '' ? $match[1] : ($match[2] ?? ''));
            }
            if ($text === '') {
                continue;
            }
            $family = [];
            foreach (self::splitTopLevel((string) $style['font-family'], ',') as $name) {
                $family[] = strtolower(trim(trim($name), '"\''));
            }
            $texts[] = [
                'pseudo' => $pseudo,
                'text' => $text,
                'family' => $family,
                'weight' => (int) $style['font-weight'],
                'rules' => implode('; ', array_filter([
                    $style['origin']['content'] ?? null,
                    $style['origin']['font-family'] ?? null,
                    $style['origin']['font-weight'] ?? null,
                ])),
            ];
        }

        return $texts;
    }

    /** A CSS string's text with its escapes decoded (UTF-8). */
    private static function unescape(string $string): string
    {
        return (string) preg_replace_callback('/\\\\(?:([0-9a-fA-F]{1,6})[ \t\n\r\f]?|(\R)|(.))/su', static function (array $m): string {
            if (($m[1] ?? '') !== '') {
                return (string) mb_chr((int) hexdec($m[1]), 'UTF-8');
            }

            return ($m[2] ?? '') !== '' ? '' : ($m[3] ?? '');
        }, $string);
    }

    /**
     * A colour of an element (or its pseudo-element) with the opacity of the element and its ancestors applied: the
     * colour as it shows over the backdrop of the faded group. Opacity 0 is a hidden state (a closed panel that a
     * script fades in to opacity 1), not a colour: it is not applied.
     *
     * @param array{float, float, float, float} $color
     * @return array{float, float, float, float}
     */
    private function faded(array $color, \DOMElement $element, ?string $pseudo): array
    {
        $factors = $pseudo !== null ? [$this->style($element, $pseudo)['opacity']] : [];
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $factors[] = $this->style($node)['opacity'];
        }
        $opacity = 1.0;
        foreach ($factors as $factor) {
            $opacity *= $factor > 0 ? $factor : 1.0;
        }
        $color[3] *= $opacity;

        return $color;
    }

    /**
     * The background colour of the element itself.
     *
     * @return array{float, float, float, float}
     */
    public function backgroundColor(\DOMElement $element): array
    {
        return $this->style($element)['background-color'];
    }

    /**
     * The rule that gave an element's property its value ("selector { property: value }"), null if inherited or
     * initial (for test failure messages).
     */
    public function origin(\DOMElement $element, string $property, ?string $pseudo = null): ?string
    {
        return $this->style($element, $pseudo)['origin'][$property] ?? null;
    }

    /**
     * The background behind the element: the background colours of its ancestors and itself composited over
     * white (the canvas), and the element nearest to it whose background colour is not opaque and that has a
     * background image (null if none: the image is covered by an opaque colour or there is none).
     *
     * @return array{0: array{float, float, float, float}, 1: ?\DOMElement}
     */
    public function background(\DOMElement $element): array
    {
        $chain = [];
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $chain[] = $node;
        }
        $color = [255.0, 255.0, 255.0, 1.0];
        $image = null;
        foreach (array_reverse($chain) as $node) {
            $style = $this->style($node);
            $layer = $style['background-color'];
            if ($layer[3] >= 1.0) {
                $image = null;
            }
            $color = self::over($layer, $color);
            if ($style['background-image'] !== null && $style['background-image'] !== 'none') {
                $image = $node;
            }
        }

        return [$color, $image];
    }

    /**
     * The backgrounds that can show behind the element, background images included: the background colours of
     * its ancestors and itself composited over white (the canvas) as background(), where a background image
     * replaces each backdrop below it by the colours it paints over it. $layer gives the colours of one image
     * layer (url() or gradient) and whether it covers the whole box (else what is under it shows beside it);
     * null if they are unknown.
     *
     * $glyphBox is the element a glyph is centred in (a social icon link), when $element draws a glyph (its icon).
     * A layer of that element's background that $layer reports as a frame (BackgroundImages: an outline whose
     * middle is transparent) is not behind the glyph when it is placed around it, and is skipped: the glyph shows
     * on what is behind the element. Placed around it means (frames()): the layer does not repeat, the element
     * centres its inline content (text-align: center), and the centre of the element's padding box, where the
     * glyph is, falls within the middle half of the frame's hollow as the image is sized and positioned in that
     * box (background-size, background-position; width, height, padding and box-sizing in px or rem). Vertical
     * centring of the glyph is taken from the box (line boxes are layout, not computed), and the box is the
     * padding box (background-origin and borders are not computed). Anything this cannot compute (a size in em,
     * auto width with an image not centred, four-value positions) keeps the frame's colours as backdrops.
     *
     * @param callable(string): ?array{colours: list<array{float, float, float, float}>, covers: bool, frame?: array{width: int, height: int, hollow: float}} $layer
     * @return array{0: list<array{float, float, float, float}>, 1: ?\DOMElement} the opaque backdrops, and the
     *         element whose background image has unknown colours (null if none)
     */
    public function backdrops(\DOMElement $element, callable $layer, ?\DOMElement $glyphBox = null): array
    {
        $chain = [];
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $chain[] = $node;
        }
        $backdrops = [[255.0, 255.0, 255.0, 1.0]];
        $unknown = null;
        foreach (array_reverse($chain) as $node) {
            $style = $this->style($node);
            $color = $style['background-color'];
            if ($color[3] >= 1.0) {
                $backdrops = [$color];
                $unknown = null;
            } else {
                $backdrops = array_map(static fn (array $b): array => self::over($color, $b), $backdrops);
            }
            $image = $style['background-image'];
            if ($image === null || $image === 'none') {
                continue;
            }
            // The first layer is painted on top.
            foreach (array_reverse(self::splitTopLevel($image, ','), true) as $index => $value) {
                $value = trim($value);
                if ($value === 'none') {
                    continue;
                }
                $paint = $layer($value);
                if ($paint === null) {
                    $unknown = $node;
                    continue;
                }
                if ($node === $glyphBox && isset($paint['frame']) && $this->frames($style, $index, $paint['frame'])) {
                    continue;
                }
                $next = $paint['covers'] ? [] : $backdrops;
                foreach ($backdrops as $backdrop) {
                    foreach ($paint['colours'] as $colour) {
                        $next[] = self::over($colour, $backdrop);
                    }
                }
                $backdrops = self::distinct($next);
            }
        }

        return [$backdrops, $unknown];
    }

    /**
     * Whether a frame image (layer $index of the element's background) sits around a glyph centred in the element
     * (see backdrops()).
     *
     * @param array<string, mixed> $style the element's style
     * @param array{width: int, height: int, hollow: float} $frame
     */
    private function frames(array $style, int $index, array $frame): bool
    {
        $pick = static function (string $list) use ($index): string {
            $values = self::splitTopLevel($list, ',');

            return trim($values[$index % max(1, count($values))] ?? '');
        };
        $repeat = preg_split('/\s+/', $pick((string) $style['background-repeat'])) ?: [];
        if (array_diff($repeat, ['no-repeat']) !== [] || $style['text-align'] !== 'center') {
            return false;
        }
        $px = static function (string $length): ?float {
            return match (true) {
                (bool) preg_match('/^(-?[\d.]+)px$/', $length, $m) => (float) $m[1],
                (bool) preg_match('/^(-?[\d.]+)rem$/', $length, $m) => (float) $m[1] * 16,
                (bool) preg_match('/^-?(0+(\.0*)?|\.0+)$/', $length) => 0.0,
                default => null,
            };
        };

        // The padding box (null when its size is not known).
        $box = [];
        foreach (['width' => ['padding-left', 'padding-right'], 'height' => ['padding-top', 'padding-bottom']] as $axis => $paddings) {
            $size = $px((string) $style[$axis]);
            $padding = array_map(static fn (string $p): ?float => $px((string) $style[$p]), $paddings);
            $box[] = $size === null || in_array(null, $padding, true) ? null
                : ($style['box-sizing'] === 'border-box' ? $size : $size + array_sum($padding));
        }

        // The image's size in the box.
        $intrinsic = [(float) $frame['width'], (float) $frame['height']];
        $sizeValue = $pick((string) $style['background-size']);
        if ($sizeValue === 'cover' || $sizeValue === 'contain') {
            if (in_array(null, $box, true)) {
                return false;
            }
            $scale = ($sizeValue === 'cover' ? 'max' : 'min')($box[0] / $intrinsic[0], $box[1] / $intrinsic[1]);
            $image = [$intrinsic[0] * $scale, $intrinsic[1] * $scale];
        } else {
            $sizes = array_pad(preg_split('/\s+/', $sizeValue) ?: [], 2, 'auto');
            if (count($sizes) > 2) {
                return false;
            }
            $image = [null, null];
            foreach ([0, 1] as $axis) {
                if ($sizes[$axis] === 'auto') {
                    continue;
                }
                if (preg_match('/^([\d.]+)%$/', $sizes[$axis], $m)) {
                    if ($box[$axis] === null) {
                        return false;
                    }
                    $image[$axis] = $box[$axis] * (float) $m[1] / 100;
                } elseif (($length = $px($sizes[$axis])) !== null) {
                    $image[$axis] = $length;
                } else {
                    return false;
                }
            }
            // An auto dimension keeps the image's proportions (the intrinsic size when both are auto).
            $image = match (true) {
                $image[0] === null && $image[1] === null => $intrinsic,
                $image[0] === null => [$image[1] * $intrinsic[0] / $intrinsic[1], $image[1]],
                $image[1] === null => [$image[0], $image[0] * $intrinsic[1] / $intrinsic[0]],
                default => $image,
            };
        }

        // The image's offset in the box: one or two values (keywords, percentages, lengths).
        $tokens = preg_split('/\s+/', $pick((string) $style['background-position'])) ?: [];
        if (count($tokens) === 1) {
            // One value: the other is "center".
            $tokens = in_array($tokens[0], ['top', 'bottom'], true) ? ['center', $tokens[0]] : [$tokens[0], 'center'];
        }
        if (count($tokens) !== 2) {
            return false;
        }
        if (in_array($tokens[0], ['top', 'bottom'], true) || in_array($tokens[1], ['left', 'right'], true)) {
            $tokens = [$tokens[1], $tokens[0]];
        }
        $keywords = ['left' => '0%', 'top' => '0%', 'center' => '50%', 'right' => '100%', 'bottom' => '100%'];
        foreach ([0, 1] as $axis) {
            $token = $keywords[$tokens[$axis]] ?? $tokens[$axis];
            if (preg_match('/^(-?[\d.]+)%$/', $token, $m)) {
                $percent = (float) $m[1] / 100;
                if ($percent === 0.5) {
                    continue; // Centred, whatever the box's size.
                }
                if ($box[$axis] === null) {
                    return false;
                }
                $offset = ($box[$axis] - $image[$axis]) * $percent;
            } elseif (($offset = $px($token)) === null || $box[$axis] === null) {
                return false;
            }
            // The glyph (the centre of the box) within the middle half of the hollow.
            if (abs($offset + $image[$axis] / 2 - $box[$axis] / 2) > $frame['hollow'] * $image[$axis] / 4) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array{float, float, float, float}> $colours
     * @return list<array{float, float, float, float}>
     */
    private static function distinct(array $colours): array
    {
        $unique = [];
        foreach ($colours as $colour) {
            $unique[self::hex($colour)] = $colour;
        }

        return array_values($unique);
    }

    /**
     * Whether the background colours of $element and its ancestors up to $ancestor (both included) cover what is
     * under $ancestor (their combined opacity is 1).
     */
    public function isOpaqueUpTo(\DOMElement $element, \DOMElement $ancestor): bool
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            if ($this->style($node)['background-color'][3] >= 1.0) {
                return true;
            }
            if ($node === $ancestor) {
                break;
            }
        }

        return false;
    }

    /**
     * @param array{float, float, float, float} $color
     * @param array{float, float, float, float} $background opaque
     * @return array{float, float, float, float}
     */
    public static function over(array $color, array $background): array
    {
        $a = $color[3];

        return [$color[0] * $a + $background[0] * (1 - $a), $color[1] * $a + $background[1] * (1 - $a), $color[2] * $a + $background[2] * (1 - $a), 1.0];
    }

    /**
     * WCAG 2 contrast ratio of a (possibly translucent) colour over an opaque background.
     *
     * @param array{float, float, float, float} $color
     * @param array{float, float, float, float} $background
     */
    public static function contrast(array $color, array $background): float
    {
        $color = self::over($color, $background);
        $luminance = static function (array $c): float {
            $v = array_map(static fn (float $x): float => ($x /= 255) <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, array_slice($c, 0, 3));

            return 0.2126 * $v[0] + 0.7152 * $v[1] + 0.0722 * $v[2];
        };
        $l = [$luminance($color), $luminance($background)];

        return (max($l) + 0.05) / (min($l) + 0.05);
    }

    /** @param array{float, float, float, float} $c */
    public static function hex(array $c): string
    {
        $hex = sprintf('#%02x%02x%02x', (int) round($c[0]), (int) round($c[1]), (int) round($c[2]));

        return $c[3] < 1 ? sprintf('rgba(%d, %d, %d, %s)', (int) round($c[0]), (int) round($c[1]), (int) round($c[2]), round($c[3], 3)) : $hex;
    }

    /**
     * A CSS colour value; null if it is not one (keywords like currentcolor and inherit are the caller's).
     *
     * @return array{float, float, float, float}|null
     */
    public static function parseColor(string $value): ?array
    {
        $value = strtolower(trim($value));
        if ($value === 'transparent') {
            return [0.0, 0.0, 0.0, 0.0];
        }
        if (isset(self::NAMED[$value])) {
            $value = '#' . self::NAMED[$value];
        }
        if (preg_match('/^#([0-9a-f]{3,8})$/', $value, $m) && in_array(strlen($m[1]), [3, 4, 6, 8], true)) {
            $h = $m[1];
            if (strlen($h) <= 4) {
                $h = implode('', array_map(static fn (string $c): string => $c . $c, str_split($h)));
            }

            return [(float) hexdec(substr($h, 0, 2)), (float) hexdec(substr($h, 2, 2)), (float) hexdec(substr($h, 4, 2)), strlen($h) === 8 ? hexdec(substr($h, 6, 2)) / 255 : 1.0];
        }
        if (preg_match('/^(rgba?|hsla?)\((.*)\)$/', $value, $m)) {
            $args = preg_split('/\s*[,\/]\s*|\s+/', trim($m[2])) ?: [];
            if (count($args) < 3) {
                return null;
            }
            $alpha = isset($args[3]) ? (str_ends_with($args[3], '%') ? (float) $args[3] / 100 : (float) $args[3]) : 1.0;
            if ($m[1][0] === 'r') {
                $rgb = array_map(static fn (string $v): float => str_ends_with($v, '%') ? (float) $v * 2.55 : (float) $v, array_slice($args, 0, 3));
            } else {
                [$h, $s, $l] = [fmod(((float) $args[0]) / 360, 1.0), ((float) $args[1]) / 100, ((float) $args[2]) / 100];
                $h = $h < 0 ? $h + 1 : $h;
                $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
                $p = 2 * $l - $q;
                $hue = static function (float $t) use ($p, $q): float {
                    $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);

                    return $t < 1 / 6 ? $p + ($q - $p) * 6 * $t : ($t < 1 / 2 ? $q : ($t < 2 / 3 ? $p + ($q - $p) * (2 / 3 - $t) * 6 : $p));
                };
                $rgb = [$hue($h + 1 / 3) * 255, $hue($h) * 255, $hue($h - 1 / 3) * 255];
            }

            return [max(0.0, min(255.0, $rgb[0])), max(0.0, min(255.0, $rgb[1])), max(0.0, min(255.0, $rgb[2])), max(0.0, min(1.0, $alpha))];
        }

        return null;
    }

    // ---------------------------------------------------------------------------------------------
    // Computed style

    /**
     * @return array<string, mixed>
     */
    private function style(\DOMElement $element, ?string $pseudo = null): array
    {
        $key = spl_object_id($element) . ':' . $pseudo;
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        if ($pseudo !== null) {
            $parent = $this->style($element);
        } elseif ($element->parentNode instanceof \DOMElement) {
            $parent = $this->style($element->parentNode);
        } else {
            $parent = ['color' => [0.0, 0.0, 0.0, 1.0], 'visibility' => 'visible', 'custom' => []];
        }

        // Declarations of the matching rules in cascade order (later wins).
        $candidates = [];
        foreach ($this->candidateSelectors($element) as $i) {
            $selector = $this->selectors[$i];
            if ($selector['pseudo'] !== $pseudo || !$this->matchComplex($selector['parts'], count($selector['parts']) - 1, $element)) {
                continue;
            }
            foreach ($selector['decls'] as $n => [$property, $value, $important]) {
                $candidates[] = [$important ? 1 : 0, $selector['specificity'], $selector['order'], $n, $property, $value, $selector['text']];
            }
        }
        usort($candidates, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2], $a[3]] <=> [$b[0], $b[1], $b[2], $b[3]]);
        $declared = [];
        $origin = [];
        foreach ($candidates as [, , , , $property, $value, $text]) {
            foreach (self::longhands($property, $value) as $longhand => $longValue) {
                $declared[$longhand] = $longValue;
                $origin[$longhand] = $text . ' { ' . $property . ': ' . $value . ' }';
            }
        }

        // Custom properties inherit; their values are computed with var() substituted.
        $custom = $parent['custom'];
        foreach ($declared as $property => $value) {
            if (str_starts_with($property, '--')) {
                $value = trim($value);
                if ($value === 'initial') {
                    unset($custom[$property]);
                } elseif ($value !== 'inherit' && $value !== 'unset') {
                    $custom[$property] = $value;
                }
            }
        }
        foreach ($custom as $property => $value) {
            if (str_contains($value, 'var(')) {
                $resolved = $this->substitute($value, $custom, [$property => true]);
                if ($resolved === null) {
                    unset($custom[$property]);
                } else {
                    $custom[$property] = $resolved;
                }
            }
        }
        $value = function (string $property) use ($declared, $custom): ?string {
            if (!isset($declared[$property])) {
                return null;
            }

            // Invalid at computed-value time (an undefined var() without fallback): "unset".
            return $this->substitute($declared[$property], $custom) ?? 'unset';
        };

        $style = ['custom' => $custom, 'origin' => $origin];

        $color = $value('color');
        $style['color'] = match (true) {
            $color === null, in_array($color, ['inherit', 'unset', 'currentcolor', 'revert', 'revert-layer'], true) => $parent['color'],
            $color === 'initial' => [0.0, 0.0, 0.0, 1.0],
            default => self::parseColor($color) ?? $parent['color'],
        };

        $background = $value('background-color');
        $style['background-color'] = match (true) {
            $background === null, in_array($background, ['initial', 'unset', 'revert', 'revert-layer'], true) => [0.0, 0.0, 0.0, 0.0],
            $background === 'inherit' => $this->style($element->parentNode instanceof \DOMElement ? $element->parentNode : $element)['background-color'],
            $background === 'currentcolor' => $style['color'],
            default => self::parseColor($background) ?? [0.0, 0.0, 0.0, 0.0],
        };
        $image = $value('background-image');
        $style['background-image'] = match (true) {
            // "background: inherit" (Elara's containers) takes the parent's image as well as its colour.
            $image === 'inherit' => $this->style($element->parentNode instanceof \DOMElement ? $element->parentNode : $element)['background-image'],
            in_array($image, ['initial', 'unset', 'revert', 'revert-layer'], true) => null,
            default => $image,
        };

        $border = $value('border-top-color');
        $style['border-top-color'] = $border === null || in_array($border, ['currentcolor', 'initial', 'unset', 'inherit'], true)
            ? $style['color']
            : (self::parseColor($border) ?? $style['color']);
        $style['border-top-style'] = $value('border-top-style') ?? 'none';
        $style['border-top-width'] = $value('border-top-width') ?? 'medium';
        $style['content'] = $value('content') ?? ($pseudo !== null ? 'none' : 'normal');
        $style['display'] = $value('display') ?? 'inline';
        $opacity = $value('opacity');
        $style['opacity'] = $opacity !== null && is_numeric(rtrim($opacity, '%'))
            ? max(0.0, min(1.0, str_ends_with($opacity, '%') ? (float) $opacity / 100 : (float) $opacity))
            : 1.0;
        $visibility = $value('visibility');
        $style['visibility'] = $visibility === null || in_array($visibility, ['inherit', 'unset'], true) ? $parent['visibility'] : $visibility;

        // The geometry of a frame image around a glyph (backdrops()); not inherited, but text-align.
        $initial = ['background-position' => '0% 0%', 'background-size' => 'auto', 'background-repeat' => 'repeat', 'width' => 'auto', 'height' => 'auto',
            'box-sizing' => 'content-box', 'padding-top' => '0', 'padding-right' => '0', 'padding-bottom' => '0', 'padding-left' => '0'];
        foreach ($initial as $property => $default) {
            $declaredValue = $value($property);
            $style[$property] = match (true) {
                $declaredValue === null, in_array($declaredValue, ['initial', 'unset', 'revert', 'revert-layer'], true) => $default,
                $declaredValue === 'inherit' => $element->parentNode instanceof \DOMElement ? $this->style($element->parentNode)[$property] : $default,
                default => strtolower(trim($declaredValue)),
            };
        }
        $textAlign = $value('text-align');
        $style['text-align'] = $textAlign === null || in_array($textAlign, ['inherit', 'unset'], true)
            ? ($parent['text-align'] ?? 'start')
            : ($textAlign === 'initial' ? 'start' : strtolower(trim($textAlign)));

        // Fonts inherit (the user agent's default is a serif font of weight 400).
        $family = $value('font-family');
        $style['font-family'] = match (true) {
            // An empty value (Bootstrap's "--bs-btn-font-family: ;") is invalid at computed-value time: inherited.
            $family === null, trim($family) === '', in_array(strtolower($family), ['inherit', 'unset', 'revert', 'revert-layer'], true) => $parent['font-family'] ?? 'serif',
            strtolower($family) === 'initial' => 'serif',
            default => $family,
        };
        $parentWeight = $parent['font-weight'] ?? 400;
        $weight = strtolower((string) $value('font-weight'));
        $style['font-weight'] = match (true) {
            $weight === 'normal', $weight === 'initial' => 400,
            $weight === 'bold' => 700,
            // The relative weights of CSS Fonts 4 (bolder/lighter of the inherited weight).
            $weight === 'bolder' => $parentWeight < 350 ? 400 : ($parentWeight < 550 ? 700 : 900),
            $weight === 'lighter' => $parentWeight < 550 ? 100 : ($parentWeight < 750 ? 400 : 700),
            is_numeric($weight) => (int) $weight,
            default => $parentWeight,
        };

        // The element is kept with its style (its object id stays its own, see $hover).
        $style['element'] = $element;

        return $this->memo[$key] = $style;
    }

    /**
     * Expands the shorthands the checks read.
     *
     * @return array<string, string>
     */
    private static function longhands(string $property, string $value): array
    {
        if (str_starts_with($property, '--') || in_array($property, self::PROPERTIES, true)) {
            return [$property => $value];
        }
        $v = strtolower(trim($value));
        $global = in_array($v, ['inherit', 'initial', 'unset', 'revert', 'revert-layer'], true);

        if ($property === 'background') {
            if ($global) {
                return ['background-color' => $v, 'background-image' => $v, 'background-position' => $v, 'background-size' => $v, 'background-repeat' => $v];
            }
            // The colour is in the last layer; images are url() or gradients.
            $layers = self::splitTopLevel($value, ',');
            $last = (string) end($layers);
            $color = 'transparent';
            foreach (self::splitTopLevel($last, ' ') as $token) {
                if (str_contains($token, 'var(') || self::parseColor($token) !== null || strtolower($token) === 'currentcolor') {
                    $color = $token;
                }
            }
            // The image of each layer (url() or a gradient), as background-image lists them, and its position,
            // size ("position / size") and repeat (initial values when the layer leaves them out).
            $images = [];
            $positions = [];
            $sizes = [];
            $repeats = [];
            foreach ($layers as $layer) {
                $image = 'none';
                $position = [];
                $size = [];
                $repeat = [];
                [$before, $after] = array_pad(self::splitTopLevel($layer, '/', 2), 2, null);
                foreach (self::splitTopLevel($before, ' ') as $token) {
                    if (preg_match('/^(url|[a-z-]*gradient|image-set|image)\(/i', $token)) {
                        $image = $token;
                    } elseif (preg_match('/^(repeat|no-repeat|repeat-x|repeat-y|space|round)$/i', $token)) {
                        $repeat[] = strtolower($token);
                    } elseif (preg_match('/^(left|right|top|bottom|center|-?[\d.]+[a-z%]*|calc\(.*\))$/is', $token)) {
                        $position[] = strtolower($token);
                    }
                }
                foreach ($after !== null ? self::splitTopLevel($after, ' ') : [] as $token) {
                    if (count($size) < 2 && preg_match('/^(auto|cover|contain|-?[\d.]+[a-z%]*|calc\(.*\))$/is', $token)) {
                        $size[] = strtolower($token);
                    } elseif (preg_match('/^(url|[a-z-]*gradient|image-set|image)\(/i', $token)) {
                        $image = $token;
                    } elseif (preg_match('/^(repeat|no-repeat|repeat-x|repeat-y|space|round)$/i', $token)) {
                        $repeat[] = strtolower($token);
                    }
                }
                $images[] = $image;
                $positions[] = $position ? implode(' ', $position) : '0% 0%';
                $sizes[] = $size ? implode(' ', $size) : 'auto';
                $repeats[] = $repeat ? implode(' ', $repeat) : 'repeat';
            }
            $image = array_filter($images, static fn (string $i): bool => $i !== 'none') ? implode(', ', $images) : 'none';

            return [
                'background-color' => $color,
                'background-image' => $image,
                'background-position' => implode(', ', $positions),
                'background-size' => implode(', ', $sizes),
                'background-repeat' => implode(', ', $repeats),
            ];
        }
        if ($property === 'padding') {
            $values = $global ? [$v] : self::splitTopLevel($value, ' ');
            if ($values === []) {
                return [];
            }
            [$top, $right, $bottom, $left] = match (count($values)) {
                1 => [$values[0], $values[0], $values[0], $values[0]],
                2 => [$values[0], $values[1], $values[0], $values[1]],
                3 => [$values[0], $values[1], $values[2], $values[1]],
                default => [$values[0], $values[1], $values[2], $values[3]],
            };

            return ['padding-top' => $top, 'padding-right' => $right, 'padding-bottom' => $bottom, 'padding-left' => $left];
        }
        if (in_array($property, ['border', 'border-top'], true)) {
            if ($global) {
                return ['border-top-color' => $v, 'border-top-style' => $v, 'border-top-width' => $v];
            }
            $result = ['border-top-color' => 'currentcolor', 'border-top-style' => 'none', 'border-top-width' => 'medium'];
            foreach (self::splitTopLevel($value, ' ') as $token) {
                $t = strtolower($token);
                if (in_array($t, ['none', 'hidden', 'dotted', 'dashed', 'solid', 'double', 'groove', 'ridge', 'inset', 'outset'], true)) {
                    $result['border-top-style'] = $t;
                } elseif (preg_match('/^(-?[\d.]+[a-z%]*|thin|medium|thick)$/', $t) || str_starts_with($t, 'calc(')) {
                    $result['border-top-width'] = $t;
                } else {
                    $result['border-top-color'] = $token;
                }
            }

            return $result;
        }
        if ($property === 'font') {
            if ($global) {
                return ['font-family' => $v, 'font-weight' => $v];
            }
            // [style] [variant] [weight] [stretch] size[/line-height] family; a system font (caption, menu...)
            // sets neither longhand that the checks read to anything they know.
            $tokens = self::splitTopLevel($value, ' ');
            $weight = 'normal';
            foreach ($tokens as $n => $token) {
                $t = strtolower($token);
                if (preg_match('/^(bold|bolder|lighter|[1-9]00)$/', $t) || str_starts_with($t, 'var(')) {
                    $weight = $t;
                } elseif (preg_match('/^(-?[\d.]+[a-z%]*|xx-small|x-small|small|medium|large|x-large|xx-large|xxx-large|smaller|larger)(\/.*)?$/', $t) || str_starts_with($t, 'calc(')) {
                    $family = trim(implode(' ', array_slice($tokens, $n + 1)));

                    return $family !== '' ? ['font-family' => $family, 'font-weight' => $weight] : [];
                }
            }

            return [];
        }
        if (in_array($property, ['border-color', 'border-style', 'border-width'], true)) {
            $first = self::splitTopLevel($value, ' ')[0] ?? $value;

            return ['border-top-' . substr($property, 7) => $first];
        }

        return [];
    }

    /**
     * Substitutes var() references; null when a reference without fallback is undefined (or a cycle).
     *
     * @param array<string, string> $custom
     * @param array<string, true> $seen
     */
    private function substitute(string $value, array $custom, array $seen = []): ?string
    {
        $guard = 0;
        while (($start = stripos($value, 'var(')) !== false) {
            if (++$guard > 50) {
                return null;
            }
            // The matching parenthesis.
            $depth = 0;
            $end = null;
            for ($i = $start + 3, $n = strlen($value); $i < $n; $i++) {
                if ($value[$i] === '(') {
                    $depth++;
                } elseif ($value[$i] === ')' && --$depth === 0) {
                    $end = $i;
                    break;
                }
            }
            if ($end === null) {
                return null;
            }
            $inner = substr($value, $start + 4, $end - $start - 4);
            $comma = self::splitTopLevel($inner, ',', 2);
            $name = trim($comma[0]);
            $fallback = isset($comma[1]) ? trim($comma[1]) : null;
            if (isset($custom[$name]) && !isset($seen[$name])) {
                $replacement = $this->substitute($custom[$name], $custom, $seen + [$name => true]);
            } else {
                $replacement = null;
            }
            if ($replacement === null) {
                if ($fallback === null) {
                    return null;
                }
                $replacement = $this->substitute($fallback, $custom, $seen);
                if ($replacement === null) {
                    return null;
                }
            }
            $value = substr($value, 0, $start) . $replacement . substr($value, $end + 1);
        }

        return strtolower(trim($value)) === 'currentcolor' ? 'currentcolor' : trim($value);
    }

    // ---------------------------------------------------------------------------------------------
    // Stylesheet parsing

    /**
     * @param list<string> $media the @media conditions the block is in
     */
    private function parseBlock(string $css, int &$order, array $media): void
    {
        $length = strlen($css);
        $i = 0;
        while ($i < $length) {
            // Prelude up to "{" or ";" (outside strings and parentheses).
            $start = $i;
            $depth = 0;
            for (; $i < $length; $i++) {
                $i += strcspn($css, "\"'(){};", $i);
                if ($i >= $length) {
                    break;
                }
                $c = $css[$i];
                if ($c === '"' || $c === "'") {
                    $i = self::skipString($css, $i);
                } elseif ($c === '(') {
                    $depth++;
                } elseif ($c === ')') {
                    $depth--;
                } elseif ($depth === 0) {
                    break;
                }
            }
            $prelude = trim(substr($css, $start, $i - $start));
            if ($i >= $length) {
                break;
            }
            if ($css[$i] !== '{') {
                // At-rule statement (@charset, @import) or a stray "}".
                $i++;
                continue;
            }
            // The block up to the matching "}".
            $blockStart = ++$i;
            $depth = 1;
            for (; $i < $length; $i++) {
                $i += strcspn($css, "\"'{}", $i);
                if ($i >= $length) {
                    break;
                }
                $c = $css[$i];
                if ($c === '"' || $c === "'") {
                    $i = self::skipString($css, $i);
                } elseif ($c === '{') {
                    $depth++;
                } elseif (--$depth === 0) {
                    break;
                }
            }
            $block = substr($css, $blockStart, $i - $blockStart);
            $i++;

            if ($prelude !== '' && $prelude[0] === '@') {
                $name = strtolower((string) preg_replace('/^@([\w-]+).*$/s', '$1', $prelude));
                $condition = trim(substr($prelude, strlen($name) + 1));
                if ($name === 'media') {
                    $this->parseBlock($block, $order, [...$media, $condition]);
                } elseif (($name === 'supports' && !preg_match('/^not\b/i', $condition)) || $name === 'layer') {
                    $this->parseBlock($block, $order, $media);
                }
                // @font-face, @keyframes, @page, @container, @property: no element colours.
                continue;
            }
            $this->addRule($prelude, $block, $order++, $media);
        }
    }

    /** The position of the closing quote of the string that starts at $i. */
    private static function skipString(string $css, int $i): int
    {
        $quote = $css[$i];
        $length = strlen($css);
        for ($i++; $i < $length; $i++) {
            $i += strcspn($css, $quote . '\\', $i);
            if ($i >= $length || $css[$i] === $quote) {
                break;
            }
            $i++;
        }

        return $i;
    }

    /**
     * @param list<string> $media
     */
    private function addRule(string $selectorText, string $block, int $order, array $media): void
    {
        // Rules without a property the checks read (most icon font rules have only "content").
        if (!preg_match('/(?:^|[;\s])(--|color|background|border|content|display|visibility|font)/i', $block)) {
            return;
        }
        $decls = [];
        foreach (self::splitTopLevel($block, ';') as $declaration) {
            $colon = strpos($declaration, ':');
            if ($colon === false) {
                continue;
            }
            $property = trim(substr($declaration, 0, $colon));
            $value = trim(substr($declaration, $colon + 1));
            if (!str_starts_with($property, '--')) {
                $property = strtolower($property);
            }
            $important = false;
            if (preg_match('/\s*!\s*important\s*$/i', $value, $m)) {
                $important = true;
                $value = trim(substr($value, 0, -strlen($m[0])));
            }
            if (str_starts_with($property, '--') || in_array($property, self::PROPERTIES, true) || in_array($property, ['background', 'border', 'border-top', 'border-color', 'border-style', 'border-width', 'font'], true)) {
                $decls[] = [$property, $value, $important];
            }
        }
        if (!$decls) {
            return;
        }
        foreach (self::splitTopLevel($selectorText, ',') as $selector) {
            $parsed = $this->parseComplex(trim($selector));
            if ($parsed === null) {
                continue;
            }
            [$parts, $specificity, $pseudo] = $parsed;
            $last = $parts[count($parts) - 1][1];
            $key = $last['id'] !== null ? '#' . $last['id'] : ($last['classes'] ? '.' . $last['classes'][0] : ($last['tag'] ?? '*'));
            $this->sheet[] = ['parts' => $parts, 'specificity' => $specificity, 'pseudo' => $pseudo, 'decls' => $decls, 'order' => $order, 'media' => $media, 'key' => $key, 'text' => trim($selector)];
        }
    }

    /**
     * @return array{0: list<array{0: string, 1: array<string, mixed>}>, 1: int, 2: ?string}|null
     *         [combinator, compound] pairs, specificity (a*1e6 + b*1e3 + c), pseudo-element
     */
    private function parseComplex(string $selector): ?array
    {
        $parts = [];
        $pseudo = null;
        $specificity = 0;
        $combinator = ' ';
        $i = 0;
        $n = strlen($selector);
        while ($i < $n) {
            $c = $selector[$i];
            if (ctype_space($c) || in_array($c, ['>', '+', '~'], true)) {
                $hasCombinator = false;
                while ($i < $n && (ctype_space($selector[$i]) || in_array($selector[$i], ['>', '+', '~'], true))) {
                    if (!ctype_space($selector[$i])) {
                        $combinator = $selector[$i];
                        $hasCombinator = true;
                    }
                    $i++;
                }
                if (!$hasCombinator) {
                    $combinator = ' ';
                }
                continue;
            }
            $compound = $this->parseCompound($selector, $i);
            if ($compound === null) {
                return null;
            }
            if ($compound['pseudoElement'] !== null) {
                $pseudo = $compound['pseudoElement'];
            }
            $specificity += $compound['specificity'];
            $parts[] = [$combinator, $compound];
            $combinator = ' ';
        }

        return $parts ? [$parts, $specificity, $pseudo] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseCompound(string $s, int &$i): ?array
    {
        $compound = ['tag' => null, 'id' => null, 'classes' => [], 'attrs' => [], 'pseudos' => [], 'pseudoElement' => null, 'specificity' => 0];
        $n = strlen($s);
        $ident = static function () use ($s, &$i, $n): string {
            $start = $i;
            while ($i < $n && (ctype_alnum($s[$i]) || $s[$i] === '-' || $s[$i] === '_' || $s[$i] === '\\' || ord($s[$i]) > 127)) {
                if ($s[$i] === '\\') {
                    $i++;
                }
                $i++;
            }

            return stripslashes(substr($s, $start, $i - $start));
        };
        while ($i < $n && !ctype_space($s[$i]) && !in_array($s[$i], ['>', '+', '~', ','], true)) {
            $c = $s[$i];
            if ($c === '*') {
                $i++;
            } elseif ($c === '#') {
                $i++;
                $compound['id'] = $ident();
                $compound['specificity'] += 1000000;
            } elseif ($c === '.') {
                $i++;
                $compound['classes'][] = $ident();
                $compound['specificity'] += 1000;
            } elseif ($c === '[') {
                $end = strpos($s, ']', $i);
                if ($end === false) {
                    return null;
                }
                $body = substr($s, $i + 1, $end - $i - 1);
                $i = $end + 1;
                if (!preg_match('/^\s*([\w-]+)\s*(?:([~|^$*]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\]]+))\s*(i|s)?)?\s*$/i', $body, $m)) {
                    return null;
                }
                $compound['attrs'][] = [strtolower($m[1]), $m[2] ?? '', ($m[3] ?? '') . ($m[4] ?? '') . ($m[5] ?? ''), strtolower($m[6] ?? '') === 'i'];
                $compound['specificity'] += 1000;
            } elseif ($c === ':') {
                $double = isset($s[$i + 1]) && $s[$i + 1] === ':';
                $i += $double ? 2 : 1;
                $name = strtolower($ident());
                $arg = null;
                if ($i < $n && $s[$i] === '(') {
                    $depth = 0;
                    $start = $i + 1;
                    for (; $i < $n; $i++) {
                        if ($s[$i] === '(') {
                            $depth++;
                        } elseif ($s[$i] === ')' && --$depth === 0) {
                            break;
                        }
                    }
                    $arg = substr($s, $start, $i - $start);
                    $i++;
                }
                if ($double || in_array($name, ['before', 'after', 'first-line', 'first-letter'], true)) {
                    $compound['pseudoElement'] = in_array($name, ['before', 'after'], true) ? $name : 'other:' . $name;
                    $compound['specificity'] += 1;
                    continue;
                }
                if (in_array($name, ['not', 'is', 'where', 'matches', '-webkit-any', '-moz-any', 'has'], true)) {
                    $list = [];
                    $max = 0;
                    foreach (self::splitTopLevel((string) $arg, ',') as $sub) {
                        $sub = trim($sub);
                        $relative = null;
                        if ($name === 'has' && $sub !== '' && in_array($sub[0], ['>', '+', '~'], true)) {
                            $relative = $sub[0];
                            $sub = trim(substr($sub, 1));
                        }
                        $parsed = $this->parseComplex($sub);
                        if ($parsed === null) {
                            continue;
                        }
                        $list[] = [$parsed[0], $relative ?? ' '];
                        $max = max($max, $parsed[1]);
                    }
                    $compound['pseudos'][] = [$name, $list];
                    if ($name !== 'where') {
                        $compound['specificity'] += $max;
                    }
                    continue;
                }
                $compound['pseudos'][] = [$name, $arg];
                $compound['specificity'] += 1000;
            } else {
                $tag = $ident();
                if ($tag === '') {
                    return null;
                }
                $compound['tag'] = strtolower($tag);
                $compound['specificity'] += 1;
            }
        }

        return $compound;
    }

    private function mediaMatches(string $condition): bool
    {
        foreach (self::splitTopLevel($condition, ',') as $query) {
            $query = strtolower(trim($query));
            $negate = false;
            if (str_starts_with($query, 'not ')) {
                $negate = true;
                $query = trim(substr($query, 4));
            }
            $query = (string) preg_replace('/^only\s+/', '', $query);
            $result = true;
            foreach (preg_split('/\s+and\s+/', $query) ?: [] as $term) {
                $term = trim($term);
                if (in_array($term, ['all', 'screen'], true)) {
                    continue;
                }
                if (!preg_match('/^\((.+)\)$/', $term, $m)) {
                    $result = false;
                    break;
                }
                $result = $result && $this->featureMatches(trim($m[1]));
            }
            if ($result !== $negate) {
                return true;
            }
        }

        return false;
    }

    private function featureMatches(string $feature): bool
    {
        $px = static function (string $length): float {
            preg_match('/^(-?[\d.]+)\s*([a-z]*)$/', trim($length), $m);

            return (float) ($m[1] ?? 0) * (in_array($m[2] ?? '', ['rem', 'em'], true) ? 16 : 1);
        };
        if (preg_match('/^(min|max)-width\s*:\s*(.+)$/', $feature, $m)) {
            return $m[1] === 'min' ? $this->width >= $px($m[2]) : $this->width <= $px($m[2]);
        }
        if (preg_match('/^width\s*(>=|<=|>|<)\s*(.+)$/', $feature, $m)) {
            $w = $px($m[2]);

            return match ($m[1]) { '>=' => $this->width >= $w, '<=' => $this->width <= $w, '>' => $this->width > $w, default => $this->width < $w };
        }

        return in_array(str_replace(' ', '', $feature), ['prefers-reduced-motion:no-preference', 'prefers-color-scheme:light', 'hover:hover', 'pointer:fine', 'any-hover:hover', 'orientation:portrait', 'prefers-contrast:no-preference'], true)
            || ($feature === 'orientation: landscape' && $this->width > 900);
    }

    // ---------------------------------------------------------------------------------------------
    // Selector matching

    /** @return list<int> */
    private function candidateSelectors(\DOMElement $element): array
    {
        $keys = ['*', strtolower($element->tagName)];
        if ($element->hasAttribute('id')) {
            $keys[] = '#' . $element->getAttribute('id');
        }
        foreach (self::classes($element) as $class) {
            $keys[] = '.' . $class;
        }
        $result = [];
        foreach ($keys as $key) {
            foreach ($this->index[$key] ?? [] as $i) {
                $result[$i] = $i;
            }
        }
        sort($result);

        return $result;
    }

    /**
     * @param list<array{0: string, 1: array<string, mixed>}> $parts
     */
    private function matchComplex(array $parts, int $index, \DOMElement $element): bool
    {
        if (!$this->matchCompound($parts[$index][1], $element)) {
            return false;
        }
        if ($index === 0) {
            return true;
        }
        switch ($parts[$index][0]) {
            case '>':
                return $element->parentNode instanceof \DOMElement && $this->matchComplex($parts, $index - 1, $element->parentNode);
            case '+':
                $sibling = self::previousElement($element);

                return $sibling !== null && $this->matchComplex($parts, $index - 1, $sibling);
            case '~':
                for ($sibling = self::previousElement($element); $sibling !== null; $sibling = self::previousElement($sibling)) {
                    if ($this->matchComplex($parts, $index - 1, $sibling)) {
                        return true;
                    }
                }

                return false;
            default:
                for ($node = $element->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
                    if ($this->matchComplex($parts, $index - 1, $node)) {
                        return true;
                    }
                }

                return false;
        }
    }

    /** @param array<string, mixed> $compound */
    private function matchCompound(array $compound, \DOMElement $element): bool
    {
        if ($compound['tag'] !== null && strtolower($element->tagName) !== $compound['tag']) {
            return false;
        }
        if ($compound['id'] !== null && $element->getAttribute('id') !== $compound['id']) {
            return false;
        }
        if ($compound['classes']) {
            $classes = self::classes($element);
            foreach ($compound['classes'] as $class) {
                if (!in_array($class, $classes, true)) {
                    return false;
                }
            }
        }
        foreach ($compound['attrs'] as [$name, $operator, $expected, $ci]) {
            if (!$element->hasAttribute($name)) {
                return false;
            }
            $actual = $element->getAttribute($name);
            if ($ci) {
                $actual = strtolower($actual);
                $expected = strtolower($expected);
            }
            $ok = match ($operator) {
                '' => true,
                '=' => $actual === $expected,
                '~=' => in_array($expected, preg_split('/\s+/', trim($actual)) ?: [], true),
                '|=' => $actual === $expected || str_starts_with($actual, $expected . '-'),
                '^=' => $expected !== '' && str_starts_with($actual, $expected),
                '$=' => $expected !== '' && str_ends_with($actual, $expected),
                '*=' => $expected !== '' && str_contains($actual, $expected),
                default => false,
            };
            if (!$ok) {
                return false;
            }
        }
        foreach ($compound['pseudos'] as [$name, $arg]) {
            if (!$this->matchPseudoClass($name, $arg, $element)) {
                return false;
            }
        }

        return true;
    }

    private function matchPseudoClass(string $name, mixed $arg, \DOMElement $element): bool
    {
        switch ($name) {
            case 'not':
            case 'is':
            case 'where':
            case 'matches':
            case '-webkit-any':
            case '-moz-any':
                $any = false;
                foreach ($arg as [$parts]) {
                    if ($this->matchComplex($parts, count($parts) - 1, $element)) {
                        $any = true;
                        break;
                    }
                }

                return $name === 'not' ? !$any : $any;
            case 'has':
                foreach ($arg as [$parts, $relative]) {
                    $candidates = match ($relative) {
                        '>' => self::children($element),
                        '+' => array_filter([self::nextElement($element)]),
                        '~' => self::nextElements($element),
                        default => self::descendants($element),
                    };
                    foreach ($candidates as $candidate) {
                        if ($this->matchComplex($parts, count($parts) - 1, $candidate)) {
                            return true;
                        }
                    }
                }

                return false;
            case 'hover':
                return isset($this->hover[spl_object_id($element)]);
            case 'focus':
            case 'focus-visible':
            case 'focus-within':
            case 'active':
            case 'visited':
            case 'target':
            case 'checked':
            case 'indeterminate':
            case 'placeholder-shown':
            case 'invalid':
            case 'user-invalid':
            case 'autofill':
            case '-webkit-autofill':
            case 'fullscreen':
            case 'modal':
            case 'popover-open':
                return false;
            case 'link':
            case 'any-link':
                return in_array(strtolower($element->tagName), ['a', 'area'], true) && $element->hasAttribute('href');
            case 'disabled':
                return $element->hasAttribute('disabled');
            case 'enabled':
                return !$element->hasAttribute('disabled');
            case 'required':
                return $element->hasAttribute('required');
            case 'optional':
                return !$element->hasAttribute('required');
            case 'valid':
            case 'defined':
                return true;
            case 'root':
                return $element->ownerDocument !== null && $element->ownerDocument->documentElement === $element;
            case 'scope':
                return $element->ownerDocument !== null && $element->ownerDocument->documentElement === $element;
            case 'empty':
                foreach ($element->childNodes as $child) {
                    if ($child instanceof \DOMElement || ($child instanceof \DOMText && $child->nodeValue !== '')) {
                        return false;
                    }
                }

                return true;
            case 'dir':
                return trim((string) $arg) === 'ltr';
            case 'lang':
                return true;
            case 'first-child':
                return self::previousElement($element) === null;
            case 'last-child':
                return self::nextElement($element) === null;
            case 'only-child':
                return self::previousElement($element) === null && self::nextElement($element) === null;
            case 'first-of-type':
            case 'last-of-type':
            case 'only-of-type':
                $siblings = array_values(array_filter(self::children($element->parentNode), static fn (\DOMElement $e): bool => $e->tagName === $element->tagName));
                $first = $siblings[0] === $element;
                $last = $siblings[count($siblings) - 1] === $element;

                return $name === 'first-of-type' ? $first : ($name === 'last-of-type' ? $last : $first && $last);
            case 'nth-child':
            case 'nth-last-child':
            case 'nth-of-type':
            case 'nth-last-of-type':
                $siblings = self::children($element->parentNode);
                if (str_contains($name, 'of-type')) {
                    $siblings = array_values(array_filter($siblings, static fn (\DOMElement $e): bool => $e->tagName === $element->tagName));
                }
                if (str_contains($name, 'last')) {
                    $siblings = array_reverse($siblings);
                }
                $position = array_search($element, $siblings, true);

                return $position !== false && self::nth(strtolower(trim((string) $arg)), $position + 1);
            default:
                $this->unknownPseudoClasses[$name] = true;

                return false;
        }
    }

    private static function nth(string $formula, int $position): bool
    {
        $formula = (string) preg_replace('/\s+of\s+.*$/', '', str_replace(' ', '', $formula));
        if ($formula === 'odd') {
            $formula = '2n+1';
        } elseif ($formula === 'even') {
            $formula = '2n';
        }
        if (!str_contains($formula, 'n')) {
            return (int) $formula === $position;
        }
        [$a, $b] = explode('n', $formula, 2);
        $a = $a === '' || $a === '+' ? 1 : ($a === '-' ? -1 : (int) $a);
        $b = (int) $b;
        if ($a === 0) {
            return $position === $b;
        }
        $k = ($position - $b) / $a;

        return $k >= 0 && floor($k) === $k;
    }

    /** @return list<string> */
    private static function classes(\DOMElement $element): array
    {
        $class = trim($element->getAttribute('class'));

        return $class === '' ? [] : (preg_split('/\s+/', $class) ?: []);
    }

    /** @return list<\DOMElement> */
    private static function children(?\DOMNode $node): array
    {
        $children = [];
        foreach ($node?->childNodes ?? [] as $child) {
            if ($child instanceof \DOMElement) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /** @return list<\DOMElement> */
    private static function descendants(\DOMElement $element): array
    {
        $result = [];
        foreach ($element->getElementsByTagName('*') as $descendant) {
            $result[] = $descendant;
        }

        return $result;
    }

    private static function previousElement(\DOMElement $element): ?\DOMElement
    {
        for ($node = $element->previousSibling; $node !== null; $node = $node->previousSibling) {
            if ($node instanceof \DOMElement) {
                return $node;
            }
        }

        return null;
    }

    private static function nextElement(\DOMElement $element): ?\DOMElement
    {
        for ($node = $element->nextSibling; $node !== null; $node = $node->nextSibling) {
            if ($node instanceof \DOMElement) {
                return $node;
            }
        }

        return null;
    }

    /** @return list<\DOMElement> */
    private static function nextElements(\DOMElement $element): array
    {
        $result = [];
        for ($node = self::nextElement($element); $node !== null; $node = self::nextElement($node)) {
            $result[] = $node;
        }

        return $result;
    }

    /**
     * Splits at a separator outside parentheses, brackets and strings (" " splits at whitespace).
     *
     * @return list<string>
     */
    private static function splitTopLevel(string $text, string $separator, int $limit = PHP_INT_MAX): array
    {
        if (strpbrk($text, '(["\'') === false) {
            $parts = $separator === ' ' ? (preg_split('/\s+/', trim($text), $limit) ?: []) : explode($separator, $text, $limit);

            return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== '' || $separator !== ' '));
        }
        $parts = [];
        $depth = 0;
        $quote = null;
        $current = '';
        $n = strlen($text);
        for ($i = 0; $i < $n; $i++) {
            $c = $text[$i];
            if ($quote !== null) {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $n) {
                    $current .= $text[++$i];
                } elseif ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                $depth--;
            }
            $isSeparator = $separator === ' ' ? ctype_space($c) : $c === $separator;
            if ($depth === 0 && $isSeparator && count($parts) < $limit - 1) {
                if ($separator !== ' ' || trim($current) !== '') {
                    $parts[] = trim($current);
                }
                $current = '';
                continue;
            }
            $current .= $c;
        }
        if (trim($current) !== '' || $separator !== ' ') {
            $parts[] = trim($current);
        }

        return array_values(array_filter($parts, static fn (string $p): bool => $p !== '' || $separator !== ' '));
    }
}
