<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Price List: one menu or service item with image or number, tag, title (HTML by
 * design), regular and discount price and a description (HTML by design).
 */
final class PricelistOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['pricelist'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-price-list ')]";
    private const MEDIA = self::ROOT . "/div[@class='g-price-list-media']";
    private const HEADING = self::ROOT . "/div[@class='g-price-list-body']/div[@class='g-price-list-heading']";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('pricelist');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-price-list', 'g-price-list-left'], self::classes($root));
        self::assertSame('--gpl-image-width:100px;--gpl-radius:4px;--gpl-tag-bg:#e91e63;--gpl-title:#222222;--gpl-price:#3366ff;--gpl-text:#666666;--gpl-line:#cccccc;--gpl-line-style:dotted;', $root->getAttribute('style'));
        self::assertSame(0, $out->count(self::MEDIA . '/*'), 'No image, number or tag by default.');
        self::assertSame('Price list item', $out->text(self::HEADING . '/h3'));
        self::assertSame(1, $out->count(self::HEADING . '/span'), 'Connector line shown.');
        self::assertSame('$19.00', $out->text(self::HEADING . "/div[@class='g-price-list-prices']/strong"));
        self::assertSame(0, $out->count('//del'));
        self::assertSame('Add a description for this item.', $out->text("//div[@class='g-price-list-description']"));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testImageTagDiscountAndOptions(): void
    {
        $out = $this->renderParticle('pricelist', [
            'image' => 'genesis-assets://images/genesis-logo.png',
            'number' => '01',
            'tag' => 'New',
            'imageposition' => 'right',
            'imagewidth' => 80,
            'title' => 'Espresso',
            'price' => '$3.00',
            'discountprice' => '$2.50',
            'description' => '<p>Strong coffee.</p>',
            'line' => 'disable',
            'linestyle' => 'dashed',
            'class' => 'menu-item',
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-price-list', 'g-price-list-right', 'menu-item'], self::classes($root));
        self::assertStringContainsString('--gpl-image-width:80px;', $root->getAttribute('style'));
        self::assertStringContainsString('--gpl-line-style:dashed;', $root->getAttribute('style'));

        $img = $out->one(self::MEDIA . '/img');
        self::assertSame('/assets/common/images/genesis-logo.png', $img->getAttribute('src'));
        self::assertSame('Espresso', $img->getAttribute('alt'));
        self::assertSame(0, $out->count("//span[@class='g-price-list-number']"), 'The image replaces the number.');
        self::assertSame('New', $out->text(self::MEDIA . "/span[@class='g-price-list-tag']"));

        self::assertSame(0, $out->count(self::HEADING . '/span'), 'No connector line.');
        self::assertSame('$3.00', $out->text(self::HEADING . '/div/del'));
        self::assertSame('$2.50', $out->text(self::HEADING . '/div/strong'));
        self::assertSame('Strong coffee.', $out->text("//div[@class='g-price-list-description']/p"));
    }

    public function testNumberWithoutImage(): void
    {
        $out = $this->renderParticle('pricelist', ['number' => '07']);

        self::assertSame('07', $out->text(self::MEDIA . "/span[@class='g-price-list-number']"));
        self::assertSame(0, $out->count('//img'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('pricelist', [
            'image' => self::XSS_ATTR,
            'number' => self::XSS_SCRIPT,
            'tag' => self::XSS_ATTR,
            'title' => 'Title',
            'price' => self::XSS_SCRIPT,
            'discountprice' => self::XSS_ATTR,
            'imageposition' => self::XSS_ATTR_ONLY,
            'class' => self::XSS_ATTR,
            'tagbackground' => self::XSS_ATTR_ONLY,
            'linestyle' => self::XSS_ATTR,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->text("//span[@class='g-price-list-tag']"));
        self::assertSame(self::XSS_SCRIPT, $out->text('//del'));
        self::assertSame(self::XSS_ATTR, $out->text("//div[@class='g-price-list-prices']/strong"));

        $number = $this->renderParticle('pricelist', ['number' => self::XSS_SCRIPT, 'title' => self::XSS_ATTR_ONLY]);
        self::assertNoInjectedMarkup($number);
        self::assertSame(self::XSS_SCRIPT, $number->text("//span[@class='g-price-list-number']"));

        // The title is HTML by design, but it is escaped when used as the image alternative text.
        $alt = $this->renderParticle('pricelist', ['image' => '/x.png', 'title' => 'A "quoted" <b>title</b>']);
        self::assertSame('A "quoted" <b>title</b>', $alt->attr('//img', 'alt'));
    }

    public function testTitleAndDescriptionAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('pricelist', ['title' => 'Tea <small class="t">hot</small>', 'description' => '<ul class="d"><li>Green</li></ul>']);

        self::assertRawHtmlField($out, "//h3/small[@class='t']");
        self::assertRawHtmlField($out, "//div[@class='g-price-list-description']/ul[@class='d']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('pricelist', ['imageposition' => '', 'price' => '', 'title' => '', 'line' => 'unknown', 'imagewidth' => null]);

        self::assertHasClass('g-price-list-left', $out->one(self::ROOT));
        self::assertSame('', $out->text("//div[@class='g-price-list-prices']/strong"));
        self::assertSame(0, $out->count(self::HEADING . '/span'), 'An unknown line value hides the line.');
        self::assertStringContainsString('--gpl-image-width:100px;', $out->attr(self::ROOT, 'style'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('pricelist', ['title' => 'Default title', 'price' => '$1']);
        $this->configureParticle('pricelist', ['price' => '$2'], 'home');

        self::assertSame('$1', $this->renderParticle('pricelist')->text('//strong'));
        $outline = $this->renderParticle('pricelist', [], 'home');
        self::assertSame('$2', $outline->text('//strong'));
        self::assertSame('Default title', $outline->text('//h3'));
    }
}
