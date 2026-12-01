<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Articles Scroller: ticker, scroller and carousel layouts of manual articles
 * or CMS content, including the migration of settings saved before content
 * providers existed.
 */
final class ArticlesscrollerOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['articlesscroller'];

    private const ROOT = "//div[@id='articlesscroller-1-particle']/section";
    private const SHELL = "//div[@id='g-articlesscroller-articlesscroller-1']";

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(): array
    {
        return [
            ['title' => 'First news', 'link' => '/news/1', 'image' => '/images/n1.jpg', 'imagealt' => 'News one', 'intro' => '<p>Intro <b>one</b> text</p>', 'date' => '2024-05-06 14:30', 'category' => 'World', 'categorylink' => '/world', 'icon' => 'fa fa-bolt'],
            ['title' => 'Hidden', 'link' => '/hidden', 'disable' => true],
            ['title' => '<b>Second</b> news', 'link' => '/news/2', 'image' => '/images/n2.jpg'],
        ];
    }

    public function testDefaultsShowTheNoArticlesMessage(): void
    {
        $out = $this->renderParticle('articlesscroller');

        $root = $out->one(self::ROOT);
        self::assertHasClass('g-articlesscroller', $root);
        self::assertHasClass('g-articlesscroller-ticker', $root);
        self::assertSame('No articles found.', $out->text(self::ROOT . '/div[@class="alert alert-warning"]'));
        self::assertSame('status', $out->attr(self::ROOT . '/div[@class="alert alert-warning"]', 'role'));
        self::assertSame(0, $out->count(self::SHELL));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertScriptAdded($out, 'js/articlesscroller.js');
    }

    public function testTickerLayout(): void
    {
        $out = $this->renderParticle('articlesscroller', ['title' => 'News', 'items' => self::items()]);

        self::assertSame('News', $out->text(self::ROOT . '/h2[@class="g-title"]'));
        $shell = $out->one(self::SHELL);
        foreach (['data-layout' => 'ticker', 'data-desktop-items' => '3', 'data-tablet-items' => '2', 'data-mobile-items' => '1', 'data-move' => '1', 'data-speed' => '500', 'data-interval' => '5000', 'data-autoplay' => 'disable', 'data-touch' => 'enable'] as $attribute => $value) {
            self::assertSame($value, $shell->getAttribute($attribute), $attribute);
        }
        foreach (['--g-articles-accent:#e91e63', '--g-articles-image-height:320px', '--g-articles-gap:24px', '--g-articles-icon-size:32px'] as $declaration) {
            self::assertStringContainsString($declaration, $shell->getAttribute('style'));
        }
        self::assertSame('Breaking News', $out->text(self::SHELL . '/div[contains(@class, "g-articlesscroller-heading")]'));
        self::assertHasClass('g-articlesscroller-shape-arrow', $out->one(self::SHELL . '/div[contains(@class, "g-articlesscroller-heading")]'));

        $articles = $out->all('//article');
        self::assertCount(2, $articles, 'Disabled articles are skipped.');
        foreach ($articles as $article) {
            foreach (['g-articlesscroller-item', 'card', 'border-0', 'text-left'] as $class) {
                self::assertHasClass($class, $article);
            }
        }
        $links = $out->all('//a[@class="g-articlesscroller-ticker-link"]');
        self::assertSame(['/news/1', '/news/2'], array_map(static fn (\DOMElement $a): string => $a->getAttribute('href'), $links));
        self::assertSame(['First news', 'Second news'], self::texts($out, '//a[@class="g-articlesscroller-ticker-link"]'));
        $time = $out->one('//article[1]/time');
        self::assertSame('2024-05-06T14:30:00+00:00', $time->getAttribute('datetime'));
        self::assertSame('06 May', $time->textContent);
        self::assertSame(0, $out->count('//article[2]/time'), 'No date, no time element.');
        self::assertSame(0, $out->count('//article//img'), 'The ticker shows no images.');
        self::assertSame(2, $out->count(self::SHELL . '/div[@class="g-articlesscroller-controls"]/button'));
        self::assertSame(1, $out->count(self::SHELL . '/div[@data-scroller-indicators]'));
    }

    public function testCarouselLayout(): void
    {
        $out = $this->renderParticle('articlesscroller', ['layout' => 'carousel', 'alignment' => 'center', 'items' => self::items()]);

        self::assertHasClass('g-articlesscroller-carousel', $out->one(self::ROOT));
        self::assertSame(0, $out->count('//div[contains(@class, "g-articlesscroller-heading")]'), 'No ticker heading.');
        $first = '//article[1]';
        self::assertHasClass('text-center', $out->one($first));
        self::assertSame('/news/1', $out->attr("{$first}/a[img]", 'href'));
        $image = $out->one("{$first}/a/img");
        self::assertSame('card-img-top', $image->getAttribute('class'));
        self::assertSame('/images/n1.jpg', $image->getAttribute('src'));
        self::assertSame('News one', $image->getAttribute('alt'));
        self::assertSame('May 06, 2024', $out->text("{$first}/div[@class='card-body']/time"));
        self::assertSame('First news', $out->text("{$first}/div[@class='card-body']/h3[@class='card-title']/a"));
        self::assertSame('Intro one text', $out->text("{$first}/div[@class='card-body']/p[@class='card-text']"), 'The intro is plain text.');
        $category = $out->one("{$first}//a[@class='g-articlesscroller-category']");
        self::assertSame('/world', $category->getAttribute('href'));
        self::assertSame('World', $category->textContent);
        self::assertSame('Second news', $out->attr('//article[2]/a/img', 'alt'), 'Alt falls back to the title without markup.');
        self::assertSame(0, $out->count('//article[2]//a[@class="g-articlesscroller-category"]'));
    }

    public function testCarouselToggles(): void
    {
        $out = $this->renderParticle('articlesscroller', ['layout' => 'carousel', 'showimage' => 'disable', 'showdate' => 'disable', 'showintro' => 'disable', 'showcategory' => 'disable', 'arrows' => 'disable', 'indicators' => 'disable', 'introlimit' => 5, 'items' => self::items()]);

        self::assertSame(0, $out->count('//img | //time | //p[@class="card-text"] | //a[@class="g-articlesscroller-category"] | //div[@class="g-articlesscroller-controls"] | //div[@data-scroller-indicators]'));
        self::assertSame(2, $out->count('//h3[@class="card-title"]'));

        $short = $this->renderParticle('articlesscroller', ['layout' => 'carousel', 'introlimit' => 8, 'items' => self::items()]);
        self::assertLessThanOrEqual(12, mb_strlen($short->text('//article[1]//p[@class="card-text"]')), 'Intro limited by introlimit.');
        self::assertStringStartsWith('Intro', $short->text('//article[1]//p[@class="card-text"]'));
    }

    public function testScrollerLayout(): void
    {
        $out = $this->renderParticle('articlesscroller', ['layout' => 'scroller', 'imagebackground' => 'enable', 'scrollericon' => 'fa fa-rss', 'items' => self::items()]);

        self::assertSame(['↑', '↓'], self::texts($out, '//div[@class="g-articlesscroller-controls"]/button'));
        $card = $out->one('//article[1]/a[@class="g-articlesscroller-scroller-link"]/div');
        self::assertHasClass('has-background', $card);
        self::assertSame("background-image:url('/images/n1.jpg')", $card->getAttribute('style'));
        self::assertSame('fa fa-bolt', $out->attr('//article[1]//span[@class="g-articlesscroller-lead"]/i', 'class'), 'The article icon wins.');
        self::assertSame('fa fa-rss', $out->attr('//article[2]//span[@class="g-articlesscroller-lead"]/i', 'class'));
        self::assertSame('First news', $out->text('//article[1]//div[@class="g-articlesscroller-scroller-content"]/h3'));

        $dates = $this->renderParticle('articlesscroller', ['layout' => 'scroller', 'scrollerlead' => 'date', 'items' => self::items()]);
        self::assertSame('06', $dates->text('//article[1]//span[@class="g-articlesscroller-lead"]/time/strong'));
        self::assertSame('May', $dates->text('//article[1]//span[@class="g-articlesscroller-lead"]/time/span'));
        self::assertSame(1, $dates->count('//article[2]//span[@class="g-articlesscroller-lead"]/i'), 'Without a date the icon is shown.');
    }

    public function testTickerOptions(): void
    {
        $out = $this->renderParticle('articlesscroller', ['tickerheading' => 'Latest', 'tickershape' => 'slanted-left', 'showtime' => 'enable', 'autoplay' => 'enable', 'desktopitems' => 5, 'class' => 'my-news', 'items' => self::items()]);

        self::assertHasClass('my-news', $out->one(self::ROOT));
        self::assertSame('Latest', $out->text('//div[contains(@class, "g-articlesscroller-heading")]'));
        self::assertHasClass('g-articlesscroller-shape-slanted-left', $out->one('//div[contains(@class, "g-articlesscroller-heading")]'));
        self::assertSame('06 May · 2:30 PM', RenderedParticle::normalize($out->one('//article[1]/time')->textContent));
        self::assertSame('enable', $out->attr(self::SHELL, 'data-autoplay'));
        self::assertSame('5', $out->attr(self::SHELL, 'data-desktop-items'));
    }

    public function testInvalidValues(): void
    {
        $out = $this->renderParticle('articlesscroller', ['layout' => 'unknown', 'introlimit' => '', 'items' => [[], 'x', ['title' => 'No link', 'date' => '']]]);

        self::assertSame(1, $out->count('//article'), 'Unknown layouts render as the carousel.');
        self::assertSame('', $out->attr('//h3[@class="card-title"]/a', 'href'));
        self::assertSame(0, $out->count('//time'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('articlesscroller', [
            'layout' => 'carousel', 'class' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'accentcolor' => self::XSS_ATTR_ONLY,
            'interval' => self::XSS_ATTR, 'desktopitems' => self::XSS_ATTR_ONLY,
            'items' => [['title' => 'T', 'link' => self::XSS_ATTR, 'image' => self::XSS_ATTR, 'imagealt' => self::XSS_ATTR_ONLY, 'intro' => self::XSS_SCRIPT . self::XSS_ATTR, 'category' => self::XSS_SCRIPT, 'categorylink' => self::XSS_ATTR_ONLY]],
        ]);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//a[@class="g-articlesscroller-category"]'));
        self::assertSame(self::XSS_ATTR, $out->attr('//h3/a', 'href'));

        $ticker = $this->renderParticle('articlesscroller', ['tickerheading' => self::XSS_SCRIPT, 'tickershape' => self::XSS_ATTR_ONLY, 'items' => [['title' => 'T', 'link' => self::XSS_ATTR]]]);
        self::assertNoInjectedMarkup($ticker);
        self::assertSame(self::XSS_SCRIPT, $ticker->text('//div[contains(@class, "g-articlesscroller-heading")]'));

        $scroller = $this->renderParticle('articlesscroller', ['layout' => 'scroller', 'imagebackground' => 'enable', 'scrollericon' => self::XSS_ATTR, 'items' => [['title' => 'T', 'image' => "x') ; " . self::XSS_ATTR, 'icon' => '']]]);
        self::assertNoInjectedMarkup($scroller);

        $js = $this->renderParticle('articlesscroller', ['items' => [['title' => 'T', 'link' => self::XSS_URL]]]);
        self::assertJavascriptUrlKept($js, '//a[@class="g-articlesscroller-ticker-link"]/@href');

        $raw = $this->renderParticle('articlesscroller', ['title' => '<em class="t">T</em>', 'items' => [['title' => '<b class="it">I</b>', 'link' => '/x']]]);
        self::assertRawHtmlField($raw, '//h2/em[@class="t"]');
        self::assertRawHtmlField($raw, '//a/b[@class="it"]', 'Article title accepts HTML by design.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('articlesscroller', ['tickerheading' => 'Default heading', 'items' => [['title' => 'Default', 'link' => '/d']]]);
        $this->configureParticle('articlesscroller', ['items' => [['title' => 'Outline', 'link' => '/o']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('articlesscroller'), '//a[@class="g-articlesscroller-ticker-link"]'));
        $outline = $this->renderParticle('articlesscroller', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//a[@class="g-articlesscroller-ticker-link"]'));
        self::assertSame('Default heading', $outline->text('//div[contains(@class, "g-articlesscroller-heading")]'));
    }

    public function testCmsSourceWithoutProvider(): void
    {
        $manual = $this->renderIsolated('articlesscroller', ['content' => ['source' => 'joomla.articles'], 'items' => [['title' => 'Manual', 'link' => '/m']]]);
        self::assertSame(['Manual'], self::texts($manual, '//a[@class="g-articlesscroller-ticker-link"]'));

        // Legacy settings (before content providers) on a site without providers: nothing to load, no error.
        $legacy = $this->renderIsolated('articlesscroller', ['source' => 'joomla', 'categories' => [3], 'limit' => 4]);
        self::assertSame('No articles found.', $legacy->text('//div[@role="status"]'));
    }

    public function testCmsSourceMapping(): void
    {
        $provider = $this->useProvider([
            FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry', 'image' => ['src' => '/t.jpg', 'alt' => ''], 'excerpt' => '<p>Cats &amp; mice <script>x()</script></p>']),
            FakeContentProvider::item(2),
        ]);
        $out = $this->renderIsolated('articlesscroller', ['layout' => 'carousel', 'content' => self::cmsSource(['limit' => 2, 'orderby' => 'title', 'ordering' => 'ASC'])]);

        self::assertSame(['CMS Title 2', 'Tom & Jerry'], self::texts($out, '//h3[@class="card-title"]/a'), 'Provider ordering is kept.');
        $tom = '//article[2]';
        self::assertSame('/posts/cms-1', $out->attr("{$tom}//h3/a", 'href'));
        self::assertSame('Tom & Jerry', $out->attr("{$tom}//img", 'alt'), 'HTML-safe CMS titles are not escaped twice in alt.');
        self::assertSame('/t.jpg', $out->attr("{$tom}//img", 'src'));
        self::assertSame('Mar 01, 2024', $out->text("{$tom}//time"));
        self::assertSame('Category 1', $out->text("{$tom}//a[@class='g-articlesscroller-category']"));
        self::assertSame('/category/1', $out->attr("{$tom}//a[@class='g-articlesscroller-category']", 'href'));
        self::assertStringStartsWith('Cats & mice', $out->text("{$tom}//p[@class='card-text']"), 'The excerpt is shown as plain text.');
        self::assertNoInjectedMarkup($out);
        self::assertQuery($provider, ['limit' => 2, 'orderBy' => 'title', 'direction' => 'ASC']);
        self::assertTemplateIsPlatformNeutral('articlesscroller');
    }

    public function testLegacySettingsAreMigratedToTheFirstProvider(): void
    {
        $provider = $this->useProvider();
        $out = $this->renderIsolated('articlesscroller', ['categories' => [7], 'limit' => 2, 'orderby' => 'date', 'ordering' => 'ASC']);

        self::assertSame(['CMS Title 1', 'CMS Title 2'], self::texts($out, '//a[@class="g-articlesscroller-ticker-link"]'));
        self::assertQuery($provider, ['source' => FakeContentProvider::NAME, 'categories' => [7], 'limit' => 2, 'orderBy' => 'published', 'direction' => 'ASC']);

        $this->useProvider();
        $manual = $this->renderIsolated('articlesscroller', ['source' => 'manual', 'content' => ['source' => 'manual'], 'items' => [['title' => 'Kept', 'link' => '/k']]]);
        self::assertSame(['Kept'], self::texts($manual, '//a[@class="g-articlesscroller-ticker-link"]'), 'Manual items are not replaced.');
    }

    /**
     * Theme presets (nectarion particles_2) put sample text into the date and the legacy
     * article / category / tag lists: rendering threw "Failed to parse time string".
     */
    public function testInvalidDatesAndNonListLegacySettingsDoNotBreakRendering(): void
    {
        $text = 'Responsive particle test content for item 1.';
        $items = [
            ['title' => 'Bad date', 'link' => '#', 'date' => $text, 'category' => $text],
            ['title' => 'Bad month', 'link' => '#', 'date' => '2024-13-45'],
            ['title' => 'Good date', 'link' => '#', 'date' => '2024-05-06 14:30'],
        ];
        foreach (['ticker', 'carousel', 'scroller'] as $layout) {
            $out = $this->renderParticle('articlesscroller', [
                'source' => 'platform', 'layout' => $layout, 'scrollerlead' => 'date', 'showtime' => 'enable',
                'categories' => $text, 'articles' => $text, 'tags' => $text, 'items' => $items,
            ]);

            self::assertSame(3, $out->count('//article'), $layout);
            self::assertSame(1, $out->count('//time'), "{$layout}: only the valid date is shown.");
            self::assertStringNotContainsString($text . '</time>', $out->html);
        }

        $provider = $this->useProvider();
        $cms = $this->renderIsolated('articlesscroller', ['source' => 'platform', 'categories' => $text, 'articles' => $text, 'tags' => $text]);
        self::assertSame(['CMS Title 1', 'CMS Title 2', 'CMS Title 3'], self::texts($cms, '//a[@class="g-articlesscroller-ticker-link"]'), 'Invalid legacy filters do not break the CMS source.');
        // A plain string becomes a one-value list (ContentQuery::list()); providers bind it as a parameter.
        self::assertSame([$text], $provider->queries[0]->categories);
        self::assertSame([$text], $provider->queries[0]->ids);
    }
}
