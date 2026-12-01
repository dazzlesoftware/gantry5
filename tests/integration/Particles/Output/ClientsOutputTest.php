<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Clients: client logos in a grid or carousel (clients.js), each optionally linked.
 */
final class ClientsOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['clients'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-clients ')]";
    private const SHELL = self::ROOT . "/div[contains(concat(' ', normalize-space(@class), ' '), ' g-clients-shell ')]";
    private const ITEMS = self::SHELL . "/div[@class='g-clients-viewport']/div[@class='g-clients-track']/div[@class='g-clients-item']/div[@class='g-clients-card']";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('clients');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-clients', 'text-center'], self::classes($root));
        $style = $root->getAttribute('style');
        foreach (['--gclients-gap:20px;', '--gclients-logo-height:100px;', '--gclients-logo-width:220px;', '--gclients-grayscale:0%;', '--gclients-opacity:100%;', '--gclients-scale:1.05;', '--gclients-transition:300ms;', '--gclients-item-bg:' . self::blueprintDefaults('clients')['itembackground'] . ';', '--gclients-item-border-color:#dddddd;', '--gclients-bullet-active:#3366ff;', '--gclients-bullet-size:10px;'] as $variable) {
            self::assertStringContainsString($variable, $style);
        }

        $shell = $out->one(self::SHELL);
        self::assertSame('g-clients-clients-1', $shell->getAttribute('id'));
        self::assertSame(['g-clients-shell', 'g-clients-grid'], self::classes($shell));
        $data = [
            'data-mode' => 'grid', 'data-desktop-items' => '4', 'data-tablet-items' => '3', 'data-mobile-items' => '2',
            'data-autoplay' => 'disable', 'data-pause-hover' => 'enable', 'data-loop' => 'enable', 'data-randomize' => 'disable',
            'data-interval' => '3500', 'data-speed' => '500', 'data-touch' => 'enable', 'data-title-font' => '',
        ];
        foreach ($data as $attribute => $value) {
            self::assertSame($value, $shell->getAttribute($attribute), $attribute);
        }
        self::assertSame(0, $out->count(self::ITEMS), 'No clients by default.');
        self::assertSame(0, $out->count(self::ROOT . "/*[@class='g-clients-title']"));
        self::assertSame(0, $out->count('//button'), 'No carousel controls in grid mode.');

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/clients.js'], $out->scripts('footer'));
    }

    public function testClientsInOrderWithImagesLinksAndTargets(): void
    {
        $out = $this->renderParticle('clients', [
            'title' => 'Our clients',
            'heading' => 'h2',
            'clients' => [
                ['title' => 'Acme', 'image' => 'genesis-assets://images/genesis-logo.png', 'link' => 'https://acme.example', 'target' => '_blank'],
                ['title' => 'Disabled', 'image' => '/images/disabled.png', 'disable' => true],
                ['title' => 'No image'],
                ['title' => 'Beta', 'image' => '/images/beta.png', 'imagealt' => 'Beta logo', 'link' => '/beta', 'nofollow' => true],
                ['title' => 'Gamma', 'image' => 'images/gamma.png', 'link' => 'https://gamma.example', 'target' => '_blank', 'nofollow' => true],
                ['title' => 'Delta', 'image' => 'https://cdn.example/delta.png'],
            ],
        ]);

        self::assertSame('Our clients', $out->text(self::ROOT . "/h2[@class='g-clients-title']"));

        $cards = $out->all(self::ITEMS);
        self::assertCount(4, $cards, 'Disabled clients and clients without a logo are skipped.');

        $images = $out->all(self::ITEMS . '//img');
        self::assertSame(['/assets/common/images/genesis-logo.png', '/images/beta.png', '/images/gamma.png', 'https://cdn.example/delta.png'], array_map(static fn (\DOMElement $img): string => $img->getAttribute('src'), $images), 'Stream URLs resolve, relative paths become site-relative, external URLs are kept.');
        self::assertSame(['Acme', 'Beta logo', 'Gamma', 'Delta'], array_map(static fn (\DOMElement $img): string => $img->getAttribute('alt'), $images), 'Alternative text falls back to the client name.');
        self::assertSame('lazy', $images[0]->getAttribute('loading'));

        $links = $out->all(self::ITEMS . '/a');
        self::assertCount(3, $links);
        self::assertSame(['https://acme.example', '_blank', 'noopener noreferrer'], [$links[0]->getAttribute('href'), $links[0]->getAttribute('target'), $links[0]->getAttribute('rel')]);
        self::assertSame(['/beta', '_self', 'nofollow'], [$links[1]->getAttribute('href'), $links[1]->getAttribute('target'), $links[1]->getAttribute('rel')]);
        self::assertSame(['_blank', 'noopener noreferrer nofollow'], [$links[2]->getAttribute('target'), $links[2]->getAttribute('rel')]);
        self::assertSame(0, $out->count('(' . self::ITEMS . ')[4]/a'), 'Delta has no link.');
    }

    public function testCarouselModeAndToggles(): void
    {
        $out = $this->renderParticle('clients', [
            'mode' => 'carousel',
            'itemborder' => 'show',
            'removefilter' => 'enable',
            'scalehover' => 'enable',
            'autoplay' => 'enable',
            'loop' => 'disable',
            'desktopitems' => 6,
            'interval' => 2000,
            'alignment' => 'left',
            'class' => 'brand-wall',
            'titlefont' => 'family=Roboto',
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-clients', 'brand-wall', 'text-left'], self::classes($root));
        $shell = $out->one(self::SHELL);
        self::assertSame(['g-clients-shell', 'g-clients-carousel', 'has-item-border', 'remove-filter-hover', 'scale-hover'], self::classes($shell));
        self::assertSame(['carousel', '6', 'enable', 'disable', '2000', 'family=Roboto'], [$shell->getAttribute('data-mode'), $shell->getAttribute('data-desktop-items'), $shell->getAttribute('data-autoplay'), $shell->getAttribute('data-loop'), $shell->getAttribute('data-interval'), $shell->getAttribute('data-title-font')]);

        $buttons = $out->all(self::SHELL . "/div[@class='g-clients-controls']/button[@type='button']");
        self::assertSame(['Previous clients', 'Next clients'], array_map(static fn (\DOMElement $b): string => $b->getAttribute('aria-label'), $buttons));
        self::assertSame(1, $out->count(self::SHELL . "/div[@class='g-clients-bullets'][@data-clients-bullets]"));

        $out = $this->renderParticle('clients', ['mode' => 'carousel', 'arrows' => 'disable', 'bullets' => 'disable']);
        self::assertSame(0, $out->count('//button'));
        self::assertSame(0, $out->count("//*[@data-clients-bullets]"));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('clients', [
            'title' => 'Title',
            'class' => self::XSS_ATTR_ONLY,
            'alignment' => self::XSS_ATTR,
            'mode' => self::XSS_ATTR_ONLY,
            'gap' => self::XSS_ATTR,
            'itembackground' => self::XSS_ATTR_ONLY,
            'arrowcolor' => self::XSS_SCRIPT,
            'titlefont' => self::XSS_ATTR,
            'interval' => self::XSS_ATTR_ONLY,
            'clients' => [
                ['title' => self::XSS_ATTR, 'image' => self::XSS_ATTR_ONLY, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY],
                ['title' => 'Second', 'imagealt' => self::XSS_SCRIPT, 'image' => '/x.png', 'link' => self::XSS_URL],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        $images = $out->all(self::ITEMS . '//img');
        self::assertSame(self::XSS_ATTR, $images[0]->getAttribute('alt'));
        self::assertSame(self::XSS_SCRIPT, $images[1]->getAttribute('alt'));
        self::assertSame(self::XSS_ATTR, $out->first(self::ITEMS . '/a')->getAttribute('href'));
        self::assertSame(self::XSS_ATTR, $out->attr(self::SHELL, 'data-title-font'));
        self::assertJavascriptUrlKept($out, '(' . self::ITEMS . ')[2]/a/@href');
    }

    public function testTitleAcceptsHtmlByDesign(): void
    {
        $out = $this->renderParticle('clients', ['title' => 'Our <em class="t">clients</em>']);

        self::assertRawHtmlField($out, "//h3[@class='g-clients-title']/em[@class='t']");
    }

    /**
     * The heading option was printed as a tag name with |e, which does not stop spaces:
     * "h3 onmouseover=alert(1)" added an event handler to the title element.
     */
    public function testUnknownHeadingFallsBackToH3(): void
    {
        $out = $this->renderParticle('clients', ['title' => 'Title', 'heading' => 'h3 onmouseover=alert(1)']);
        self::assertNoInjectedMarkup($out);
        self::assertSame('Title', $out->text("//h3[@class='g-clients-title']"));

        $out = $this->renderParticle('clients', ['title' => 'Title', 'heading' => 'script']);
        self::assertSame(0, $out->count('//script'));
        self::assertSame(1, $out->count("//h3[@class='g-clients-title']"));

        $out = $this->renderParticle('clients', ['title' => 'Title', 'heading' => 'h5']);
        self::assertSame(1, $out->count("//h5[@class='g-clients-title']"));
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('clients', ['clients' => [[], ['image' => ''], ['disable' => false, 'image' => '/a.png']], 'mode' => '', 'gap' => '', 'alignment' => null]);

        self::assertCount(1, $out->all(self::ITEMS));
        self::assertSame('', $out->attr(self::ITEMS . '//img', 'alt'), 'No name, empty alternative text.');
        self::assertHasClass('g-clients-grid', $out->one(self::SHELL));
        self::assertHasClass('text-center', $out->one(self::ROOT));
        self::assertStringContainsString('--gclients-gap:20px;', $out->attr(self::ROOT, 'style'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('clients', ['title' => 'Default title', 'clients' => [['title' => 'A', 'image' => '/a.png']]]);
        $this->configureParticle('clients', ['mode' => 'carousel'], 'home');

        $default = $this->renderParticle('clients');
        self::assertHasClass('g-clients-grid', $default->one(self::SHELL));

        $outline = $this->renderParticle('clients', [], 'home');
        self::assertHasClass('g-clients-carousel', $outline->one(self::SHELL));
        self::assertSame('Default title', $outline->text("//h3[@class='g-clients-title']"));
        self::assertSame('/a.png', $outline->attr(self::ITEMS . '//img', 'src'));
    }
}
