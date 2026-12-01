<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Team Carousel: member cards (portrait, linked name, designation, social links)
 * and the carousel settings passed to teamcarousel.js as data attributes.
 */
final class TeamcarouselOutputTest extends ContentParticleOutputTestCase
{
    public const PARTICLES = ['teamcarousel'];

    private const SHELL = "//div[@id='g-teamcarousel-teamcarousel-1']";

    /**
     * @return list<array<string, mixed>>
     */
    private static function members(): array
    {
        return [
            ['name' => 'Ada', 'designation' => 'CTO', 'image' => '/images/ada.jpg', 'imagealt' => 'Portrait of Ada', 'link' => 'https://example.com/ada', 'target' => '_blank', 'socials' => [
                ['title' => 'GitHub', 'icon' => 'fa fa-github', 'link' => 'https://github.com/ada'],
                ['title' => 'Blog', 'link' => '/blog', 'target' => '_self'],
            ]],
            ['name' => 'Ghost', 'disable' => true],
            ['name' => 'Bob', 'image' => '/images/bob.jpg', 'link' => '/bob'],
        ];
    }

    public function testDefaults(): void
    {
        $out = $this->renderParticle('teamcarousel');

        $shell = $out->one(self::SHELL);
        foreach (['g-teamcarousel-shell', 'g-teamcarousel-layout1', 'text-center'] as $class) {
            self::assertHasClass($class, $shell);
        }
        self::assertNotHasClass('has-carousel-border', $shell);
        $data = ['data-desktop-items' => '3', 'data-tablet-items' => '2', 'data-mobile-items' => '1', 'data-autoplay' => 'disable', 'data-pause-hover' => 'enable', 'data-loop' => 'enable', 'data-randomize' => 'disable', 'data-interval' => '4500', 'data-speed' => '500', 'data-touch' => 'enable'];
        foreach ($data as $attribute => $value) {
            self::assertSame($value, $shell->getAttribute($attribute), $attribute);
        }
        foreach (['--gtc-gap:20px', '--gtc-image-height:360px', '--gtc-social-radius:50%', '--gtc-bullet-size:10px'] as $declaration) {
            self::assertStringContainsString($declaration, $shell->getAttribute('style'));
        }
        self::assertSame(['‹', '›'], self::texts($out, self::SHELL . '/div[@class="g-teamcarousel-controls"]/button'));
        self::assertSame(1, $out->count(self::SHELL . '/div[@data-team-bullets]'));
        self::assertSame(0, $out->count('//div[@class="g-teamcarousel-item"]'));
        self::assertScriptAdded($out, 'js/teamcarousel.js');
    }

    public function testMembers(): void
    {
        $out = $this->renderParticle('teamcarousel', ['title' => 'Team', 'members' => self::members()]);

        self::assertSame('Team', $out->text('//h2[@class="g-title"]'));
        self::assertSame(['Ada', 'Bob'], self::texts($out, '//h3[@class="g-teamcarousel-name"]'), 'Disabled members are skipped.');
        $ada = '(//div[@class="g-teamcarousel-item"])[1]';
        $image = $out->one("{$ada}//div[@class='g-teamcarousel-image']/a/img");
        self::assertSame('/images/ada.jpg', $image->getAttribute('src'));
        self::assertSame('Portrait of Ada', $image->getAttribute('alt'));
        foreach ($out->all("{$ada}//div[@class='g-teamcarousel-image']/a | {$ada}//h3/a") as $link) {
            self::assertSame('https://example.com/ada', $link->getAttribute('href'));
            self::assertSame('_blank', $link->getAttribute('target'));
            self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        }
        self::assertSame('CTO', $out->text("{$ada}//div[@class='g-teamcarousel-designation']"));

        $socials = $out->all("{$ada}//ul[@class='g-teamcarousel-socials']/li/a");
        self::assertCount(2, $socials);
        self::assertSame('https://github.com/ada', $socials[0]->getAttribute('href'));
        self::assertSame('_blank', $socials[0]->getAttribute('target'), 'Social links open in a new window by default.');
        self::assertSame('noopener noreferrer', $socials[0]->getAttribute('rel'));
        self::assertSame('GitHub', $socials[0]->getAttribute('aria-label'));
        self::assertSame('fa fa-github', $out->xpath->query('./i', $socials[0])->item(0)->getAttribute('class'));
        self::assertSame('_self', $socials[1]->getAttribute('target'));
        self::assertFalse($socials[1]->hasAttribute('rel'));
        self::assertSame('Blog', RenderedParticle::normalize($socials[1]->textContent), 'Without an icon the title is shown.');

        $bob = '(//div[@class="g-teamcarousel-item"])[2]';
        self::assertSame('Bob', $out->attr("{$bob}//img", 'alt'), 'Alt text falls back to the name.');
        self::assertSame('_self', $out->attr("{$bob}//h3/a", 'target'));
        self::assertSame(0, $out->count("{$bob}//ul | {$bob}//div[@class='g-teamcarousel-designation']"));
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('teamcarousel', [
            'layout' => 'layout3', 'alignment' => 'left', 'carouselborder' => 'show', 'autoplay' => 'enable', 'interval' => 2000,
            'desktopitems' => 4, 'arrowstyle' => 'long', 'bullets' => 'disable', 'class' => 'my-team', 'members' => self::members(),
        ]);

        $shell = $out->one(self::SHELL);
        foreach (['g-teamcarousel-layout3', 'text-left', 'has-carousel-border'] as $class) {
            self::assertHasClass($class, $shell);
        }
        self::assertHasClass('my-team', $out->one('//div[@id="teamcarousel-1-particle"]/div'));
        self::assertSame('enable', $shell->getAttribute('data-autoplay'));
        self::assertSame('2000', $shell->getAttribute('data-interval'));
        self::assertSame('4', $shell->getAttribute('data-desktop-items'));
        self::assertSame(['←', '→'], self::texts($out, '//div[@class="g-teamcarousel-controls"]/button'));
        self::assertSame(0, $out->count('//div[@data-team-bullets]'));

        $noArrows = $this->renderParticle('teamcarousel', ['arrows' => 'disable']);
        self::assertSame(0, $noArrows->count('//div[@class="g-teamcarousel-controls"]'));
    }

    public function testInvalidMembers(): void
    {
        $out = $this->renderParticle('teamcarousel', ['desktopitems' => 'many', 'members' => [[], 'x', ['designation' => 'No name'], ['name' => 'N', 'socials' => [[]]]]]);

        self::assertSame(2, $out->count('//div[@class="g-teamcarousel-item"]'));
        self::assertSame(0, $out->count('//div[@class="g-teamcarousel-item"][1]//h3'), 'No name, no heading.');
        self::assertSame('#', $out->attr('//ul[@class="g-teamcarousel-socials"]/li/a', 'href'), 'A social link without URL points to #.');
        self::assertSame('Social profile', $out->attr('//ul[@class="g-teamcarousel-socials"]/li/a', 'aria-label'));
    }

    public function testPayloads(): void
    {
        $out = $this->renderParticle('teamcarousel', [
            'class' => self::XSS_ATTR_ONLY, 'layout' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'autoplay' => self::XSS_ATTR,
            'interval' => self::XSS_ATTR_ONLY, 'namefont' => self::XSS_ATTR, 'namecolor' => self::XSS_ATTR_ONLY,
            'members' => [[
                'name' => 'N', 'image' => self::XSS_ATTR, 'imagealt' => self::XSS_ATTR_ONLY, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY,
                'socials' => [['title' => self::XSS_SCRIPT, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY], ['title' => self::XSS_ATTR_ONLY, 'icon' => self::XSS_ATTR]],
            ]],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//ul/li[1]/a'), 'Social titles are text.');
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//div[@class="g-teamcarousel-image"]/a/img', 'alt'));

        $js = $this->renderParticle('teamcarousel', ['members' => [['name' => 'N', 'link' => self::XSS_URL, 'socials' => [['title' => 'S', 'link' => self::XSS_URL]]]]]);
        self::assertJavascriptUrlKept($js, '//h3/a/@href | //ul/li/a/@href');

        $raw = $this->renderParticle('teamcarousel', ['title' => '<em class="t">T</em>', 'members' => [['name' => '<b class="n">N</b>', 'designation' => '<i class="d">D</i>']]]);
        self::assertRawHtmlField($raw, '//h2/em[@class="t"]');
        self::assertRawHtmlField($raw, '//h3/b[@class="n"]', 'Member name accepts HTML by design.');
        self::assertRawHtmlField($raw, '//div[@class="g-teamcarousel-designation"]/i[@class="d"]', 'Designation accepts HTML by design.');

        $alt = $this->renderParticle('teamcarousel', ['members' => [['name' => '<b>Ada</b> L.', 'image' => '/ada.jpg']]]);
        self::assertSame('Ada L.', $alt->attr('//img', 'alt'), 'The alt text falls back to the name without markup.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('teamcarousel', ['layout' => 'layout2', 'members' => [['name' => 'Default']]]);
        $this->configureParticle('teamcarousel', ['members' => [['name' => 'Outline']]], 'about');

        self::assertSame(['Default'], self::texts($this->renderParticle('teamcarousel'), '//h3'));
        $outline = $this->renderParticle('teamcarousel', [], 'about');
        self::assertSame(['Outline'], self::texts($outline, '//h3'));
        self::assertHasClass('g-teamcarousel-layout2', $outline->one(self::SHELL));
    }

    public function testCmsSource(): void
    {
        $out = $this->renderIsolated('teamcarousel', ['content' => ['source' => 'joomla.articles'], 'members' => [['name' => 'Manual']]]);
        self::assertSame(['Manual'], self::texts($out, '//h3'));

        $this->useProvider([FakeContentProvider::item(1, ['title' => 'Tom &amp; Jerry', 'image' => ['src' => '/t.jpg', 'alt' => '']])]);
        $alt = $this->renderIsolated('teamcarousel', ['content' => self::cmsSource()]);
        self::assertSame('Tom & Jerry', $alt->text('//h3'));
        self::assertSame('Tom & Jerry', $alt->attr('//img', 'alt'), 'HTML-safe CMS titles are not escaped twice in alt.');

        $provider = $this->useProvider();
        $out = $this->renderIsolated('teamcarousel', ['content' => self::cmsSource(['limit' => 3, 'image' => 'none'])]);

        self::assertSame(['CMS Title 1', 'CMS Title 2', 'CMS Title 3'], self::texts($out, '//h3'));
        self::assertSame('/posts/cms-2', $out->attr('(//div[@class="g-teamcarousel-item"])[2]//h3/a', 'href'));
        self::assertSame('Category 2', $out->text('(//div[@class="g-teamcarousel-item"])[2]//div[@class="g-teamcarousel-designation"]'));
        self::assertSame(0, $out->count('//img'), 'content.image = none: no portraits.');
        self::assertQuery($provider, ['limit' => 3]);
        self::assertTemplateIsPlatformNeutral('teamcarousel');
    }
}
