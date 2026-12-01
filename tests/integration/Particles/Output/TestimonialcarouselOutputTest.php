<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Testimonial Carousel: testimonials (message, avatar, rating stars, client
 * name and designation) and the carousel settings as data attributes.
 */
final class TestimonialcarouselOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['testimonialcarousel'];

    private const ROOT = "//div[@id='testimonialcarousel-1-particle']/section";

    public function testDefaults(): void
    {
        $out = $this->renderParticle('testimonialcarousel');

        $root = $out->one(self::ROOT);
        foreach (['g-testimonial-carousel', 'g-testimonial-layout-card', 'text-center'] as $class) {
            self::assertHasClass($class, $root);
        }
        foreach (['data-autoplay' => 'enable', 'data-interval' => '5000', 'data-speed' => '500', 'data-pause-hover' => 'enable', 'data-loop' => 'enable'] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        foreach (['--gtc-desktop:1', '--gtc-gap:24px', '--gtc-bg:#ffffff', '--gtc-accent:#3366ff', '--gtc-padding:2rem'] as $declaration) {
            self::assertStringContainsString($declaration, $root->getAttribute('style'));
        }
        self::assertSame(1, $out->count('//button[@data-testimonial-prev]'));
        self::assertSame(1, $out->count('//button[@data-testimonial-next]'));
        self::assertSame(1, $out->count('//div[@data-testimonial-dots]'));
        self::assertSame(0, $out->count('//article'));
        self::assertScriptAdded($out, 'js/genesis-testimonialcarousel.js');
    }

    public function testManualItems(): void
    {
        $out = $this->renderParticle('testimonialcarousel', ['title' => 'Clients', 'items' => [
            ['name' => 'Ann', 'designation' => 'CEO', 'avatar' => '/images/ann.jpg', 'message' => '<p>Great</p>', 'rating' => 3, 'link' => 'https://ann.example'],
            ['name' => 'Off', 'enabled' => false],
            ['name' => 'Ben', 'message' => 'Good'],
        ]]);

        self::assertSame('Clients', $out->text(self::ROOT . '/h3[@class="g-title"]'));
        $articles = $out->all('//article[@class="g-testimonial-carousel-item"]');
        self::assertCount(2, $articles, 'Disabled testimonials are skipped.');
        self::assertSame(['Ann', 'Ben'], self::texts($out, '//div[@class="g-testimonial-carousel-client"]/descendant::strong'));

        $ann = '//article[1]';
        self::assertSame(1, $out->count("{$ann}/i[contains(@class, 'fa-quote-left')]"));
        $avatar = $out->one("{$ann}/img");
        self::assertSame('/images/ann.jpg', $avatar->getAttribute('src'));
        self::assertSame('Ann', $avatar->getAttribute('alt'));
        self::assertSame('Great', $out->text("{$ann}/div[@class='g-testimonial-carousel-message']/p"));
        self::assertSame('3 out of 5 stars', $out->attr("{$ann}/div[@class='g-testimonial-carousel-rating']", 'aria-label'));
        self::assertSame(['fa fa-star', 'fa fa-star', 'fa fa-star', 'fa fa-star-o', 'fa fa-star-o'], array_map(static fn (\DOMElement $i): string => $i->getAttribute('class'), $out->all("{$ann}/div[@class='g-testimonial-carousel-rating']/i")));
        self::assertSame('https://ann.example', $out->attr("{$ann}//a", 'href'));
        self::assertSame('CEO', $out->text("{$ann}//small"));

        self::assertSame('5 out of 5 stars', $out->attr('//article[2]/div[@class="g-testimonial-carousel-rating"]', 'aria-label'), 'Rating defaults to 5.');
        self::assertSame(0, $out->count('//article[2]/img | //article[2]//a | //article[2]//small'));
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('testimonialcarousel', [
            'layout' => 'split', 'alignment' => 'left', 'showquote' => 'disable', 'showrating' => 'disable', 'arrows' => 'disable',
            'bullets' => 'disable', 'autoplay' => 'disable', 'itemsdesktop' => 3, 'class' => 'my-tc', 'items' => [['name' => 'A', 'message' => 'M']],
        ]);

        $root = $out->one(self::ROOT);
        foreach (['g-testimonial-layout-split', 'text-left', 'my-tc'] as $class) {
            self::assertHasClass($class, $root);
        }
        self::assertSame('disable', $root->getAttribute('data-autoplay'));
        self::assertStringContainsString('--gtc-desktop:3', $root->getAttribute('style'));
        self::assertSame(0, $out->count('//i[contains(@class, "fa-quote-left")] | //div[@class="g-testimonial-carousel-rating"] | //button | //div[@data-testimonial-dots]'));
    }

    public function testInvalidValues(): void
    {
        $out = $this->renderParticle('testimonialcarousel', ['interval' => 'soon', 'items' => [[], 'x', ['message' => 'No name', 'rating' => 'abc'], ['name' => 'Zero', 'rating' => 0]]]);

        self::assertSame(2, $out->count('//article'));
        self::assertSame(5, $out->count('//article[1]/div[@class="g-testimonial-carousel-rating"]/i'));
        self::assertSame('', $out->text('//article[1]//strong'));
        // Blueprint: min 0. A zero rating showed five stars ("5 out of 5").
        self::assertSame('0 out of 5 stars', $out->attr('//article[2]/div[@class="g-testimonial-carousel-rating"]', 'aria-label'));
        self::assertSame(5, $out->count('//article[2]/div[@class="g-testimonial-carousel-rating"]/i[@class="fa fa-star-o"]'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('testimonialcarousel', [
            'class' => self::XSS_ATTR_ONLY, 'layout' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'autoplay' => self::XSS_ATTR,
            'interval' => self::XSS_ATTR_ONLY, 'background' => self::XSS_ATTR, 'padding' => self::XSS_ATTR_ONLY,
            'items' => [['name' => self::XSS_SCRIPT, 'designation' => self::XSS_ATTR, 'avatar' => self::XSS_ATTR, 'rating' => self::XSS_ATTR_ONLY, 'link' => self::XSS_ATTR, 'message' => 'M']],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//strong'), 'Client names are text.');
        self::assertSame(self::XSS_ATTR, $out->text('//small'));
        self::assertSame(self::XSS_SCRIPT, $out->attr('//article/img', 'alt'));

        $js = $this->renderParticle('testimonialcarousel', ['items' => [['name' => 'N', 'link' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//div[@class="g-testimonial-carousel-client"]/a/@href');

        $raw = $this->renderParticle('testimonialcarousel', ['title' => '<em class="t">T</em>', 'items' => [['name' => 'N', 'message' => '<q class="m">M</q>']]]);
        self::assertRawHtmlField($raw, self::ROOT . '/h3/em[@class="t"]');
        self::assertRawHtmlField($raw, '//div[@class="g-testimonial-carousel-message"]/q[@class="m"]', 'Message (textarea) is HTML.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('testimonialcarousel', ['layout' => 'centered', 'items' => [['name' => 'Default']]]);
        $this->configureParticle('testimonialcarousel', ['items' => [['name' => 'Outline']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('testimonialcarousel'), '//strong'));
        $outline = $this->renderParticle('testimonialcarousel', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//strong'));
        self::assertHasClass('g-testimonial-layout-centered', $outline->one(self::ROOT));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('testimonialcarousel', ['content' => ['source' => 'joomla.articles'], 'items' => [['name' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//strong'));

        $provider = $this->useProvider([FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry', 'fields' => ['stars' => ['label' => 'Stars', 'value' => 2]]]), FakeContentProvider::item(2)]);
        $out = $this->renderIsolated('testimonialcarousel', ['content' => self::cmsSource(['fields' => [['rating' => 'stars']]])]);

        self::assertSame(['Tom & Jerry', 'CMS Title 2'], self::texts($out, '//strong'), 'HTML-safe CMS titles are decoded before escaping (no double escaping).');
        self::assertSame('Tom & Jerry', $out->attr('//article[1]/img', 'alt'));
        self::assertSame('/images/cms-1.jpg', $out->attr('//article[1]/img', 'src'));
        self::assertSame('Category 1', $out->text('//article[1]//small'));
        self::assertSame('/posts/cms-1', $out->attr('//article[1]//a', 'href'));
        self::assertSame('CMS excerpt 1', $out->text('//article[1]/div[@class="g-testimonial-carousel-message"]'));
        self::assertSame('2 out of 5 stars', $out->attr('//article[1]/div[@class="g-testimonial-carousel-rating"]', 'aria-label'), 'Mapped rating custom field.');
        self::assertSame('5 out of 5 stars', $out->attr('//article[2]/div[@class="g-testimonial-carousel-rating"]', 'aria-label'), 'Rating 5 without the field.');
        self::assertQuery($provider, ['withFields' => true]);
        self::assertTemplateIsPlatformNeutral('testimonialcarousel');
    }
}
