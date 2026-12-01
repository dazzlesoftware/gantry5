<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Audio Player particle: playlist of local or external tracks, labels,
 * cover images, links and the optional scrollbar.
 */
final class AudioPlayerOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['audioplayer'];

    public function testWithoutTracksOnlyTheContainerIsShown(): void
    {
        $out = $this->renderParticle('audioplayer');

        $root = $out->one("//div[@id='audioplayer-1-particle']/div[@id='audioplayer-1']");
        self::assertSame(['g-audioplayer'], self::classes($root));
        self::assertSame('audioplayer-1', $root->getAttribute('data-audioplayer-id'));
        self::assertTrue($root->hasAttribute('data-audioplayer'));
        self::assertSame(0, $out->count('//audio | //ol | //h2'));
        self::assertSame(['/assets/common/js/audioplayer.js'], $out->scripts('footer'));
    }

    public function testPlaylistOfLocalAndExternalTracks(): void
    {
        [$file, $fileUrl] = $this->mediaImage('song.mp3');
        [$cover, $coverUrl] = $this->mediaImage('cover.jpg');
        $out = $this->renderParticle('audioplayer', [
            'title' => 'My <b>mix</b>',
            'class' => 'mix',
            'nowplaying' => 'On air',
            'items' => [
                ['title' => 'Local', 'artist' => 'Artist', 'tracktitle' => 'Song', 'localurl' => $file, 'cover' => $cover, 'link' => 'https://shop.example/1', 'linktext' => 'Buy'],
                ['title' => 'Remote', 'source' => 'external', 'externalurl' => 'https://cdn.example/a.mp3', 'tracktitle' => 'Only title'],
                ['title' => 'Named', 'source' => 'external', 'externalurl' => 'https://cdn.example/b.mp3', 'artist' => 'Only artist'],
                ['title' => 'Fallback', 'source' => 'external', 'externalurl' => 'https://cdn.example/c.mp3'],
                ['source' => 'external', 'externalurl' => 'https://cdn.example/d.mp3'],
            ],
        ]);

        self::assertHasClass('mix', $out->one('//div[@id="audioplayer-1"]'));
        self::assertSame('mix', $out->text('//h2[@class="g-title"]/b'), 'Title accepts HTML by design.');
        self::assertSame('On air', $out->text('//div[@class="g-audioplayer-nowplaying"]'));
        self::assertSame(1, $out->count('//audio[@preload="metadata"]'));

        $links = $out->all('//li[@data-audioplayer-track]/a[@data-src]');
        self::assertCount(5, $links);
        self::assertSame([$fileUrl, 'https://cdn.example/a.mp3', 'https://cdn.example/b.mp3', 'https://cdn.example/c.mp3', 'https://cdn.example/d.mp3'], array_map(static fn (\DOMElement $a): string => $a->getAttribute('href'), $links));
        self::assertSame($fileUrl, $links[0]->getAttribute('data-src'));
        self::assertSame($coverUrl, $links[0]->getAttribute('data-cover'));
        self::assertSame('', $links[1]->getAttribute('data-cover'));
        self::assertSame(['Artist - Song', 'Only title', 'Only artist', 'Fallback', 'Audio track'], array_map(static fn (\DOMElement $a): string => RenderedParticle::normalize($a->textContent), $links));

        $buy = $out->one('//div[@class="g-audioplayer-button"]/a[@class="button"]');
        self::assertSame('https://shop.example/1', $buy->getAttribute('href'));
        self::assertSame('Buy', $buy->textContent);
        self::assertSame(0, $out->count('//div[' . self::hasClass('g-audioplayer-fadeout') . ']'), 'No scrollbar by default.');
    }

    public function testTracksWithoutAUrlAreSkippedAndLinkTextDefaults(): void
    {
        $out = $this->renderParticle('audioplayer', ['items' => [
            ['title' => 'No file'],
            ['title' => 'No URL', 'source' => 'external'],
            ['title' => 'Ok', 'source' => 'external', 'externalurl' => 'https://cdn.example/a.mp3', 'link' => '/more'],
        ]]);

        self::assertSame(1, $out->count('//li[@data-audioplayer-track]'));
        self::assertSame('Learn more', $out->text('//a[@class="button"]'));
    }

    public function testScrollbarLimitsThePlaylistHeight(): void
    {
        $out = $this->renderParticle('audioplayer', ['scrollbar' => 'scrollbar', 'overflow' => 200, 'items' => [['source' => 'external', 'externalurl' => 'https://cdn.example/a.mp3']]]);

        $style = $out->attr('//div[@class="g-audioplayer-playlist"]', 'style');
        self::assertSame(['overflow-y' => 'auto', 'max-height' => '200px'], self::cssVars($style));
        self::assertSame(1, $out->count('//div[@class="g-audioplayer-fadeout"]'));

        $default = $this->renderParticle('audioplayer', ['scrollbar' => 'scrollbar', 'items' => [['source' => 'external', 'externalurl' => 'https://cdn.example/a.mp3']]]);
        self::assertSame('350px', self::cssVars($default->attr('//div[@class="g-audioplayer-playlist"]', 'style'))['max-height'], 'Blueprint default height.');
    }

    public function testUnknownValuesFallBack(): void
    {
        $out = $this->renderParticle('audioplayer', ['scrollbar' => 'sideways', 'nowplaying' => '', 'items' => [['source' => 'cloud', 'localurl' => '/media/a.mp3', 'externalurl' => 'https://cdn.example/x.mp3']]]);

        self::assertFalse($out->one('//div[@class="g-audioplayer-playlist"]')->hasAttribute('style'));
        self::assertSame('/media/a.mp3', $out->attr('//li/a[@data-src]', 'href'), 'An unknown source is treated as a local file.');
        self::assertSame('Now Playing', $out->text('//div[@class="g-audioplayer-nowplaying"]'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('audioplayer', [
            'class' => self::XSS_ATTR_ONLY,
            'nowplaying' => self::XSS_SCRIPT,
            'scrollbar' => 'scrollbar',
            'overflow' => self::XSS_ATTR,
            'items' => [
                ['source' => 'external', 'externalurl' => self::XSS_ATTR, 'artist' => self::XSS_SCRIPT, 'tracktitle' => self::XSS_ATTR, 'cover' => self::XSS_ATTR_ONLY, 'link' => self::XSS_ATTR, 'linktext' => self::XSS_SCRIPT],
                ['source' => 'external', 'externalurl' => 'https://cdn.example/a.mp3', 'title' => self::XSS_SCRIPT],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//div[@class="g-audioplayer-nowplaying"]'));
        $links = $out->all('//li/a[@data-src]');
        self::assertSame(self::XSS_ATTR, $links[0]->getAttribute('href'));
        self::assertSame(self::XSS_SCRIPT . ' - ' . self::XSS_ATTR, $links[0]->textContent, 'Track labels are text.');
        self::assertSame(self::XSS_SCRIPT, $links[1]->textContent);
        self::assertSame(self::XSS_SCRIPT, $out->text('//a[@class="button"]'));
    }

    public function testJavascriptUrlsStayInTheirAttributes(): void
    {
        $out = $this->renderParticle('audioplayer', ['items' => [['source' => 'external', 'externalurl' => self::XSS_URL, 'link' => self::XSS_URL]]]);

        self::assertJavascriptUrlKept($out, '//li/a[@data-src]/@href');
        self::assertJavascriptUrlKept($out, '//a[@class="button"]/@href');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $tracks = [['source' => 'external', 'externalurl' => 'https://cdn.example/a.mp3']];
        $this->configureParticle('audioplayer', ['nowplaying' => 'Default', 'items' => $tracks]);
        $this->configureParticle('audioplayer', ['nowplaying' => 'Outline'], 'home');

        self::assertSame('Default', $this->renderParticle('audioplayer')->text('//div[@class="g-audioplayer-nowplaying"]'));
        $outline = $this->renderParticle('audioplayer', [], 'home');
        self::assertSame('Outline', $outline->text('//div[@class="g-audioplayer-nowplaying"]'));
        self::assertSame(1, $outline->count('//li[@data-audioplayer-track]'), 'Tracks are inherited.');
    }
}
