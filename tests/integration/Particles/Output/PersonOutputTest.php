<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Person: a profile with image, name (HTML by design), designation, introduction
 * (HTML by design) and social links opened in a new window.
 */
final class PersonOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['person'];

    private const ROOT = "//article[contains(concat(' ', normalize-space(@class), ' '), ' g-person ')]";
    private const CONTENT = self::ROOT . "/div[@class='g-person-content']";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('person');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-person', 'g-person-card', 'text-center'], self::classes($root));
        self::assertSame('--gperson-height:360px;--gperson-bg:#ffffff;--gperson-color:#444444;--gperson-accent:#3366ff;--gperson-overlay:rgba(0,0,0,0.7);--gperson-radius:0px;', $root->getAttribute('style'));
        self::assertSame('Person Name', $out->text(self::CONTENT . '/h3'));
        self::assertSame(0, $out->count('//img'), 'No image by default.');
        self::assertSame(0, $out->count('//a'), 'No profile or social links by default.');
        self::assertSame(0, $out->count("//*[@class='g-person-designation' or @class='g-person-intro']"));
        self::assertSame(1, $out->count(self::CONTENT . "/div[@class='g-person-socials']"), 'Social links below the biography.');
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testConfiguredProfile(): void
    {
        $out = $this->renderParticle('person', [
            'preset' => 'overlay',
            'alignment' => 'left',
            'class' => 'team-member',
            'image' => 'genesis-assets://images/genesis-logo.png',
            'alt' => 'Portrait of Ann',
            'imageheight' => 200,
            'name' => 'Ann Smith',
            'designation' => 'Designer',
            'intro' => '<p>Ann designs things.</p>',
            'profilelink' => '/team/ann',
            'radius' => 8,
            'socials' => [
                ['label' => 'Twitter', 'icon' => 'fa fa-twitter', 'url' => 'https://twitter.example/ann', 'color' => '#1da1f2'],
                ['label' => 'Disabled', 'enabled' => false, 'url' => 'https://disabled.example'],
                ['label' => 'No URL'],
                ['label' => 'Site', 'url' => 'https://ann.example'],
            ],
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-person', 'g-person-overlay', 'text-left', 'team-member'], self::classes($root));
        self::assertStringContainsString('--gperson-height:200px;', $root->getAttribute('style'));
        self::assertStringContainsString('--gperson-radius:8px;', $root->getAttribute('style'));

        $img = $out->one(self::ROOT . "/div[@class='g-person-media']/img");
        self::assertSame('/assets/common/images/genesis-logo.png', $img->getAttribute('src'));
        self::assertSame('Portrait of Ann', $img->getAttribute('alt'));
        self::assertSame('lazy', $img->getAttribute('loading'));

        $profile = $out->one(self::CONTENT . "/a[@class='g-person-profile-link']");
        self::assertSame('/team/ann', $profile->getAttribute('href'));
        self::assertSame('View Ann Smith profile', $profile->getAttribute('aria-label'));
        self::assertSame('Ann Smith', $out->text(self::CONTENT . '/h3'));
        self::assertSame('Designer', $out->text(self::CONTENT . "/div[@class='g-person-designation']"));
        self::assertSame('Ann designs things.', $out->text(self::CONTENT . "/div[@class='g-person-intro']/p"));

        $links = $out->all(self::CONTENT . "/div[@class='g-person-socials']/a");
        self::assertCount(2, $links, 'Disabled links (|default(true) turned false into true) and links without URL are skipped.');
        self::assertSame(['https://twitter.example/ann', '_blank', 'noopener noreferrer', 'Twitter', 'color:#1da1f2'], [$links[0]->getAttribute('href'), $links[0]->getAttribute('target'), $links[0]->getAttribute('rel'), $links[0]->getAttribute('aria-label'), $links[0]->getAttribute('style')]);
        self::assertSame(['fa', 'fa-twitter'], self::classes($links[0]->getElementsByTagName('i')->item(0)));
        self::assertSame('true', $links[0]->getElementsByTagName('i')->item(0)->getAttribute('aria-hidden'));
        self::assertFalse($links[1]->hasAttribute('style'), 'No color, no style.');
        self::assertSame(['fa', 'fa-link'], self::classes($links[1]->getElementsByTagName('i')->item(0)), 'Default icon.');
    }

    public function testImageAlternativeTextFallsBackToTheName(): void
    {
        $out = $this->renderParticle('person', ['image' => '/ann.jpg', 'name' => 'Ann']);

        self::assertSame('Ann', $out->attr('//img', 'alt'));
        self::assertSame('/ann.jpg', $out->attr('//img', 'src'));
    }

    public function testSocialPosition(): void
    {
        $socials = [['label' => 'Site', 'url' => 'https://ann.example']];

        $top = $this->renderParticle('person', ['intro' => 'Bio', 'socialposition' => 'top', 'socials' => $socials]);
        $children = array_map(static fn (\DOMElement $e): string => $e->getAttribute('class') ?: $e->tagName, $top->all(self::CONTENT . '/*'));
        self::assertSame(['h3', 'g-person-socials', 'g-person-intro'], $children);

        $bottom = $this->renderParticle('person', ['intro' => 'Bio', 'socials' => $socials]);
        $children = array_map(static fn (\DOMElement $e): string => $e->getAttribute('class') ?: $e->tagName, $bottom->all(self::CONTENT . '/*'));
        self::assertSame(['h3', 'g-person-intro', 'g-person-socials'], $children);

        $unknown = $this->renderParticle('person', ['socialposition' => 'middle', 'socials' => $socials]);
        self::assertSame(0, $unknown->count('//a'), 'An unknown position shows no social links (and nothing broken).');
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('person', [
            'preset' => self::XSS_ATTR_ONLY,
            'alignment' => self::XSS_ATTR,
            'class' => self::XSS_ATTR_ONLY,
            'image' => self::XSS_ATTR,
            'alt' => self::XSS_ATTR,
            'name' => 'Name',
            'designation' => self::XSS_SCRIPT,
            'profilelink' => self::XSS_ATTR,
            'background' => self::XSS_ATTR,
            'overlay' => self::XSS_ATTR_ONLY,
            'imageheight' => self::XSS_SCRIPT,
            'socials' => [
                ['label' => self::XSS_ATTR, 'url' => self::XSS_ATTR_ONLY, 'icon' => self::XSS_ATTR, 'color' => self::XSS_ATTR_ONLY],
                ['label' => 'JS', 'url' => self::XSS_URL],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text("//div[@class='g-person-designation']"));
        self::assertSame(self::XSS_ATTR, $out->attr('//img', 'alt'));
        self::assertSame(self::XSS_ATTR, $out->attr("//a[@class='g-person-profile-link']", 'href'));
        $links = $out->all("//div[@class='g-person-socials']/a");
        self::assertSame(self::XSS_ATTR, $links[0]->getAttribute('aria-label'));
        self::assertSame('color:', $links[0]->getAttribute('style'), 'Not a CSS value: dropped (css_value).');
        self::assertJavascriptUrlKept($out, "//div[@class='g-person-socials']/a[@aria-label='JS']/@href");
    }

    public function testNameAndIntroductionAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('person', ['name' => 'Ann <small class="n">PhD</small>', 'intro' => '<ul class="i"><li>One</li></ul>']);

        self::assertRawHtmlField($out, "//h3/small[@class='n']");
        self::assertRawHtmlField($out, "//div[@class='g-person-intro']/ul[@class='i']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('person', ['name' => '', 'preset' => '', 'socials' => [[], ['url' => '']], 'imageheight' => '', 'radius' => null]);

        self::assertSame('', $out->text(self::CONTENT . '/h3'));
        self::assertHasClass('g-person-card', $out->one(self::ROOT));
        self::assertSame(0, $out->count('//a'));
        self::assertStringContainsString('--gperson-height:360px;', $out->attr(self::ROOT, 'style'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('person', ['name' => 'Default Name', 'designation' => 'CEO']);
        $this->configureParticle('person', ['name' => 'Outline Name'], 'home');

        self::assertSame('Default Name', $this->renderParticle('person')->text(self::CONTENT . '/h3'));
        $outline = $this->renderParticle('person', [], 'home');
        self::assertSame('Outline Name', $outline->text(self::CONTENT . '/h3'));
        self::assertSame('CEO', $outline->text("//div[@class='g-person-designation']"));
    }
}
