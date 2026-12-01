<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Video particle: YouTube / Vimeo embeds built from ids or URLs, local and
 * external <video> files, playback options and captions.
 */
final class VideoOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['video'];

    public function testDefaultsRenderAnEmptyOneColumnContainerAndTheScript(): void
    {
        $out = $this->renderParticle('video');

        $container = $out->one("//div[@id='video-1-particle']/div[" . self::hasClass('g-video-container') . ']');
        self::assertHasClass('g-video-container-columns-1', $container);
        self::assertSame(0, $out->count('//iframe | //video | //h2 | //p'), 'No items, title or description by default.');
        self::assertSame(['/assets/common/js/video.js'], $out->scripts('footer'));
    }

    public function testHeaderTitleDescriptionColumnsAndClass(): void
    {
        $out = $this->renderParticle('video', [
            'headertext' => 'Header <em>text</em>',
            'title' => 'Our <b>videos</b>',
            'description' => 'Some description',
            'columns' => 3,
            'class' => 'my-videos',
        ]);

        $container = $out->first('//div[' . self::hasClass('g-video-container') . ']');
        self::assertHasClass('g-video-container-columns-3', $container);
        self::assertHasClass('my-videos', $container);
        self::assertSame('Header text', $out->text('//div[@class="g-headertext"]'));
        self::assertSame('videos', $out->text('//h2[@class="g-title"]/b'), 'Title accepts HTML by design.');
        self::assertSame('Some description', $out->text('//p[@class="g-description"]'));
    }

    public function testYoutubeEmbedFromUrlWithOptions(): void
    {
        $out = $this->renderParticle('video', ['items' => [
            ['source' => 'youtube', 'video' => 'https://www.youtube.com/watch?v=abc123XYZ', 'autoplay' => 'enabled', 'loop' => 'enabled', 'controls' => 'enabled', 'info' => 'disabled', 'related' => 'enabled', 'muted' => 'enabled', 'start' => 42, 'caption' => 'First <i>clip</i>', 'caption2' => 'Second line'],
        ]]);

        $iframe = $out->one('//div[@id="g-video-1-1"]/iframe');
        $src = $iframe->getAttribute('src');
        self::assertStringStartsWith('https://www.youtube.com/embed/abc123XYZ?', $src);
        self::assertSame(['enablejsapi' => '1', 'showinfo' => '0', 'autoplay' => '1', 'controls' => '1', 'loop' => '1', 'playlist' => 'abc123XYZ', 'rel' => '1', 'mute' => '1', 'start' => '42'], self::query($src));
        self::assertSame('youtube', $iframe->getAttribute('data-video-provider'));
        self::assertSame('First <i>clip</i>', $iframe->getAttribute('title'), 'The caption is the iframe title (escaped).');
        self::assertSame('true', $out->attr('//div[@id="g-video-1-1"]', 'data-video-autoplay'));
        self::assertSame('clip', $out->text('//div[@class="g-video-caption"]/i'), 'Captions accept HTML by design.');
        self::assertSame('Second line', $out->text('//div[@class="g-video-caption2"]'));
    }

    public function testYoutubeShortUrlAndDisabledOptions(): void
    {
        $out = $this->renderParticle('video', ['items' => [
            ['source' => 'youtube', 'video' => 'https://youtu.be/shortID', 'autoplay' => 'disabled', 'loop' => 'disabled', 'controls' => 'disabled', 'muted' => 'disabled'],
        ]]);

        $src = $out->attr('//iframe', 'src');
        self::assertStringStartsWith('https://www.youtube.com/embed/shortID?', $src);
        $query = self::query($src);
        self::assertSame('0', $query['autoplay']);
        self::assertSame('0', $query['controls']);
        self::assertSame('0', $query['mute']);
        self::assertSame('0', $query['start'], 'Start defaults to 0.');
        self::assertArrayNotHasKey('loop', $query);
        self::assertArrayNotHasKey('playlist', $query);
        self::assertSame('YouTube video', $out->attr('//iframe', 'title'));
        self::assertSame('false', $out->attr('//div[@id="g-video-1-1"]', 'data-video-autoplay'));
    }

    public function testVimeoEmbedFromUrl(): void
    {
        $out = $this->renderParticle('video', ['title' => 'Showreel', 'items' => [
            ['source' => 'vimeo', 'video' => 'https://vimeo.com/123456', 'autoplay' => 'disabled', 'loop' => 'enabled', 'muted' => 'enabled'],
            ['source' => 'vimeo', 'video' => 'https://vimeo.com/ondemand/789'],
        ]]);

        $iframes = $out->all('//iframe[@data-video-provider="vimeo"]');
        self::assertCount(2, $iframes);
        self::assertStringStartsWith('https://player.vimeo.com/video/123456?', $iframes[0]->getAttribute('src'));
        self::assertSame(['api' => '1', 'autoplay' => '0', 'loop' => '1', 'muted' => '1'], self::query($iframes[0]->getAttribute('src')));
        self::assertStringStartsWith('https://player.vimeo.com/video/789?', $iframes[1]->getAttribute('src'));
        self::assertSame('Showreel', $iframes[0]->getAttribute('title'), 'Without a caption the particle title names the iframe.');
        self::assertSame(['g-video-1-1', 'g-video-1-2'], array_map(static fn (\DOMElement $e): string => $e->getAttribute('id'), $out->all('//div[@data-video-controller]')));
    }

    public function testVideoIdsCannotInjectEmbedParameters(): void
    {
        // A video id is a path segment: "&", "?" and "#" must be encoded, not passed to the player as parameters.
        $out = $this->renderParticle('video', ['items' => [
            ['source' => 'youtube', 'video' => 'abc&autoplay=1&origin=evil#x', 'autoplay' => 'disabled', 'muted' => 'enabled', 'start' => '5&mute=0'],
            ['source' => 'vimeo', 'video' => '123?h=evil&autoplay=1', 'autoplay' => 'disabled'],
        ]]);

        $iframes = $out->all('//iframe');
        $youtube = self::query($iframes[0]->getAttribute('src'));
        self::assertSame('0', $youtube['autoplay']);
        self::assertArrayNotHasKey('origin', $youtube);
        self::assertSame('5', $youtube['start'], 'The start time is a number of seconds.');
        self::assertSame('1', $youtube['mute'], 'The start value cannot override "muted".');
        self::assertStringStartsWith('https://www.youtube.com/embed/abc%26autoplay%3D1%26origin%3Devil%23x?', $iframes[0]->getAttribute('src'));

        $vimeo = self::query($iframes[1]->getAttribute('src'));
        self::assertSame('0', $vimeo['autoplay']);
        self::assertArrayNotHasKey('h', $vimeo);
    }

    public function testLocalVideoWithPosterSourcesAndPlayButton(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        [$movie, $movieUrl] = $this->mediaImage('movie.webm');
        $out = $this->renderParticle('video', ['items' => [
            ['source' => 'local', 'posterimage' => $image, 'local' => [['file' => $movie], ['file' => '/media/clip.mp4']], 'autoplay' => 'enabled', 'loop' => 'enabled', 'controls' => 'disabled', 'muted' => 'enabled'],
        ]]);

        $video = $out->one('//video');
        self::assertSame($imageUrl, $video->getAttribute('poster'), 'Stream URLs are resolved.');
        foreach (['autoplay', 'loop', 'muted', 'playsinline'] as $attribute) {
            self::assertTrue($video->hasAttribute($attribute), $attribute);
        }
        self::assertFalse($video->hasAttribute('controls'));
        self::assertSame('g-video-nocontrols', $video->getAttribute('class'));
        // libxml does not know <source> is a void element: match nested sources too.
        $sources = $out->all('//video//source');
        self::assertCount(2, $sources);
        self::assertSame($movieUrl, $sources[0]->getAttribute('src'));
        self::assertSame('video/webm', $sources[0]->getAttribute('type'));
        self::assertSame('/media/clip.mp4', $sources[1]->getAttribute('src'));
        self::assertSame('video/mp4', $sources[1]->getAttribute('type'));
        $play = $out->one('//div[' . self::hasClass('g-videolocal-play') . ']');
        self::assertHasClass('pause', $play);
        self::assertSame('Pause video', $play->getAttribute('aria-label'));
    }

    public function testExternalVideoWithControlsHasNoPlayButton(): void
    {
        $out = $this->renderParticle('video', ['items' => [
            ['source' => 'external', 'video' => 'https://cdn.example/movie.mp4', 'controls' => 'enabled', 'autoplay' => 'disabled'],
        ]]);

        $video = $out->one('//video');
        self::assertTrue($video->hasAttribute('controls'));
        self::assertFalse($video->hasAttribute('autoplay'));
        self::assertSame('https://cdn.example/movie.mp4', $out->attr('//video//source', 'src'));
        self::assertSame(0, $out->count('//div[' . self::hasClass('g-videolocal-play') . ']'));
    }

    public function testUnknownSourceAndIncompleteItemsRenderNoPlayer(): void
    {
        $out = $this->renderParticle('video', ['columns' => '', 'items' => [
            ['source' => 'dailymotion', 'video' => 'x'],
            [],
            ['source' => 'local'],
        ]]);

        self::assertSame(3, $out->count('//div[@class="g-video-inner"]'));
        self::assertSame(0, $out->count('//iframe'));
        self::assertSame(0, $out->count('//video//source'), 'A local video without files has no sources.');
        self::assertHasClass('g-video-container-columns-1', $out->first('//div[' . self::hasClass('g-video-container') . ']'), 'Empty columns fall back to 1.');
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('video', [
            'class' => self::XSS_ATTR_ONLY,
            'columns' => self::XSS_ATTR_ONLY,
            'title' => 'Title',
            'items' => [
                ['source' => 'youtube', 'video' => self::XSS_ATTR, 'caption' => 'Caption', 'start' => self::XSS_ATTR_ONLY],
                ['source' => 'vimeo', 'video' => self::XSS_ATTR_ONLY],
                ['source' => 'external', 'video' => self::XSS_ATTR, 'posterimage' => self::XSS_ATTR_ONLY],
                ['source' => 'local', 'local' => [['file' => self::XSS_ATTR]]],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('(//video)[1]//source', 'src'));
        self::assertStringContainsString('onmouseover="alert(1)"', $out->attr('(//video)[1]', 'poster'), 'The poster URL stays inside its attribute.');
    }

    public function testExternalJavascriptUrlStaysInTheAttribute(): void
    {
        $out = $this->renderParticle('video', ['items' => [['source' => 'external', 'video' => self::XSS_URL]]]);

        self::assertJavascriptUrlKept($out, '//video//source/@src');
    }

    public function testTextFieldsAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('video', [
            'headertext' => self::XSS_SCRIPT,
            'title' => '<b class="t">T</b>',
            'description' => '<b class="d">D</b>',
            'items' => [['source' => 'youtube', 'video' => 'id', 'caption' => '<b class="c">C</b>', 'caption2' => '<b class="c2">C2</b>']],
        ]);

        self::assertRawHtmlField($out, '//div[@class="g-headertext"]/script');
        foreach (['t', 'd', 'c', 'c2'] as $class) {
            self::assertRawHtmlField($out, "//b[@class='{$class}']");
        }
        self::assertSame('<b class="c">C</b>', $out->attr('//iframe', 'title'), 'In the iframe title the caption is escaped.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('video', ['title' => 'Default title', 'columns' => 2]);
        $this->configureParticle('video', ['title' => 'Outline title'], 'home');

        $default = $this->renderParticle('video');
        self::assertSame('Default title', $default->text('//h2'));

        $outline = $this->renderParticle('video', [], 'home');
        self::assertSame('Outline title', $outline->text('//h2'));
        self::assertHasClass('g-video-container-columns-2', $outline->first('//div[' . self::hasClass('g-video-container') . ']'), 'Columns are inherited.');
    }
}
