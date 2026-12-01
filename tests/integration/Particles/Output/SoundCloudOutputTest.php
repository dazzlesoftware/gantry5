<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * SoundCloud particle: player iframe URL built from the track URL and options.
 */
final class SoundCloudOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['soundcloud'];

    private const TRACK = 'https://soundcloud.com/artist/track?in=list&x=1';

    public function testWithoutUrlNoPlayerIsShown(): void
    {
        $out = $this->renderParticle('soundcloud');

        self::assertSame(['g-soundcloud'], self::classes($out->one("//div[@id='soundcloud-1-particle']/section")));
        self::assertSame(0, $out->count('//iframe'));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testDefaultPlayerParameters(): void
    {
        $out = $this->renderParticle('soundcloud', ['url' => self::TRACK]);

        $iframe = $out->one('//section/iframe[@class="g-soundcloud-player"]');
        $src = $iframe->getAttribute('src');
        self::assertStringStartsWith('https://w.soundcloud.com/player/?', $src);
        self::assertSame([
            'url' => self::TRACK,
            'color' => '#ff5500',
            'auto_play' => 'false',
            'hide_related' => 'false',
            'show_comments' => 'true',
            'show_user' => 'true',
            'show_reposts' => 'false',
            'visual' => 'false',
        ], self::query($src), 'The track URL is encoded as one parameter.');
        self::assertSame('166', $iframe->getAttribute('height'));
        self::assertSame('SoundCloud player', $iframe->getAttribute('title'));
        self::assertSame('lazy', $iframe->getAttribute('loading'));
    }

    public function testOptionsChangeThePlayer(): void
    {
        $out = $this->renderParticle('soundcloud', [
            'url' => self::TRACK, 'title' => 'Latest <i>tracks</i>', 'heading' => 'h5', 'class' => 'sc',
            'height' => 300, 'color' => '#00aa00', 'autoplay' => 'enable', 'hidecomments' => 'enable',
            'showuser' => 'disable', 'showreposts' => 'enable', 'visual' => 'enable',
        ]);

        self::assertHasClass('sc', $out->one('//section'));
        self::assertSame('tracks', $out->text('//section/h5[@class="g-title"]/i'), 'Heading element and HTML title.');
        $iframe = $out->one('//iframe');
        self::assertSame('300', $iframe->getAttribute('height'));
        self::assertSame('Latest <i>tracks</i>', $iframe->getAttribute('title'));
        $query = self::query($iframe->getAttribute('src'));
        self::assertSame(['#00aa00', 'true', 'false', 'false', 'true', 'true'], [$query['color'], $query['auto_play'], $query['show_comments'], $query['show_user'], $query['show_reposts'], $query['visual']]);
    }

    public function testColorCannotInjectPlayerParameters(): void
    {
        $out = $this->renderParticle('soundcloud', ['url' => self::TRACK, 'color' => 'red&auto_play=true&visual=true#']);

        $query = self::query($out->attr('//iframe', 'src'));
        self::assertSame('false', $query['auto_play'] ?? null, 'The color is one encoded parameter.');
        self::assertSame('false', $query['visual'] ?? null);
        self::assertSame('red&auto_play=true&visual=true#', $query['color']);
    }

    public function testUnknownHeadingFallsBackToH3(): void
    {
        $out = $this->renderParticle('soundcloud', ['title' => 'Title', 'heading' => 'h3 onmouseover=alert(1)']);

        self::assertNoInjectedMarkup($out);
        self::assertSame('Title', $out->text('//section/h3[@class="g-title"]'));

        $div = $this->renderParticle('soundcloud', ['title' => 'Title', 'heading' => 'div']);
        self::assertSame(1, $div->count('//section/h3'), 'Only heading elements are allowed.');
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('soundcloud', [
            'url' => self::XSS_ATTR, 'class' => self::XSS_ATTR_ONLY, 'title' => 'Title',
            'height' => self::XSS_ATTR_ONLY, 'color' => self::XSS_ATTR,
        ]);

        self::assertNoInjectedMarkup($out);
        $query = self::query($out->attr('//iframe', 'src'));
        self::assertSame(self::XSS_ATTR, $query['url']);
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//iframe', 'height'));
    }

    public function testTitleAcceptsHtmlByDesignButIsTextInTheIframeTitle(): void
    {
        $out = $this->renderParticle('soundcloud', ['url' => self::TRACK, 'title' => self::XSS_SCRIPT]);

        self::assertRawHtmlField($out, '//h3[@class="g-title"]/script');
        self::assertSame(self::XSS_SCRIPT, $out->attr('//iframe', 'title'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('soundcloud', ['url' => self::TRACK, 'height' => 200]);
        $this->configureParticle('soundcloud', ['visual' => 'enable'], 'home');

        $default = $this->renderParticle('soundcloud');
        self::assertSame('false', self::query($default->attr('//iframe', 'src'))['visual']);

        $outline = $this->renderParticle('soundcloud', [], 'home');
        self::assertSame('true', self::query($outline->attr('//iframe', 'src'))['visual']);
        self::assertSame('200', $outline->attr('//iframe', 'height'), 'Height is inherited.');
    }
}
