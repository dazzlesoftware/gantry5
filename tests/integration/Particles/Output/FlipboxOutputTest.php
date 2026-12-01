<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Flip Box and Flip Box Pro particles: front and back faces, behaviour,
 * direction, background images and colours.
 */
final class FlipboxOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['flipbox', 'flipboxpro'];

    private const FRONT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-flipbox-front ')]";
    private const BACK = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-flipbox-back ')]";

    public function testFlipboxDefaults(): void
    {
        $out = $this->renderParticle('flipbox');

        $root = $out->one("//div[@id='flipbox-1-particle']/div[" . self::hasClass('g-flipbox') . ']');
        self::assertSame(['g-flipbox', 'g-flipbox-horizontal', 'text-center'], self::classes($root));
        self::assertSame('hover', $root->getAttribute('data-behavior'));
        self::assertSame('0', $root->getAttribute('tabindex'));
        foreach (['--gflip-height' => '320px', '--gflip-padding' => '30px', '--gflip-radius' => '4px', '--gflip-front-bg' => '#3366ff', '--gflip-front-color' => '#ffffff', '--gflip-back-bg' => '#222222', '--gflip-back-color' => '#ffffff'] as $var => $value) {
            self::assertSame($value, self::cssVar($root, $var), $var);
        }

        self::assertSame('Front side', $out->text(self::FRONT . '/h3'));
        self::assertSame('Add content here.', $out->text(self::FRONT . '/p'));
        self::assertSame('Back side', $out->text(self::BACK . '/h3'));
        self::assertFalse($out->one(self::FRONT)->hasAttribute('style'), 'No background image by default.');
        self::assertSame(['g-flipbox-face', 'g-flipbox-front'], self::classes($out->one(self::byClass('g-flipbox-inner') . '/div[1]')));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/genesis-flipbox.js')));
    }

    public function testFlipboxOptions(): void
    {
        $this->siteFile('media/front.jpg', 'jpg');
        $out = $this->renderParticle('flipbox', [
            'behavior' => 'click', 'direction' => 'vertical', 'alignment' => 'left', 'class' => 'flip', 'height' => 400,
            'fronttext' => '<p class="f">Front</p>', 'backtext' => 'Back text', 'frontimage' => 'genesis-media://front.jpg', 'backimage' => 'https://cdn.example.com/back.jpg', 'backbackground' => '#000000',
        ]);

        $root = $out->one(self::byClass('g-flipbox'));
        self::assertSame(['g-flipbox', 'g-flipbox-vertical', 'text-left', 'flip'], self::classes($root));
        self::assertSame('click', $root->getAttribute('data-behavior'));
        self::assertSame('400px', self::cssVar($root, '--gflip-height'));
        self::assertSame('#000000', self::cssVar($root, '--gflip-back-bg'));

        self::assertSame('Front', $out->text(self::FRONT . '/p[@class="f"]'), 'Front text is HTML by design.');
        self::assertSame('Back text', $out->text(self::BACK));
        self::assertMatchesRegularExpression("#^background-image:url\\('/[^']*media/front\\.jpg(\\?[0-9a-f]+)?'\\)$#", $out->attr(self::FRONT, 'style'), 'Stream URL resolved.');
        self::assertSame("background-image:url('https://cdn.example.com/back.jpg')", $out->attr(self::BACK, 'style'));
    }

    public function testFlipboxEmptyAndPayloads(): void
    {
        $empty = $this->renderParticle('flipbox', ['fronttext' => '', 'backtext' => '', 'behavior' => '', 'direction' => '', 'height' => '']);
        self::assertSame(['g-flipbox', 'g-flipbox-horizontal', 'text-center'], self::classes($empty->one(self::byClass('g-flipbox'))));
        self::assertSame('hover', $empty->attr(self::byClass('g-flipbox'), 'data-behavior'));
        self::assertSame('', $empty->text(self::FRONT));

        $settings = ['behavior' => self::XSS_ATTR, 'direction' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'class' => self::XSS_ATTR_ONLY, 'frontimage' => self::XSS_ATTR, 'backimage' => self::XSS_ATTR_ONLY];
        foreach (['height', 'padding', 'radius', 'frontbackground', 'frontcolor', 'backbackground', 'backcolor'] as $i => $key) {
            $settings[$key] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('flipbox', $settings);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr(self::byClass('g-flipbox'), 'data-behavior'));
        // url() treats the value as a relative path ("/" prefix, spaces encoded); css_url encodes the quotes and
        // parentheses, so it stays inside url() and the attribute.
        self::assertSame("background-image:url('/%22%3E%3Cimg%20src=x%20onerror=alert%281%29%3E')", $out->attr(self::FRONT, 'style'));

        self::assertRawHtmlField($this->renderParticle('flipbox', ['backtext' => '<i class="raw"></i>']), self::BACK . '/i[@class="raw"]', 'Back text is HTML by design.');
    }

    public function testFlipboxProDefaults(): void
    {
        $out = $this->renderParticle('flipboxpro');

        $root = $out->one(self::byClass('g-flipbox'));
        self::assertSame(['g-flipbox', 'g-flipbox-pro', 'g-flipbox-horizontal', 'text-center'], self::classes($root));
        self::assertSame('360px', self::cssVar($root, '--gflip-height'));
        self::assertSame('6px', self::cssVar($root, '--gflip-radius'));
        self::assertSame('48px', self::cssVar($root, '--gflip-icon-size'));
        self::assertSame('28px', self::cssVar($root, '--gflip-title-size'));

        self::assertSame('fa fa-star', $out->attr(self::FRONT . '/i', 'class'));
        self::assertSame('Front Title', $out->text(self::FRONT . '/h3'));
        self::assertSame('Front description', $out->text(self::FRONT . '/div'));
        self::assertSame(0, $out->count(self::FRONT . '/a'), 'No front button by default.');

        self::assertSame(0, $out->count(self::BACK . '/i'), 'No back icon by default.');
        self::assertSame('Back Title', $out->text(self::BACK . '/h3'));
        $button = $out->one(self::BACK . '/a');
        self::assertSame(['btn', 'btn-primary'], self::classes($button));
        self::assertSame('#', $button->getAttribute('href'));
        self::assertSame('Learn More', RenderedParticle::normalize($button->textContent));

        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/genesis-flipbox.js')));
    }

    public function testFlipboxProContent(): void
    {
        $out = $this->renderParticle('flipboxpro', [
            'fronttitle' => 'Hello <em>there</em>', 'frontcontent' => '<ul><li>One</li></ul>', 'fronticon' => 'fa fa-cube', 'frontbutton' => 'Peek', 'frontlink' => '/peek',
            'backtitle' => 'Back', 'backcontent' => 'Details', 'backicon' => 'fa fa-info', 'backbutton' => 'Buy', 'backlink' => 'https://shop.example', 'backimage' => 'https://cdn.example.com/b.jpg',
        ]);

        self::assertSame('there', $out->text(self::FRONT . '/h3/em'));
        self::assertSame('One', $out->text(self::FRONT . '/div/ul/li'));
        $front = $out->one(self::FRONT . '/a');
        self::assertSame(['btn', 'btn-light'], self::classes($front));
        self::assertSame('/peek', $front->getAttribute('href'));
        self::assertSame('Peek', RenderedParticle::normalize($front->textContent));
        self::assertSame('fa fa-info', $out->attr(self::BACK . '/i', 'class'));
        self::assertSame('https://shop.example', $out->attr(self::BACK . '/a', 'href'));
        self::assertSame("background-image:url('https://cdn.example.com/b.jpg')", $out->attr(self::BACK, 'style'));
    }

    public function testFlipboxProButtonsArePlainTextAndPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('flipboxpro', [
            'frontbutton' => self::XSS_SCRIPT, 'frontlink' => self::XSS_ATTR, 'backbutton' => self::XSS_ATTR, 'backlink' => self::XSS_URL,
            'fronticon' => self::XSS_ATTR, 'backicon' => self::XSS_ATTR_ONLY, 'frontimage' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR,
            'iconsize' => self::XSS_ATTR, 'titlesize' => self::XSS_ATTR_ONLY, 'frontcolor' => self::XSS_ATTR,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text(self::FRONT . '/a'), 'Button labels are plain text.');
        self::assertSame(self::XSS_ATTR, $out->text(self::BACK . '/a'));
        self::assertSame(self::XSS_ATTR, $out->attr(self::FRONT . '/a', 'href'));
        self::assertJavascriptUrlKept($out, self::BACK . '/a/@href');

        $raw = $this->renderParticle('flipboxpro', ['fronttitle' => '<b class="t">T</b>', 'backcontent' => '<p class="c">C</p>']);
        self::assertRawHtmlField($raw, self::FRONT . '/h3/b[@class="t"]', 'Titles are HTML by design.');
        self::assertRawHtmlField($raw, self::BACK . '/div/p[@class="c"]', 'Content is HTML by design.');
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('flipbox', ['fronttext' => 'Default front', 'backtext' => 'Default back', 'behavior' => 'click']);
        $this->configureParticle('flipbox', ['fronttext' => 'Outline front'], 'about');
        $this->configureParticle('flipboxpro', ['backbutton' => 'Default button']);
        $this->configureParticle('flipboxpro', ['backbutton' => ''], 'about');

        $outline = $this->renderParticle('flipbox', [], 'about');
        self::assertSame('Outline front', $outline->text(self::FRONT));
        self::assertSame('Default back', $outline->text(self::BACK));
        self::assertSame('click', $outline->attr(self::byClass('g-flipbox'), 'data-behavior'));

        self::assertSame('Default button', $this->renderParticle('flipboxpro')->text(self::BACK . '/a'));
        self::assertSame(0, $this->renderParticle('flipboxpro', [], 'about')->count(self::BACK . '/a'), 'An outline can clear the button.');
    }
}
