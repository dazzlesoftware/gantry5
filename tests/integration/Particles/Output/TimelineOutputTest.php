<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Timeline: one card per enabled item with date range, image, linked title,
 * subtitle and content; legacy "timeline" collection fallback.
 */
final class TimelineOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['timeline'];

    private const ROOT = "//div[@id='timeline-1-particle']/section";

    public function testDefaults(): void
    {
        $out = $this->renderParticle('timeline');

        $root = $out->one(self::ROOT);
        self::assertHasClass('g-timeline', $root);
        self::assertHasClass('g-timeline-alternate', $root);
        foreach (['--gtl-line:#dddddd', '--gtl-marker:#3366ff', '--gtl-card-bg:#ffffff', '--gtl-gap:32px'] as $declaration) {
            self::assertStringContainsString($declaration, $root->getAttribute('style'));
        }
        self::assertSame(1, $out->count(self::ROOT . '/div[@class="g-timeline-list"]'));
        self::assertSame(0, $out->count('//article'));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testManualItems(): void
    {
        $out = $this->renderParticle('timeline', ['title' => 'History', 'alignment' => 'left', 'class' => 'my-tl', 'items' => [
            ['title' => 'Founded', 'date' => '2001', 'enddate' => '2004', 'subtitle' => 'Garage', 'content' => '<p>Start</p>', 'icon' => 'fa fa-flag', 'image' => '/images/f.jpg', 'imageshape' => 'circle', 'link' => 'https://example.com/a', 'target' => '_blank'],
            ['title' => 'Skipped', 'enabled' => false],
            ['title' => 'Growth', 'date' => '2010', 'link' => '/growth'],
            ['title' => 'Today'],
        ]]);

        $root = $out->one(self::ROOT);
        self::assertHasClass('g-timeline-left', $root);
        self::assertHasClass('my-tl', $root);
        self::assertSame('History', $out->text(self::ROOT . '/h3[@class="g-title"]'));
        self::assertSame(['Founded', 'Growth', 'Today'], self::texts($out, '//article/div[@class="g-timeline-card"]/h4'), 'Disabled items are skipped; order is kept.');

        $first = '//article[1]/div[@class="g-timeline-card"]';
        self::assertSame('2001 – 2004', $out->text("{$first}/div[@class='g-timeline-date']"));
        self::assertSame('Garage', $out->text("{$first}/div[@class='g-timeline-subtitle']"));
        self::assertSame('Start', $out->text("{$first}/div/p"));
        self::assertSame('fa fa-flag', $out->attr('//article[1]/div[@class="g-timeline-marker"]/i', 'class'));
        $image = $out->one("{$first}/img");
        self::assertSame('/images/f.jpg', $image->getAttribute('src'));
        self::assertSame('g-timeline-image g-image-circle', $image->getAttribute('class'));
        self::assertSame('Founded', $image->getAttribute('alt'));
        $link = $out->one("{$first}/h4/a");
        self::assertSame('https://example.com/a', $link->getAttribute('href'));
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame('noopener noreferrer', $link->getAttribute('rel'), 'New window links get rel=noopener.');

        $second = $out->one('//article[2]//h4/a');
        self::assertSame('_self', $second->getAttribute('target'));
        self::assertFalse($second->hasAttribute('rel'));
        self::assertSame('2010', $out->text('//article[2]//div[@class="g-timeline-date"]'));
        self::assertSame(0, $out->count('//article[3]//div[@class="g-timeline-date"] | //article[3]//a | //article[3]//img'), 'No date, link or image when not set.');
    }

    public function testLegacyTimelineCollectionIsStillShown(): void
    {
        $out = $this->renderParticle('timeline', ['timeline' => [['title' => 'Old', 'startyear' => '1990', 'endyear' => '1999']]]);

        self::assertSame('Old', $out->text('//article//h4'));
        self::assertSame('1990 – 1999', $out->text('//div[@class="g-timeline-date"]'));
    }

    public function testInvalidValues(): void
    {
        $out = $this->renderParticle('timeline', ['alignment' => '', 'gap' => 'big', 'items' => [[], 'x', ['date' => 'not a date', 'imageshape' => 'blob', 'image' => '/i.jpg']]]);

        self::assertSame(1, $out->count('//article'));
        self::assertSame('not a date', $out->text('//div[@class="g-timeline-date"]'), 'Manual dates are free text.');
        self::assertSame('g-timeline-image g-image-blob', $out->attr('//img', 'class'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('timeline', [
            'class' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'linecolor' => self::XSS_ATTR, 'gap' => self::XSS_ATTR_ONLY,
            'items' => [[
                'title' => 'T', 'date' => self::XSS_SCRIPT, 'enddate' => self::XSS_ATTR, 'subtitle' => self::XSS_SCRIPT,
                'icon' => self::XSS_ATTR_ONLY, 'image' => self::XSS_ATTR, 'imageshape' => self::XSS_ATTR_ONLY,
                'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY,
            ]],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT . ' – ' . self::XSS_ATTR, $out->text('//div[@class="g-timeline-date"]'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//div[@class="g-timeline-subtitle"]'));
        self::assertSame(self::XSS_ATTR, $out->attr('//h4/a', 'href'));

        $js = $this->renderParticle('timeline', ['items' => [['title' => 'T', 'link' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//h4/a/@href');

        $raw = $this->renderParticle('timeline', ['title' => '<em class="t">T</em>', 'items' => [['title' => '<b class="it">I</b>', 'content' => '<div class="c">C</div>']]]);
        self::assertRawHtmlField($raw, self::ROOT . '/h3/em[@class="t"]');
        self::assertRawHtmlField($raw, '//h4/b[@class="it"]', 'Item title accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@class="g-timeline-card"]/div/div[@class="c"]', 'Item content (textarea) is HTML.');

        $alt = $this->renderParticle('timeline', ['items' => [['title' => '<b>Bold</b> move', 'image' => '/i.jpg']]]);
        self::assertSame('Bold move', $alt->attr('//img', 'alt'), 'The alt text is the title without markup.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('timeline', ['alignment' => 'right', 'items' => [['title' => 'Default']]]);
        $this->configureParticle('timeline', ['items' => [['title' => 'Outline']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('timeline'), '//h4'));
        $outline = $this->renderParticle('timeline', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//h4'));
        self::assertHasClass('g-timeline-right', $outline->one(self::ROOT));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('timeline', ['content' => ['source' => 'joomla.articles'], 'items' => [['title' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//h4'), 'Unavailable source: manual items.');

        $provider = $this->useProvider([FakeContentProvider::item(1), FakeContentProvider::item(2, ['title' => 'Tom &amp; Jerry']), FakeContentProvider::item(3)]);
        $out = $this->renderIsolated('timeline', ['content' => self::cmsSource(['limit' => 2]), 'items' => [['title' => 'Manual']]]);

        self::assertSame(['CMS Title 1', 'Tom & Jerry'], self::texts($out, '//h4'));
        self::assertSame('Tom & Jerry', $out->attr('//article[2]//img', 'alt'), 'HTML-safe CMS titles are not escaped twice in alt.');
        self::assertSame('Mar 1, 2024', $out->text('//article[1]//div[@class="g-timeline-date"]'), 'Published date, formatted.');
        self::assertSame('/posts/cms-1', $out->attr('//article[1]//h4/a', 'href'));
        self::assertSame('Category 1', $out->text('//article[1]//div[@class="g-timeline-subtitle"]'));
        self::assertSame('/images/cms-1.jpg', $out->attr('//article[1]//img', 'src'));
        self::assertSame('CMS excerpt 1', $out->text('//article[1]//div[@class="g-timeline-card"]/div/p'));
        self::assertQuery($provider, ['limit' => 2, 'source' => FakeContentProvider::NAME]);
        self::assertTemplateIsPlatformNeutral('timeline');
    }
}
