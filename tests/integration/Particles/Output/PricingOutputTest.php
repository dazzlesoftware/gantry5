<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Pricing Table: one plan with title (HTML by design), price, features
 * (HTML by design), featured badge and a Bootstrap button.
 */
final class PricingOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['pricing'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-pricing ')]";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('pricing');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-pricing', 'text-center'], self::classes($root));
        self::assertSame('--gpricing-bg:#ffffff;--gpricing-color:#555555;--gpricing-title:#222222;--gpricing-price:#3366ff;--gpricing-border:#dddddd;--gpricing-radius:6px;--gpricing-padding:30px;--gpricing-scale:1.03;--gpricing-hover-bg:#ffffff;--gpricing-hover-border:#3366ff;--gpricing-btn-color:#ffffff;--gpricing-btn-bg:#3366ff;', $root->getAttribute('style'));
        self::assertSame(0, $out->count("//span[@class='g-pricing-badge']"), 'The badge needs a featured plan.');
        self::assertSame('Standard', $out->text(self::ROOT . '/h3'));
        self::assertSame('$', $out->text(self::ROOT . "/div[@class='g-pricing-price']/sup"));
        self::assertSame('49', $out->text(self::ROOT . "/div[@class='g-pricing-price']/strong"));
        self::assertSame('/ month', $out->text(self::ROOT . "/div[@class='g-pricing-price']/span"));
        self::assertSame(['Feature one', 'Feature two', 'Feature three'], array_map(static fn (\DOMElement $li): string => $li->textContent, $out->all(self::ROOT . "/div[@class='g-pricing-content']/ul/li")));

        $button = $out->one(self::ROOT . '/a');
        self::assertSame('#', $button->getAttribute('href'));
        self::assertSame(['btn', 'btn-primary'], self::classes($button));
        self::assertSame('Choose Plan', trim($button->textContent));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testFeaturedPlanWithBadgeAndButtonStyles(): void
    {
        $out = $this->renderParticle('pricing', [
            'title' => 'Pro',
            'price' => '99',
            'symbol' => '€',
            'duration' => '/ year',
            'content' => '<p>All features</p>',
            'featured' => 'enable',
            'badge' => 'Best value',
            'buttontext' => 'Buy',
            'buttonlink' => '/buy?plan=pro&cycle=year',
            'buttonstyle' => 'success',
            'alignment' => 'left',
            'class' => 'plan-pro',
            'radius' => 0,
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-pricing', 'text-left', 'is-featured', 'plan-pro'], self::classes($root));
        self::assertStringContainsString('--gpricing-radius:0px;', $root->getAttribute('style'));
        self::assertSame('Best value', $out->text(self::ROOT . "/span[@class='g-pricing-badge']"));
        self::assertSame('Pro', $out->text(self::ROOT . '/h3'));
        self::assertSame('€ 99 / year', $out->text(self::ROOT . "/div[@class='g-pricing-price']"));
        self::assertSame('All features', $out->text(self::ROOT . "/div[@class='g-pricing-content']/p"));
        $button = $out->one(self::ROOT . '/a');
        self::assertSame('/buy?plan=pro&cycle=year', $button->getAttribute('href'));
        self::assertSame(['btn', 'btn-success'], self::classes($button));
        self::assertSame('Buy', trim($button->textContent));

        $custom = $this->renderParticle('pricing', ['buttonstyle' => 'custom', 'custombuttonbackground' => '#123456']);
        self::assertSame(['btn', 'g-pricing-custom-button'], self::classes($custom->one('//a')));
        self::assertStringContainsString('--gpricing-btn-bg:#123456;', $custom->attr(self::ROOT, 'style'));
    }

    public function testFeaturedWithoutBadgeAndNoButton(): void
    {
        $out = $this->renderParticle('pricing', ['featured' => 'enable', 'badge' => '', 'buttontext' => '']);

        self::assertHasClass('is-featured', $out->one(self::ROOT));
        self::assertSame(0, $out->count("//span[@class='g-pricing-badge']"));
        self::assertSame(0, $out->count('//a'), 'No button text, no button.');
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('pricing', [
            'price' => self::XSS_SCRIPT,
            'symbol' => self::XSS_ATTR,
            'duration' => self::XSS_SCRIPT,
            'featured' => 'enable',
            'badge' => self::XSS_ATTR,
            'buttontext' => self::XSS_SCRIPT,
            'buttonlink' => self::XSS_ATTR,
            'buttonstyle' => self::XSS_ATTR_ONLY,
            'alignment' => self::XSS_ATTR,
            'class' => self::XSS_ATTR_ONLY,
            'background' => self::XSS_ATTR,
            'hoverscale' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text("//div[@class='g-pricing-price']/strong"));
        self::assertSame(self::XSS_ATTR, $out->text("//div[@class='g-pricing-price']/sup"));
        self::assertSame(self::XSS_ATTR, $out->text("//span[@class='g-pricing-badge']"));
        self::assertSame(self::XSS_SCRIPT, trim($out->one('//a')->textContent));
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));

        $js = $this->renderParticle('pricing', ['buttonlink' => self::XSS_URL]);
        self::assertJavascriptUrlKept($js, '//a/@href');
    }

    public function testTitleAndFeaturesAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('pricing', ['title' => 'Pro <sup class="t">+</sup>', 'content' => '<ol class="f"><li>A</li></ol>']);

        self::assertRawHtmlField($out, "//h3/sup[@class='t']");
        self::assertRawHtmlField($out, "//div[@class='g-pricing-content']/ol[@class='f']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('pricing', ['buttonstyle' => '', 'buttonlink' => '', 'alignment' => '', 'featured' => 'unknown', 'content' => null, 'radius' => '']);

        self::assertSame(['btn', 'btn-primary'], self::classes($out->one('//a')));
        self::assertSame('#', $out->attr('//a', 'href'));
        self::assertSame(['g-pricing', 'text-center'], self::classes($out->one(self::ROOT)));
        self::assertStringContainsString('--gpricing-radius:6px;', $out->attr(self::ROOT, 'style'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('pricing', ['title' => 'Default plan', 'price' => '10']);
        $this->configureParticle('pricing', ['price' => '20', 'featured' => 'enable'], 'home');

        $default = $this->renderParticle('pricing');
        self::assertSame('10', $default->text('//strong'));
        self::assertNotHasClass('is-featured', $default->one(self::ROOT));

        $outline = $this->renderParticle('pricing', [], 'home');
        self::assertSame('20', $outline->text('//strong'));
        self::assertSame('Default plan', $outline->text('//h3'));
        self::assertHasClass('is-featured', $outline->one(self::ROOT));
        self::assertSame('Popular', $outline->text("//span[@class='g-pricing-badge']"), 'Blueprint default badge.');
    }
}
