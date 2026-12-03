<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Instagram Gallery particle: Instagram feed (instagram_feed() Twig function),
 * manual gallery and the manual fallback.
 *
 * No network access: the feed is served from the function's own file cache
 * (sys_get_temp_dir()/genesis-instagram/<key>.json), which the tests seed.
 * Without valid credentials the function returns before any request.
 */
final class InstagramGalleryOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['instagramgallery'];

    private const FEED = ['profile' => 'genesis.test', 'accountid' => '1234567890', 'accesstoken' => 'TOKEN-for-tests-only', 'feedlimit' => 3];

    /** @var list<string> */
    private array $cacheFiles = [];

    /**
     * The feed settings of a test. The feed cache of instagram_feed() is a file in the system temp
     * folder keyed by these settings: a token of its own keeps test runs in other processes (parallel
     * CI jobs, other checkouts) from replacing or deleting this test's cache file.
     *
     * @return array<string, mixed>
     */
    private function feed(): array
    {
        return ['accesstoken' => self::FEED['accesstoken'] . '-' . getmypid() . '-' . spl_object_id($this)] + self::FEED;
    }

    protected function tearDown(): void
    {
        foreach ($this->cacheFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function testDefaultsShowTheTitleAndTheMissingCredentialsMessage(): void
    {
        $out = $this->renderParticle('instagramgallery');

        $section = $out->one("//div[@id='instagramgallery-1-particle']/section");
        self::assertSame(['g-instagram-gallery', 'g-instagram-grid', 'g-instagram-ratio-square'], self::classes($section));
        self::assertSame(['--gigallery-cols' => '4', '--gigallery-tablet' => '3', '--gigallery-mobile' => '2', '--gigallery-gap' => '10px', '--gigallery-overlay' => 'rgba(0,0,0,0.55)'], self::cssVars($section->getAttribute('style')));
        $title = $out->one('//section/h3[' . self::hasClass('g-title') . ']');
        self::assertHasClass('text-center', $title);
        self::assertSame('Instagram Gallery', RenderedParticle::normalize($title->textContent));
        self::assertSame('Enter a valid Instagram username.', $out->text('//div[@class="alert alert-warning"]'));
        self::assertSame('status', $out->attr('//div[@class="alert alert-warning"]', 'role'));
        self::assertSame(0, $out->count('//figure'));
        self::assertSame(0, $out->count('//div[@class="g-instagram-profile"]'));
        self::assertSame(['/assets/common/js/genesis-media-lightbox.js'], $out->scripts('footer'));
    }

    public function testMissingCredentialsNeverRenderTheToken(): void
    {
        $out = $this->renderParticle('instagramgallery', ['profile' => 'someone', 'accesstoken' => 'SECRET-TOKEN']);

        self::assertSame('Instagram feed credentials have not been configured.', $out->text('//div[@class="alert alert-warning"]'));
        self::assertStringNotContainsString('SECRET-TOKEN', $out->html);
        $profile = $out->one('//div[' . self::hasClass('g-instagram-profile') . ']/a');
        self::assertSame('https://www.instagram.com/someone/', $profile->getAttribute('href'));
        self::assertSame('_blank', $profile->getAttribute('target'));
        self::assertSame('noopener noreferrer', $profile->getAttribute('rel'));
        self::assertSame('@someone', RenderedParticle::normalize($profile->textContent));

        $hidden = $this->renderParticle('instagramgallery', ['profile' => 'someone', 'showfeederror' => 'disable', 'profilelink' => 'https://example.test/me']);
        self::assertSame(0, $hidden->count('//div[' . self::hasClass('alert') . ']'));
        self::assertSame('https://example.test/me', $hidden->attr('//div[' . self::hasClass('g-instagram-profile') . ']/a', 'href'), 'A custom profile link replaces the generated one.');
    }

    public function testManualGalleryWithLightbox(): void
    {
        [$image, $imageUrl] = $this->mediaImage('photo.jpg');
        $out = $this->renderParticle('instagramgallery', [
            'source' => 'manual', 'title' => '', 'layout' => 'masonry', 'ratio' => 'portrait', 'columns' => 6, 'class' => 'insta',
            'items' => [
                ['title' => 'One', 'image' => $image, 'alt' => 'Alt one', 'caption' => 'Caption <b>one</b>', 'likes' => 5, 'comments' => 2],
                ['title' => 'Two', 'image' => $image, 'mediatype' => 'video', 'mediaurl' => 'https://video.example/1.mp4'],
                ['title' => 'Off', 'image' => $image, 'enabled' => false],
                ['title' => 'No image'],
            ],
        ]);

        $section = $out->one('//section');
        self::assertSame(['g-instagram-gallery', 'g-instagram-masonry', 'g-instagram-ratio-portrait', 'insta'], self::classes($section));
        self::assertSame('6', self::cssVars($section->getAttribute('style'))['--gigallery-cols']);
        self::assertSame(0, $out->count('//h3 | //div[' . self::hasClass('alert') . ']'), 'Manual source: no feed error; empty title: no heading.');

        $figures = $out->all('//figure[@class="g-instagram-item"]');
        self::assertCount(2, $figures, 'Disabled items and items without an image are skipped.');
        $first = $out->one('(//figure)[1]/a');
        self::assertSame($imageUrl, $first->getAttribute('href'));
        self::assertSame('image', $first->getAttribute('data-genesis-lightbox'));
        self::assertSame('Caption one', $first->getAttribute('data-lightbox-title'), 'Lightbox titles are captions without tags.');
        self::assertSame($imageUrl, $out->attr('(//figure)[1]//img', 'src'));
        self::assertSame('Alt one', $out->attr('(//figure)[1]//img', 'alt'));
        self::assertSame('lazy', $out->attr('(//figure)[1]//img', 'loading'));
        self::assertSame('5 2', $out->text('(//figure)[1]//span[@class="g-instagram-stats"]'));
        self::assertSame('Caption one', $out->text('(//figure)[1]/figcaption[@class="visually-hidden"]'));

        $second = $out->one('(//figure)[2]/a');
        self::assertSame('https://video.example/1.mp4', $second->getAttribute('href'));
        self::assertSame('video', $second->getAttribute('data-genesis-lightbox'));
        self::assertSame(1, $out->count('(//figure)[2]//i[@class="fa fa-play"]'));
        self::assertSame('Two', $out->attr('(//figure)[2]//img', 'alt'), 'The item name is the default alt text.');
        self::assertSame('0 0', $out->text('(//figure)[2]//span[@class="g-instagram-stats"]'));
    }

    public function testManualGalleryWithoutLightboxLinksToThePost(): void
    {
        [$image] = $this->mediaImage();
        $out = $this->renderParticle('instagramgallery', ['source' => 'manual', 'lightbox' => 'disable', 'showstats' => 'disable', 'items' => [
            ['title' => 'Linked', 'image' => $image, 'postlink' => 'https://www.instagram.com/p/abc/'],
            ['title' => 'Plain', 'image' => $image],
        ]]);

        $link = $out->one('(//figure)[1]/a');
        self::assertSame('https://www.instagram.com/p/abc/', $link->getAttribute('href'));
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        self::assertSame(0, $out->count('(//figure)[2]/a'), 'Without a post link the image is not linked.');
        self::assertSame(1, $out->count('(//figure)[2]/img'));
        self::assertSame(0, $out->count('//span[@class="g-instagram-stats"]'));
    }

    public function testManualFallbackWhenTheFeedFails(): void
    {
        [$image] = $this->mediaImage();
        $items = [['title' => 'Fallback', 'image' => $image]];

        $fallback = $this->renderParticle('instagramgallery', ['manualfallback' => 'enable', 'items' => $items]);
        self::assertSame(1, $fallback->count('//figure'));
        self::assertSame(1, $fallback->count('//div[' . self::hasClass('alert-warning') . ']'), 'The feed error is still shown.');

        $none = $this->renderParticle('instagramgallery', ['items' => $items]);
        self::assertSame(0, $none->count('//figure'), 'Without the fallback the manual items are not shown for the feed source.');
    }

    public function testFeedItemsFromTheCache(): void
    {
        $this->seedFeed($this->feed(), ['success' => true, 'username' => 'genesis.test', 'profile_picture_url' => '', 'error' => '', 'media' => [
            ['id' => '1', 'caption' => 'Sunset <b>beach</b>', 'media_type' => 'IMAGE', 'image_url' => 'https://cdn.example/1.jpg', 'media_url' => 'https://cdn.example/1.jpg', 'permalink' => 'https://www.instagram.com/p/1/', 'timestamp' => '', 'likes' => 10, 'comments' => 3],
            ['id' => '2', 'caption' => '', 'media_type' => 'VIDEO', 'image_url' => 'https://cdn.example/2.jpg', 'media_url' => 'https://cdn.example/2.mp4', 'permalink' => 'https://www.instagram.com/p/2/', 'timestamp' => '', 'likes' => 0, 'comments' => 0],
        ]]);

        $out = $this->renderParticle('instagramgallery', $this->feed());

        self::assertSame(0, $out->count('//div[' . self::hasClass('alert') . ']'));
        self::assertSame('@genesis.test', $out->text('//div[' . self::hasClass('g-instagram-profile') . ']'));
        self::assertCount(2, $out->all('//figure'));
        self::assertSame('https://cdn.example/1.jpg', $out->attr('(//figure)[1]/a', 'href'));
        self::assertSame('Sunset beach', $out->attr('(//figure)[1]//img', 'alt'));
        self::assertSame('10 3', $out->text('(//figure)[1]//span[@class="g-instagram-stats"]'));
        self::assertSame('https://cdn.example/2.mp4', $out->attr('(//figure)[2]/a', 'href'), 'Videos open the video in the lightbox.');
        self::assertSame('video', $out->attr('(//figure)[2]/a', 'data-genesis-lightbox'));
        self::assertSame('Instagram post', $out->attr('(//figure)[2]//img', 'alt'));
        self::assertStringNotContainsString('TOKEN-for-tests-only', $out->html, 'The access token is never rendered.');

        $permalinks = $this->renderParticle('instagramgallery', ['lightbox' => 'disable'] + $this->feed());
        self::assertSame('https://www.instagram.com/p/1/', $permalinks->attr('(//figure)[1]/a', 'href'));
        self::assertSame('noopener noreferrer', $permalinks->attr('(//figure)[1]/a', 'rel'));
    }

    public function testFeedContentIsEscaped(): void
    {
        $this->seedFeed($this->feed(), ['success' => true, 'username' => 'genesis.test', 'profile_picture_url' => '', 'error' => '', 'media' => [
            ['id' => '1', 'caption' => self::XSS_ATTR . self::XSS_SCRIPT, 'media_type' => 'IMAGE', 'image_url' => self::XSS_ATTR, 'media_url' => self::XSS_ATTR, 'permalink' => self::XSS_ATTR, 'timestamp' => '', 'likes' => self::XSS_SCRIPT, 'comments' => 0],
        ]]);

        $out = $this->renderParticle('instagramgallery', $this->feed());

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//figure//img', 'src'));
        self::assertStringContainsString(self::XSS_SCRIPT, $out->text('//span[@class="g-instagram-stats"]'));
    }

    public function testUnknownHeadingFallsBackToH3(): void
    {
        $out = $this->renderParticle('instagramgallery', ['heading' => 'h3 onmouseover=alert(1)']);

        self::assertNoInjectedMarkup($out);
        self::assertSame('Instagram Gallery', $out->text('//section/h3'));
    }

    public function testManualPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('instagramgallery', [
            'source' => 'manual', 'title' => 'Title', 'profile' => self::XSS_ATTR, 'class' => self::XSS_ATTR_ONLY,
            'layout' => self::XSS_ATTR_ONLY, 'ratio' => self::XSS_ATTR_ONLY, 'titlealignment' => self::XSS_ATTR_ONLY, 'columns' => self::XSS_ATTR_ONLY, 'overlay' => self::XSS_ATTR,
            'items' => [['title' => self::XSS_SCRIPT, 'image' => self::XSS_ATTR_ONLY, 'alt' => self::XSS_ATTR, 'mediaurl' => self::XSS_ATTR, 'caption' => self::XSS_ATTR . self::XSS_SCRIPT, 'likes' => self::XSS_SCRIPT, 'mediatype' => self::XSS_ATTR_ONLY]],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//figure/a', 'href'));
        self::assertSame(self::XSS_ATTR, $out->attr('//figure//img', 'alt'));
        self::assertStringContainsString(self::XSS_ATTR, $out->text('//div[' . self::hasClass('g-instagram-profile') . ']'));

        $js = $this->renderParticle('instagramgallery', ['source' => 'manual', 'lightbox' => 'disable', 'items' => [['image' => '/x.jpg', 'postlink' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//figure/a/@href');
    }

    public function testTitleAcceptsHtmlByDesign(): void
    {
        $out = $this->renderParticle('instagramgallery', ['source' => 'manual', 'title' => '<b class="t">T</b>']);

        self::assertRawHtmlField($out, '//h3/b[@class="t"]');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('instagramgallery', ['source' => 'manual', 'title' => 'Default gallery', 'columns' => 5]);
        $this->configureParticle('instagramgallery', ['title' => 'Outline gallery'], 'home');

        self::assertSame('Default gallery', $this->renderParticle('instagramgallery')->text('//h3'));
        $outline = $this->renderParticle('instagramgallery', [], 'home');
        self::assertSame('Outline gallery', $outline->text('//h3'));
        self::assertSame('5', self::cssVars($outline->attr('//section', 'style'))['--gigallery-cols']);
        self::assertSame(0, $outline->count('//div[' . self::hasClass('alert') . ']'), 'The manual source is inherited.');
    }

    /**
     * Seeds the feed cache of instagram_feed() for these particle settings.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $feed
     */
    private function seedFeed(array $settings, array $feed): void
    {
        $key = hash('sha256', implode('|', [$settings['profile'], $settings['accountid'], $settings['accesstoken'], $settings['apiversion'] ?? 'v23.0', $settings['feedlimit'] ?? 12]));
        $directory = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'genesis-instagram';
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $file = $directory . DIRECTORY_SEPARATOR . $key . '.json';
        file_put_contents($file, json_encode($feed));
        $this->cacheFiles[] = $file;
    }
}
