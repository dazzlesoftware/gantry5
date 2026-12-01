<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Animated Heading particle: rotating words (animations, marker, marquee) and
 * highlighted text with SVG shapes.
 */
final class AnimatedHeadingOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['animatedheading'];

    public function testDefaultsRotateTheBlueprintWords(): void
    {
        $out = $this->renderParticle('animatedheading');

        $root = $out->one("//div[@id='animatedheading-1-particle']/div[@id='g-animatedheading-animatedheading-1']");
        self::assertSame(['g-animatedheading', 'text-left'], self::classes($root));
        foreach (['data-mode' => 'animation', 'data-animation' => 'clip', 'data-duration' => '600', 'data-delay' => '2500', 'data-heading-font' => '', 'data-animated-font' => ''] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        self::assertTrue($root->hasAttribute('data-animated-heading'));
        foreach (['--gah-accent' => '#3366ff', '--gah-duration' => '600ms', '--gah-stroke' => '8', '--gah-word-before' => '12px', '--gah-marker-size' => '60px', '--gah-weight' => 'inherit'] as $var => $value) {
            self::assertSame($value, self::cssVar($root, $var), $var);
        }
        self::assertNull(self::cssVar($root, '--gah-heading'));

        $heading = $out->one("//div[@id='g-animatedheading-animatedheading-1']/h2");
        self::assertSame(['g-animatedheading-title'], self::classes($heading));
        self::assertSame('We create', $out->text(self::byClass('g-animatedheading-before')));

        $words = $out->all(self::byClass('g-animatedheading-words') . '/span');
        self::assertSame(['websites', 'experiences', 'results'], array_map(static fn (\DOMElement $w): string => $w->textContent, $words), 'One element per line of the words field.');
        self::assertSame(['g-animatedheading-word', 'is-visible'], self::classes($words[0]));
        self::assertSame(['g-animatedheading-word'], self::classes($words[1]));
        self::assertSame(['g-animatedheading-words', 'g-animatedheading-animation-clip'], self::classes($out->one(self::byClass('g-animatedheading-words'))));

        $marker = $out->one(self::byClass('g-animatedheading-marker'));
        self::assertSame(['g-animatedheading-marker', 'g-animatedheading-marker-line'], self::classes($marker));
        self::assertSame('true', $marker->getAttribute('aria-hidden'));
        self::assertSame(0, $out->count('//svg'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/animatedheading.js')));
    }

    public function testAnimationsAndMarkers(): void
    {
        $icon = $this->renderParticle('animatedheading', ['marker' => 'icon', 'markericon' => 'fa fa-i-cursor', 'heading' => 'h1', 'after' => 'for you', 'before' => '']);
        self::assertSame(1, $icon->count('//h1'));
        self::assertSame('fa fa-i-cursor', $icon->attr(self::byClass('g-animatedheading-marker-icon') . '/i', 'class'));
        self::assertSame(0, $icon->count(self::byClass('g-animatedheading-before')), 'No text before.');
        self::assertSame('for you', $icon->text('//h1/span[last()]'));

        $none = $this->renderParticle('animatedheading', ['marker' => 'none']);
        self::assertSame(0, $none->count(self::byClass('g-animatedheading-marker')));

        $typing = $this->renderParticle('animatedheading', ['animation' => 'typing', 'words' => "one\ntwo"]);
        self::assertSame(['g-animatedheading-words', 'g-animatedheading-animation-typing'], self::classes($typing->one(self::byClass('g-animatedheading-words'))));
        self::assertSame('typing', $typing->attr("//div[@id='g-animatedheading-animatedheading-1']", 'data-animation'));
        self::assertSame(0, $typing->count(self::byClass('g-animatedheading-marker')), 'Markers are only used by the clip animation.');
        self::assertSame(2, $typing->count(self::byClass('g-animatedheading-word')));

        $marquee = $this->renderParticle('animatedheading', ['animation' => 'marquee', 'words' => "alpha\n beta ", 'marqueedirection' => 'right', 'pausehover' => 'disable']);
        $strip = $marquee->one(self::byClass('g-animatedheading-marquee'));
        self::assertSame(['g-animatedheading-marquee'], self::classes($strip), 'No pause-hover when disabled.');
        self::assertSame('right', $strip->getAttribute('data-direction'));
        self::assertSame(['alpha', 'beta'], array_map(static fn (\DOMElement $b): string => $b->textContent, $marquee->all(self::byClass('g-animatedheading-marquee') . '/span[1]/b')), 'Words are trimmed.');
        self::assertSame('true', $marquee->attr(self::byClass('g-animatedheading-marquee') . '/span[2]', 'aria-hidden'), 'The duplicated strip is hidden from assistive technology.');
        self::assertSame(0, $marquee->count(self::byClass('g-animatedheading-words')));

        $pause = $this->renderParticle('animatedheading', ['animation' => 'marquee']);
        self::assertHasClass('pause-hover', $pause->one(self::byClass('g-animatedheading-marquee')));
    }

    public function testHighlightedModeShapes(): void
    {
        $out = $this->renderParticle('animatedheading', ['mode' => 'highlighted', 'highlighted' => 'amazing', 'shape' => 'cross', 'shaperounded' => 'disable', 'headingcolor' => '#111111', 'fontsize' => 40]);

        $root = $out->one("//div[@id='g-animatedheading-animatedheading-1']");
        self::assertSame('highlighted', $root->getAttribute('data-mode'));
        self::assertSame('#111111', self::cssVar($root, '--gah-heading'));
        self::assertSame('40px', self::cssVar($root, '--gah-size'));

        $highlight = $out->one(self::byClass('g-animatedheading-highlight'));
        self::assertSame(['g-animatedheading-highlight', 'g-animatedheading-shape-cross'], self::classes($highlight));
        self::assertSame('amazing', $out->text(self::byClass('g-animatedheading-highlight') . '/span'));
        self::assertSame(2, $out->count(self::byClass('g-animatedheading-highlight') . '/svg/path'), 'Cross: two strokes.');
        self::assertSame(0, $out->count(self::byClass('g-animatedheading-words')));

        $default = $this->renderParticle('animatedheading', ['mode' => 'highlighted']);
        self::assertSame(['g-animatedheading-highlight', 'g-animatedheading-shape-circle', 'is-rounded'], self::classes($default->one(self::byClass('g-animatedheading-highlight'))));
        self::assertSame('remarkable', $default->text(self::byClass('g-animatedheading-highlight') . '/span'));
        self::assertSame(1, $default->count('//svg/path'));

        $fill = $this->renderParticle('animatedheading', ['mode' => 'highlighted', 'shape' => 'bg-fill']);
        self::assertSame('M0 75h500', $fill->attr('//svg/path', 'd'));
        self::assertSame('g-animatedheading-fill', $fill->attr('//svg/path', 'class'));

        $unknown = $this->renderParticle('animatedheading', ['mode' => 'highlighted', 'shape' => 'hexagon']);
        self::assertSame($default->attr('//svg/path', 'd'), $unknown->attr('//svg/path', 'd'), 'Unknown shape: the circle.');
    }

    public function testEmptyWordsAndUnknownValues(): void
    {
        $out = $this->renderParticle('animatedheading', ['words' => '', 'animation' => '', 'mode' => 'other', 'heading' => 'div', 'duration' => '']);

        self::assertSame(1, $out->count("//div[@id='g-animatedheading-animatedheading-1']/h2"), 'Unknown element: h2.');
        self::assertSame(['websites', 'experiences', 'results'], array_map(static fn (\DOMElement $w): string => $w->textContent, $out->all(self::byClass('g-animatedheading-word'))), 'Empty words: the default words.');
        self::assertSame('600', $out->attr("//div[@id='g-animatedheading-animatedheading-1']", 'data-duration'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $settings = ['heading' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'animation' => self::XSS_ATTR, 'mode' => self::XSS_ATTR_ONLY,
            'duration' => self::XSS_ATTR, 'delay' => self::XSS_ATTR_ONLY, 'headingfont' => self::XSS_ATTR, 'animatedfont' => self::XSS_ATTR_ONLY, 'marker' => 'icon', 'markericon' => self::XSS_ATTR,
            'headingcolor' => self::XSS_ATTR, 'fontsize' => self::XSS_ATTR_ONLY, 'lineheight' => self::XSS_ATTR, 'fontweight' => self::XSS_ATTR_ONLY];
        foreach (['accentcolor', 'shapecolor', 'shapewidth', 'marqueespeed', 'marqueegap', 'wordspacebefore', 'wordspaceafter', 'markergap', 'markeraftergap', 'markersize', 'markerwidth', 'markercolor'] as $i => $key) {
            $settings[$key] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('animatedheading', $settings);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr("//div[@id='g-animatedheading-animatedheading-1']", 'data-animation'));
        self::assertSame(1, $out->count("//div[@id='g-animatedheading-animatedheading-1']/h2"));

        $clip = $this->renderParticle('animatedheading', ['marker' => 'icon', 'markericon' => self::XSS_ATTR]);
        self::assertNoInjectedMarkup($clip);
        self::assertSame(self::XSS_ATTR, $clip->attr(self::byClass('g-animatedheading-marker') . '/i', 'class'));

        $marquee = $this->renderParticle('animatedheading', ['animation' => 'marquee', 'marqueedirection' => self::XSS_ATTR]);
        self::assertNoInjectedMarkup($marquee);
        self::assertSame(self::XSS_ATTR, $marquee->attr(self::byClass('g-animatedheading-marquee'), 'data-direction'));

        $highlight = $this->renderParticle('animatedheading', ['mode' => 'highlighted', 'shape' => self::XSS_ATTR]);
        self::assertNoInjectedMarkup($highlight);

        // Before, after, words and the highlighted text accept HTML by design.
        $raw = $this->renderParticle('animatedheading', ['before' => '<b class="b">B</b>', 'after' => '<b class="a">A</b>', 'words' => '<i class="w">W</i>']);
        self::assertRawHtmlField($raw, self::byClass('g-animatedheading-before') . '/b[@class="b"]');
        self::assertRawHtmlField($raw, '//h2/span/b[@class="a"]');
        self::assertRawHtmlField($raw, self::byClass('g-animatedheading-word') . '/i[@class="w"]');
        self::assertRawHtmlField($this->renderParticle('animatedheading', ['mode' => 'highlighted', 'highlighted' => '<u class="h">H</u>']), '//u[@class="h"]');
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('animatedheading', ['before' => 'Default', 'words' => "a\nb", 'animation' => 'fade']);
        $this->configureParticle('animatedheading', ['before' => 'Outline'], 'about');

        $out = $this->renderParticle('animatedheading', [], 'about');
        self::assertSame('Outline', $out->text(self::byClass('g-animatedheading-before')));
        self::assertSame(['a', 'b'], array_map(static fn (\DOMElement $w): string => $w->textContent, $out->all(self::byClass('g-animatedheading-word'))));
        self::assertSame('fade', $out->attr("//div[@id='g-animatedheading-animatedheading-1']", 'data-animation'));
    }
}
