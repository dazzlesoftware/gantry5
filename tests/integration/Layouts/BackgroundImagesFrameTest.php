<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Tests\Integration\Support\BackgroundImages;
use Genesis\Tests\Integration\Support\CssCascade;
use PHPUnit\Framework\TestCase;

/**
 * A frame (a background image whose middle is transparent, drawn around a glyph centred in its element, as the
 * hexagon of Leviathan's social icon links) is not the glyph's backdrop: what is behind the element is
 * (BackgroundImages, CssCascade::backdrops()). An opaque image, a small hole, or a frame not placed around the
 * glyph still count.
 *
 * @requires extension gd
 */
final class BackgroundImagesFrameTest extends TestCase
{
    /** The grey of the test images' outlines. */
    private const GREY = '#888888';

    public function testFrameWithTransparentMiddleIsMeasuredFromItsPixels(): void
    {
        $paint = BackgroundImages::paint($this->url(self::png(40, 32, 3)), []);

        self::assertNotNull($paint);
        self::assertArrayHasKey('frame', $paint);
        self::assertSame(40, $paint['frame']['width']);
        self::assertSame(32, $paint['frame']['height']);
        // The hole spans pixels 3..36 and 3..28: its nearest edge is 13 px from the centre of 16 px (0.8125).
        self::assertEqualsWithDelta(0.8125, $paint['frame']['hollow'], 0.001);
        // Its colours are still read (for anything that is not centred in it).
        self::assertContains('#888888', array_map(static fn (array $c): string => CssCascade::hex($c), $paint['colours']));
    }

    public function testOpaqueImageIsNotAFrame(): void
    {
        $paint = BackgroundImages::paint($this->url(self::png(40, 32, 0)), []);

        self::assertNotNull($paint);
        self::assertArrayNotHasKey('frame', $paint);
    }

    public function testImageWithSmallHoleIsNotAFrame(): void
    {
        // An outline 14 px thick: the transparent middle is 12 x 4 px, less than half the image.
        $paint = BackgroundImages::paint($this->url(self::png(40, 32, 14)), []);

        self::assertNotNull($paint);
        self::assertArrayNotHasKey('frame', $paint);
    }

    public function testFrameAroundCentredGlyphShowsWhatIsBehindTheElement(): void
    {
        $frame = $this->url(self::png(38, 32, 3));

        // Sized as the image, at its initial position (Leviathan's social links).
        self::assertSame(['#101010'], $this->backdrops("background: {$frame} no-repeat; width: 38px; height: 32px"));
        // Larger than the image with padding, the glyph still in the middle of the hole.
        self::assertSame(['#101010'], $this->backdrops("background: {$frame} no-repeat; width: 38px; height: 32px; padding: 0.1rem 0.25rem"));
        // Centred in a box of any (unknown) size.
        self::assertSame(['#101010'], $this->backdrops("background: {$frame} no-repeat center"));
        self::assertSame(['#101010'], $this->backdrops("background: {$frame} 50% 50% / contain no-repeat; width: 60px; height: 40px"));
    }

    public function testFrameNotAroundTheGlyphIsItsBackdrop(): void
    {
        $frame = $this->url(self::png(38, 32, 3));
        $behind = ['#101010', '#888888'];

        // Repeated: the glyph can be on the outline of a tile.
        self::assertSame($behind, $this->backdrops("background: {$frame}; width: 38px; height: 32px"));
        // The glyph is not centred.
        self::assertSame($behind, $this->backdrops("background: {$frame} no-repeat; width: 38px; height: 32px", 'left'));
        // At the left of a wide box: the glyph is in its middle, beside the frame.
        self::assertSame($behind, $this->backdrops("background: {$frame} no-repeat; width: 120px; height: 32px"));
        // A box of unknown size and an image not centred.
        self::assertSame($behind, $this->backdrops("background: {$frame} no-repeat"));
        // Not given as the glyph's box: the frame counts.
        self::assertSame($behind, $this->backdrops("background: {$frame} no-repeat; width: 38px; height: 32px", 'center', false));
    }

    public function testOpaqueImageAroundCentredGlyphIsItsBackdrop(): void
    {
        $opaque = $this->url(self::png(38, 32, 0));

        // Its colour, and the section's (an image may not cover the whole box).
        self::assertSame(['#101010', '#888888'], $this->backdrops("background: {$opaque} no-repeat; width: 38px; height: 32px"));
    }

    /**
     * The backdrops of an icon in a link styled with $link, in a section with a dark background.
     *
     * @return list<string>
     */
    private function backdrops(string $link, string $align = 'center', bool $glyphBox = true): array
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html><body><div class="section"><a class="link" href="#"><span class="icon">x</span></a></div></body></html>');
        $xpath = new \DOMXPath($document);
        $a = $xpath->query('//a')?->item(0);
        $span = $xpath->query('//span')?->item(0);
        self::assertInstanceOf(\DOMElement::class, $a);
        self::assertInstanceOf(\DOMElement::class, $span);
        $css = new CssCascade([".section { background: #101010 } .link { display: inline-block; text-align: {$align}; {$link} }"], 1440.0);
        [$backdrops, $unknown] = $css->backdrops($span, static fn (string $layer): ?array => BackgroundImages::paint($layer, []), $glyphBox ? $a : null);
        self::assertNull($unknown);

        return array_map(static fn (array $c): string => CssCascade::hex($c), $backdrops);
    }

    private function url(string $png): string
    {
        return 'url("data:image/png;base64,' . base64_encode($png) . '")';
    }

    /**
     * A PNG of $width x $height px: an opaque grey outline $border px thick around a transparent middle (opaque
     * all over when $border is 0).
     */
    private static function png(int $width, int $height, int $border): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $rgb = sscanf(self::GREY, '#%02x%02x%02x');
        $grey = imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 0);
        $clear = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $grey);
        if ($border > 0 && $width > 2 * $border && $height > 2 * $border) {
            imagefilledrectangle($image, $border, $border, $width - 1 - $border, $height - 1 - $border, $clear);
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
