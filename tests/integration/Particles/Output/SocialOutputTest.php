<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Social (links with icons and text) and Social Share (share buttons built
 * by a script from data attributes) particles.
 */
final class SocialOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['social', 'socialshare'];

    private const ITEMS = [
        ['name' => 'Facebook', 'icon' => 'fab fa-facebook', 'text' => 'Facebook', 'title' => 'Like us', 'link' => 'https://facebook.com/acme', 'class' => 'fb'],
        ['name' => 'X', 'icon' => 'fab fa-x-twitter', 'text' => 'X', 'link' => 'https://x.com/acme', 'target' => '_blank'],
        ['name' => 'Mail', 'icon' => 'fa fa-envelope', 'link' => 'mailto:info@example.com', 'target' => '_self'],
    ];

    public function testSocialDefaultsHaveNoItems(): void
    {
        $out = $this->renderParticle('social');

        $list = $out->one("//div[@id='social-1-particle']/div[" . self::hasClass('g-social') . ']');
        self::assertSame(['g-social', 'social'], self::classes($list));
        self::assertSame(0, $out->count('//a'));
        self::assertSame(0, $out->count('//h2'));
    }

    public function testSocialItems(): void
    {
        $out = $this->renderParticle('social', ['title' => 'Follow <em>us</em>', 'css' => ['class' => 'links'], 'items' => self::ITEMS]);

        self::assertSame(['g-title'], self::classes($out->one('//h2')));
        self::assertSame('us', $out->text('//h2/em'), 'Title accepts HTML by design.');
        self::assertSame(['g-social', 'links'], self::classes($out->one(self::byClass('g-social'))));

        $links = $out->all(self::byClass('g-social') . '/a');
        self::assertCount(3, $links);

        self::assertSame('https://facebook.com/acme', $links[0]->getAttribute('href'));
        self::assertSame('fb', $links[0]->getAttribute('class'));
        self::assertSame('Like us', $links[0]->getAttribute('title'), 'Title attribute: the item title.');
        self::assertSame('Like us', $links[0]->getAttribute('aria-label'));
        self::assertFalse($links[0]->hasAttribute('target'), 'No target in the item or the particle.');
        self::assertSame('fab fa-facebook', $out->attr(self::byClass('g-social') . '/a[1]/span[1]', 'class'));
        self::assertSame('Facebook', $out->text(self::byClass('g-social') . '/a[1]/span[' . self::hasClass('g-social-text') . ']'));

        self::assertSame('_blank', $links[1]->getAttribute('target'));
        self::assertSame('noopener noreferrer', $links[1]->getAttribute('rel'));
        self::assertSame('X', $links[1]->getAttribute('title'), 'No title: the text.');
        self::assertFalse($links[1]->hasAttribute('class'));

        self::assertSame('_self', $links[2]->getAttribute('target'));
        self::assertFalse($links[2]->hasAttribute('rel'));
        self::assertFalse($links[2]->hasAttribute('title'), 'No title and no text: no title attribute.');
    }

    public function testSocialDisplayAndParticleTarget(): void
    {
        $icons = $this->renderParticle('social', ['display' => 'icons_only', 'target' => '_blank', 'items' => self::ITEMS]);
        self::assertSame(0, $icons->count(self::byClass('g-social-text')));
        self::assertSame(3, $icons->count('//a/span'));
        self::assertSame(['_blank', '_blank', '_self'], array_map(static fn (\DOMElement $a): string => $a->getAttribute('target'), $icons->all('//a')), 'The particle target is the default; items override it.');
        self::assertSame('noopener noreferrer', $icons->attr('//a[1]', 'rel'));

        $text = $this->renderParticle('social', ['display' => 'text_only', 'items' => self::ITEMS]);
        self::assertSame(3, $text->count(self::byClass('g-social-text')));
        self::assertSame(0, $text->count('//a/span[not(' . self::hasClass('g-social-text') . ')]'));

        $unknown = $this->renderParticle('social', ['display' => 'nothing', 'items' => [['link' => '/x', 'text' => 'X']]]);
        self::assertSame(0, $unknown->count('//a/span'), 'Unknown display: an empty link.');
        self::assertSame('/x', $unknown->attr('//a', 'href'));
    }

    public function testIconOnlyLinksHaveAnAccessibleName(): void
    {
        // Argon's default social items: icon only, a name, no title or text (axe: link-name).
        $out = $this->renderParticle('social', ['display' => 'icons_only', 'target' => '_blank', 'items' => [
            ['icon' => 'fa fa-twitter fa-fw', 'text' => '', 'link' => '#', 'name' => 'Twitter'],
            ['icon' => 'fa fa-google-plus fa-fw', 'link' => '#'],
            ['icon' => 'fab fa-lg fa-x-twitter', 'link' => '#'],
            ['icon' => 'custom-icon', 'link' => '#'],
            self::ITEMS[2],
            ['icon' => 'fa fa-facebook', 'name' => 'Facebook', 'title' => 'Like us', 'link' => '#'],
            ['icon' => 'fa fa-facebook', 'name' => '"><b>x</b>', 'link' => '#'],
        ]]);

        $links = $out->all('//a');
        self::assertSame(
            ['Twitter', 'Google Plus', 'X Twitter', null, 'Mail', 'Like us', '"><b>x</b>'],
            array_map(static fn (\DOMElement $a): ?string => $a->hasAttribute('aria-label') ? $a->getAttribute('aria-label') : null, $links),
            'The accessible name: the title, the text, the item name, or the name of the Font Awesome icon.'
        );
        self::assertFalse($links[0]->hasAttribute('title'), 'No tooltip added: the name is only the accessible name.');
        self::assertSame('Like us', $links[5]->getAttribute('title'));
        self::assertNoInjectedMarkup($out);
        foreach ($out->all('//a/span') as $icon) {
            self::assertSame('true', $icon->getAttribute('aria-hidden'), 'The icon is decorative.');
        }
    }

    public function testSocialPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('social', [
            'css' => ['class' => self::XSS_ATTR], 'target' => self::XSS_ATTR_ONLY,
            'items' => [
                ['icon' => self::XSS_ATTR, 'text' => self::XSS_SCRIPT, 'title' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'class' => self::XSS_ATTR_ONLY, 'target' => self::XSS_ATTR],
                ['text' => self::XSS_ATTR_ONLY, 'link' => self::XSS_URL],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        $first = $out->first('//a');
        self::assertSame(self::XSS_ATTR, $first->getAttribute('href'));
        self::assertSame(self::XSS_ATTR, $first->getAttribute('title'));
        self::assertSame(self::XSS_ATTR_ONLY, $first->getAttribute('class'));
        self::assertSame(self::XSS_ATTR, $first->getAttribute('target'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//a[1]/span[' . self::hasClass('g-social-text') . ']'), 'Item text is plain text.');
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//a[2]', 'aria-label'));
        self::assertJavascriptUrlKept($out, '//a[2]/@href');
    }

    public function testSocialItemsWithMissingKeys(): void
    {
        $out = $this->renderParticle('social', ['items' => [[], ['name' => 'Only name']]]);

        $links = $out->all('//a');
        self::assertCount(2, $links);
        foreach ($links as $link) {
            self::assertSame('', $link->getAttribute('href'));
            self::assertFalse($link->hasAttribute('title'));
            self::assertFalse($link->hasAttribute('target'));
        }
    }

    public function testSocialShareDefaults(): void
    {
        $out = $this->renderParticle('socialshare');

        $root = $out->one("//div[@id='socialshare-1-particle']/div[" . self::hasClass('g-social-share') . ']');
        self::assertSame(['g-social-share', 'text-left'], self::classes($root));
        self::assertTrue($root->hasAttribute('data-social-share'));
        self::assertSame('facebook,x,linkedin,pinterest,reddit,email,whatsapp', $root->getAttribute('data-networks'));
        self::assertSame('disable', $root->getAttribute('data-show-names'));
        self::assertSame('custom', $root->getAttribute('data-style'));
        self::assertSame('shared', $root->getAttribute('data-custom-colors'));
        foreach (['--gshare-color' => '#ffffff', '--gshare-bg' => '#3366ff', '--gshare-hover-bg' => '#0037dd', '--gshare-facebook-bg' => '#1877f2', '--gshare-whatsapp-hover' => '#1da851', '--gshare-size' => '18px', '--gshare-box' => '42px', '--gshare-radius' => '4px', '--gshare-gap' => '8px'] as $var => $value) {
            self::assertSame($value, self::cssVar($root, $var), $var);
        }
        self::assertSame(1, $out->count(self::byClass('g-social-share') . '/div[@class="g-social-share-list"]'), 'Empty list, filled by the script.');
        self::assertSame(0, $out->count('//h3'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/genesis-socialshare.js')));
    }

    public function testSocialShareOptions(): void
    {
        $out = $this->renderParticle('socialshare', ['title' => 'Share <em>this</em>', 'networks' => ['x', 'email'], 'shownames' => 'enable', 'style' => 'brand', 'customcolormode' => 'individual', 'alignment' => 'right', 'class' => 'share', 'iconsize' => 24, 'xbackground' => '#000000']);

        $root = $out->one(self::byClass('g-social-share'));
        self::assertSame(['g-social-share', 'text-right', 'share'], self::classes($root));
        self::assertSame('x,email', $root->getAttribute('data-networks'));
        self::assertSame('enable', $root->getAttribute('data-show-names'));
        self::assertSame('brand', $root->getAttribute('data-style'));
        self::assertSame('individual', $root->getAttribute('data-custom-colors'));
        self::assertSame('24px', self::cssVar($root, '--gshare-size'));
        self::assertSame('#000000', self::cssVar($root, '--gshare-x-bg'));
        self::assertSame(['g-title'], self::classes($out->one(self::byClass('g-social-share') . '/h3')));
        self::assertSame('this', $out->text('//h3/em'), 'Title accepts HTML by design.');

        $string = $this->renderParticle('socialshare', ['networks' => 'facebook,reddit']);
        self::assertSame('facebook,reddit', $string->attr(self::byClass('g-social-share'), 'data-networks'), 'A comma separated string is accepted.');
    }

    public function testSocialSharePayloadsAreEscaped(): void
    {
        $settings = ['networks' => [self::XSS_ATTR, self::XSS_ATTR_ONLY], 'class' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'shownames' => self::XSS_ATTR, 'style' => self::XSS_ATTR_ONLY, 'customcolormode' => self::XSS_ATTR];
        foreach (['iconcolor', 'background', 'hovercolor', 'hoverbackground', 'facebookbackground', 'xhoverbackground', 'iconsize', 'boxsize', 'radius', 'gap'] as $i => $key) {
            $settings[$key] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('socialshare', $settings);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR . ',' . self::XSS_ATTR_ONLY, $out->attr(self::byClass('g-social-share-list') . '/..', 'data-networks'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::byClass('g-social-share-list') . '/..', 'data-style'));
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('social', ['title' => 'Default', 'items' => [self::ITEMS[0]]]);
        $this->configureParticle('social', ['title' => 'Outline'], 'about');
        $this->configureParticle('socialshare', ['networks' => ['facebook']]);
        $this->configureParticle('socialshare', ['style' => 'brand'], 'about');

        $social = $this->renderParticle('social', [], 'about');
        self::assertSame('Outline', $social->text('//h2'));
        self::assertSame('https://facebook.com/acme', $social->attr('//a', 'href'), 'Items inherited.');

        $share = $this->renderParticle('socialshare', [], 'about');
        self::assertSame('facebook', $share->attr(self::byClass('g-social-share'), 'data-networks'));
        self::assertSame('brand', $share->attr(self::byClass('g-social-share'), 'data-style'));
    }
}
