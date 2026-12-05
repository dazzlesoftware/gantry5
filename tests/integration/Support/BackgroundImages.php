<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

/**
 * The colours a background image layer paints, for contrast checks of text over it (CssCascade::backdrops()).
 *
 * - A gradient paints its colour stops, over the whole box.
 * - A raster image (GD) paints its pixels: the colours at five luminance quantiles (1 %, 25 %, 50 %, 75 %,
 *   99 %) of the image scaled down to 64 px, with their alpha; the lightest and darkest pixels decide the
 *   contrast of a text colour, a few isolated pixels (1 %) do not. The box may be larger than the image
 *   (no-repeat, contain): what is under it shows too.
 * - An SVG image paints the fill and stroke colours of its shapes and the stops of its gradients with their
 *   opacity (masks, clip paths and definitions are not painted), beside what is under it.
 *
 * The whole image counts: which part of it is behind a text is layout, which is not computed. An image that
 * cannot be read gives null (the check then fails as one that cannot be computed).
 *
 * One exception, measured from the pixels: a frame. A raster image with opaque pixels (alpha >= 0.5) whose
 * middle is transparent (alpha <= 0.05) over at least the central half of its width and height is an outline
 * drawn around something, such as the hexagon of Leviathan's social icon links (hexborder.png). Its result has
 * a "frame" entry: the image's size in pixels and its hollow, the largest rectangle centred on the image (as a
 * fraction of its width and height, the same for both) that holds only transparent pixels. CssCascade::backdrops()
 * then does not count the image as the backdrop of a glyph centred in the element that the image frames (the
 * glyph is drawn over the transparent middle, on what is behind the element); everywhere else (a text beside the
 * picture, a frame that is not centred on the glyph) its colours count as for any image.
 */
final class BackgroundImages
{
    /** Alpha up to which a pixel is transparent (a frame's middle), and from which it is opaque (its outline). */
    private const TRANSPARENT = 0.05;
    private const OPAQUE = 0.5;

    /** The smallest hollow of a frame: its transparent middle spans at least half its width and height. */
    private const FRAME_HOLLOW = 0.5;

    /** @var array<string, ?array{colours: list<array{float, float, float, float}>, covers: bool, frame?: array{width: int, height: int, hollow: float}}> */
    private static array $cache = [];

    /** Empties the cache (IntegrationTestCase::tearDownAfterClass(): it is shared by the tests of a class only). */
    public static function clearCache(): void
    {
        self::$cache = [];
    }

    /**
     * @param string $layer one layer of a background-image value
     * @param list<string> $folders folders that relative url()s are resolved against (the stylesheet's first)
     * @return array{colours: list<array{float, float, float, float}>, covers: bool, frame?: array{width: int, height: int, hollow: float}}|null
     */
    public static function paint(string $layer, array $folders): ?array
    {
        if (preg_match('/^(repeating-)?(linear|radial|conic)-gradient\((.*)\)$/is', trim($layer), $m)) {
            $colours = [];
            foreach (self::tokens($m[3]) as $token) {
                $colour = CssCascade::parseColor($token);
                if ($colour !== null) {
                    $colours[] = $colour;
                }
            }

            return $colours ? ['colours' => $colours, 'covers' => true] : null;
        }
        if (!preg_match('/^url\(\s*([\'"]?)(.*?)\1\s*\)$/is', trim($layer), $m)) {
            return null;
        }
        $url = $m[2];
        $file = null;
        if (str_starts_with($url, 'data:')) {
            $data = preg_match('/^data:[^,]*?(;base64)?,(.*)$/s', $url, $d) ? ($d[1] !== '' ? base64_decode($d[2], true) : rawurldecode($d[2])) : false;
            $key = md5($url);
        } else {
            $path = (string) parse_url($url, PHP_URL_PATH);
            foreach ($folders as $folder) {
                // Relative to the folder, else the path below its leading "../" segments.
                foreach ([$folder . '/' . $path, $folder . '/' . preg_replace('#^(\.\./)+#', '', $path)] as $candidate) {
                    if (is_file($candidate)) {
                        $file = $candidate;
                        break 2;
                    }
                }
            }
            if ($file === null) {
                return null;
            }
            $data = file_get_contents($file);
            $key = $file;
        }
        if (!is_string($data) || $data === '') {
            return null;
        }
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        $svg = str_contains(substr($data, 0, 512), '<svg') || ($file !== null && str_ends_with(strtolower($file), '.svg'));

        return self::$cache[$key] = $svg ? self::svg($data) : self::raster($data);
    }

    /**
     * @return array{colours: list<array{float, float, float, float}>, covers: bool, frame?: array{width: int, height: int, hollow: float}}|null
     */
    private static function raster(string $data): ?array
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring($data);
        if ($image === false) {
            return null;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $w = min(64, $width);
        $h = max(1, (int) round($height * $w / $width));
        $small = imagecreatetruecolor($w, $h);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        $pixels = [];
        // The hollow: the distance from the centre (a fraction of the half width and half height, the larger of
        // the two) of the nearest pixel that is not transparent.
        $hollow = 1.0;
        $opaque = false;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($small, $x, $y);
                $colour = [(float) (($c >> 16) & 255), (float) (($c >> 8) & 255), (float) ($c & 255), 1 - (($c >> 24) & 127) / 127];
                // Sorted by luminance (the contrast with black grows with it).
                $pixels[] = [CssCascade::contrast([$colour[0], $colour[1], $colour[2], 1.0], [0.0, 0.0, 0.0, 1.0]), $colour];
                $opaque = $opaque || $colour[3] >= self::OPAQUE;
                if ($colour[3] > self::TRANSPARENT) {
                    // The pixel's nearest edge to the centre.
                    $dx = max(0.0, abs($x + 0.5 - $w / 2) - 0.5) / ($w / 2);
                    $dy = max(0.0, abs($y + 0.5 - $h / 2) - 0.5) / ($h / 2);
                    $hollow = min($hollow, max($dx, $dy));
                }
            }
        }
        usort($pixels, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $colours = [];
        foreach ([0.01, 0.25, 0.5, 0.75, 0.99] as $quantile) {
            $colours[] = $pixels[(int) min(count($pixels) - 1, floor($quantile * count($pixels)))][1];
        }

        $result = ['colours' => $colours, 'covers' => false];
        if ($opaque && $hollow >= self::FRAME_HOLLOW) {
            $result['frame'] = ['width' => $width, 'height' => $height, 'hollow' => round($hollow, 4)];
        }

        return $result;
    }

    /**
     * @return array{colours: list<array{float, float, float, float}>, covers: bool}|null
     */
    private static function svg(string $data): ?array
    {
        $document = new \DOMDocument();
        if (!@$document->loadXML($data)) {
            return null;
        }
        $colours = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
                if (in_array($node->localName, ['mask', 'clipPath', 'pattern', 'title', 'desc', 'metadata'], true)) {
                    continue 2;
                }
            }
            $style = [];
            foreach (explode(';', $element->getAttribute('style')) as $declaration) {
                [$name, $value] = array_pad(explode(':', $declaration, 2), 2, '');
                $style[strtolower(trim($name))] = trim($value);
            }
            $property = static fn (string $name): string => $style[$name] ?? $element->getAttribute($name);
            // The opacity of the element and its ancestors.
            $opacity = 1.0;
            for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
                if ($node->hasAttribute('opacity') && is_numeric($node->getAttribute('opacity'))) {
                    $opacity *= (float) $node->getAttribute('opacity');
                }
            }
            foreach (['fill' => 'fill-opacity', 'stroke' => 'stroke-opacity', 'stop-color' => 'stop-opacity'] as $paint => $alpha) {
                $value = $property($paint);
                $colour = $value !== '' ? CssCascade::parseColor($value) : null;
                if ($colour === null) {
                    continue;
                }
                $factor = $property($alpha);
                $colour[3] *= $opacity * ($factor !== '' && is_numeric($factor) ? (float) $factor : 1.0);
                if ($colour[3] > 0) {
                    $colours[] = $colour;
                }
            }
        }

        return $colours ? ['colours' => $colours, 'covers' => false] : null;
    }

    /**
     * The colour tokens of a gradient's arguments (separated by commas and spaces, functions kept whole).
     *
     * @return list<string>
     */
    private static function tokens(string $arguments): array
    {
        $tokens = [];
        $depth = 0;
        $current = '';
        foreach (str_split($arguments) as $char) {
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            }
            if ($depth === 0 && ($char === ',' || ctype_space($char))) {
                $tokens[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $tokens[] = $current;

        return array_values(array_filter(array_map('trim', $tokens), static fn (string $t): bool => $t !== ''));
    }
}
