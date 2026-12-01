<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Testimonial Card: a Bootstrap card with review, author (avatar, name,
 * designation, link) and optional star rating; or the first CMS item.
 */
final class TestimonialcardOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['testimonialcard'];

    private const ROOT = "//section[@id='g-testimonial-testimonialcard-1']";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('testimonialcard');

        $root = $out->one("//div[@id='testimonialcard-1-particle']" . '/section');
        foreach (['g-testimonial', 'card', 'border-0'] as $class) {
            self::assertHasClass($class, $root);
        }
        self::assertSame('g-testimonial-testimonialcard-1', $root->getAttribute('id'));
        foreach (['--g-testimonial-align: left', '--g-testimonial-avatar-size: 64px', '--g-testimonial-quote-size: 48px', '--g-testimonial-quote-color: #edeef2', '--g-testimonial-rating-color: #f5a623'] as $declaration) {
            self::assertStringContainsString($declaration, $root->getAttribute('style'));
        }
        self::assertStringNotContainsString('--g-testimonial-name-color', $root->getAttribute('style'));
        self::assertSame(1, $out->count(self::ROOT . '/div[@class="card-body"]'));
        self::assertSame(0, $out->count('//*[@class="card-title"]'), 'No title by default.');
        self::assertSame('“', $out->text('//blockquote/span[@class="g-testimonial-quote-icon"]'));
        self::assertStringStartsWith('Anim pariatur cliche', $out->text('//div[@class="g-testimonial-review"]'));
        self::assertSame('John Doe', $out->text('//strong[@class="g-testimonial-name"]'));
        self::assertSame('CEO, Company', $out->text('//span[@class="g-testimonial-designation"]'));
        self::assertSame(0, $out->count('//div[@class="g-testimonial-rating"] | //img | //a'), 'Rating disabled, no avatar, no link.');
        self::assertSame('blockquote', $out->first('//div[contains(@class, "g-testimonial-author")]/preceding-sibling::blockquote')->nodeName, 'Author below the quote.');
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testConfiguredCard(): void
    {
        $out = $this->renderParticle('testimonialcard', [
            'title' => 'What they say', 'heading' => 'h2', 'review' => '<p>Superb</p>', 'name' => 'Ann', 'designation' => 'CTO',
            'link' => 'https://ann.example', 'target' => '_blank', 'avatar' => '/images/ann.jpg', 'avataralt' => 'Ann smiling',
            'avatarshape' => 'rounded', 'authorposition' => 'top', 'authorlayout' => 'stacked', 'showquote' => 'disable',
            'ratingenabled' => 'enable', 'rating' => 4, 'namecolor' => '#123456', 'class' => 'my-card',
        ]);

        $root = $out->one(self::ROOT);
        self::assertHasClass('my-card', $root);
        self::assertStringContainsString('--g-testimonial-name-color: #123456', $root->getAttribute('style'));
        self::assertSame('What they say', $out->text(self::ROOT . '/div/h2[@class="card-title"]'));
        self::assertSame('Superb', $out->text('//div[@class="g-testimonial-review"]/p'));
        self::assertSame(0, $out->count('//span[@class="g-testimonial-quote-icon"]'));

        $link = $out->one('//a[@class="g-testimonial-author-link"]');
        self::assertSame('https://ann.example', $link->getAttribute('href'));
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        self::assertSame('g-testimonial-author g-testimonial-author-stacked', $out->attr('//a/div', 'class'));
        $avatar = $out->one('//img');
        self::assertSame('/images/ann.jpg', $avatar->getAttribute('src'));
        self::assertSame('Ann smiling', $avatar->getAttribute('alt'));
        self::assertSame('g-testimonial-avatar g-testimonial-avatar-rounded', $avatar->getAttribute('class'));
        self::assertSame('blockquote', $out->first('//a[@class="g-testimonial-author-link"]/following-sibling::blockquote')->nodeName, 'Author above the quote.');

        self::assertSame('4 out of 5 stars', $out->attr('//div[@class="g-testimonial-rating"]', 'aria-label'));
        self::assertSame(4, $out->count('//div[@class="g-testimonial-rating"]/span[@class="is-rated"]'));
        self::assertSame(1, $out->count('//div[@class="g-testimonial-rating"]/span[@class="is-unrated"]'));
    }

    public function testInvalidAndEdgeValues(): void
    {
        $out = $this->renderParticle('testimonialcard', ['ratingenabled' => 'enable', 'rating' => 0, 'heading' => 'h9', 'title' => 'T', 'name' => '', 'designation' => '', 'avatarsize' => 'big', 'target' => 'nowhere', 'link' => '/x']);

        self::assertSame('0 out of 5 stars', $out->attr('//div[@class="g-testimonial-rating"]', 'aria-label'), 'Rating 0 (blueprint min) is not replaced by 5.');
        self::assertSame(5, $out->count('//span[@class="is-unrated"]'));
        self::assertSame('T', $out->text(self::ROOT . '/div/h3'), 'Unknown heading: h3.');
        self::assertSame(0, $out->count('//strong | //span[@class="g-testimonial-designation"]'));
        self::assertFalse($out->one('//a')->hasAttribute('rel'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('testimonialcard', [
            'title' => 'T', 'heading' => self::XSS_ATTR_ONLY, 'name' => self::XSS_SCRIPT, 'designation' => self::XSS_ATTR,
            'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'avatar' => self::XSS_ATTR, 'avataralt' => self::XSS_ATTR_ONLY,
            'avatarshape' => self::XSS_ATTR, 'authorlayout' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'quotecolor' => self::XSS_ATTR_ONLY,
            'class' => self::XSS_ATTR_ONLY, 'ratingenabled' => 'enable', 'rating' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//strong'), 'Names are text.');
        self::assertSame(self::XSS_ATTR, $out->text('//span[@class="g-testimonial-designation"]'));
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));

        $js = $this->renderParticle('testimonialcard', ['link' => self::XSS_URL]);
        self::assertJavascriptUrlKept($js, '//a/@href');

        $raw = $this->renderParticle('testimonialcard', ['title' => '<em class="t">T</em>', 'review' => '<q class="r">R</q>']);
        self::assertRawHtmlField($raw, '//h3/em[@class="t"]');
        self::assertRawHtmlField($raw, '//div[@class="g-testimonial-review"]/q[@class="r"]', 'Review (textarea) is HTML.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('testimonialcard', ['name' => 'Default Name', 'designation' => 'Default Role']);
        $this->configureParticle('testimonialcard', ['name' => 'Outline Name'], 'about');

        self::assertSame('Default Name', $this->renderParticle('testimonialcard')->text('//strong'));
        $outline = $this->renderParticle('testimonialcard', [], 'about');
        self::assertSame('Outline Name', $outline->text('//strong'));
        self::assertSame('Default Role', $outline->text('//span[@class="g-testimonial-designation"]'));
    }

    public function testCmsSourceWithoutProviderKeepsTheManualTestimonial(): void
    {
        $out = $this->renderIsolated('testimonialcard', ['content' => ['source' => 'joomla.articles'], 'name' => 'Manual']);

        self::assertSame('Manual', $out->text('//strong'));
    }

    public function testCmsSourceShowsTheFirstItem(): void
    {
        $provider = $this->useProvider([FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry']), FakeContentProvider::item(2)]);
        $out = $this->renderIsolated('testimonialcard', ['content' => self::cmsSource(['limit' => 6]), 'name' => 'Manual', 'review' => 'Manual review']);

        self::assertSame('Tom & Jerry', $out->text('//strong'), 'HTML-safe title decoded, then escaped once.');
        self::assertSame('Category 1', $out->text('//span[@class="g-testimonial-designation"]'));
        self::assertSame('CMS excerpt 1', $out->text('//div[@class="g-testimonial-review"]'));
        self::assertSame('/images/cms-1.jpg', $out->attr('//img', 'src'));
        self::assertSame('CMS alt 1', $out->attr('//img', 'alt'));
        self::assertSame('/posts/cms-1', $out->attr('//a', 'href'));
        self::assertQuery($provider, ['limit' => 1]);
        self::assertTemplateIsPlatformNeutral('testimonialcard');
    }

    public function testCmsSourceWithoutResultsShowsAnEmptyCard(): void
    {
        $this->useProvider([]);
        $out = $this->renderIsolated('testimonialcard', ['content' => self::cmsSource(), 'name' => 'Manual']);

        self::assertSame(0, $out->count('//strong | //img | //a'), 'Manual fields are not shown for a CMS source.');
        self::assertSame('', $out->text('//div[@class="g-testimonial-review"]'));
    }
}
