<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Block Number and Animated Number particles.
 */
final class NumberOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['blocknumber', 'animatednumber'];

    public function testBlockNumberDefaults(): void
    {
        $out = $this->renderParticle('blocknumber');

        $root = $out->one("//div[@id='blocknumber-1-particle']/div[" . self::hasClass('g-blocknumber') . ']');
        self::assertTrue($root->hasAttribute('data-blocknumber'));
        foreach (['--gbn-number-size' => '24px', '--gbn-box-size' => '70px', '--gbn-number-color' => '#ffffff', '--gbn-number-bg' => '#3366ff', '--gbn-border-width' => '0px', '--gbn-border-style' => 'solid', '--gbn-radius' => '50%', '--gbn-gap' => '20px', '--gbn-heading-size' => '24px', '--gbn-heading-color' => '#222222', '--gbn-heading-margin' => '0 0 10px', '--gbn-text-size' => '16px', '--gbn-text-color' => '#555555'] as $var => $value) {
            self::assertSame($value, self::cssVar($root, $var), $var);
        }
        self::assertSame(0, $out->count(self::byClass('g-title')), 'No title by default.');
        self::assertSame(['g-blocknumber-inner', 'g-blocknumber-left', 'text-left'], self::classes($out->one(self::byClass('g-blocknumber-inner'))));
        self::assertSame('01', $out->text(self::byClass('g-blocknumber-number')));
        self::assertSame('Block heading', $out->text(self::byClass('g-blocknumber-body') . '/h3[' . self::hasClass('g-blocknumber-heading') . ']'));
        self::assertSame('Add your block content here.', $out->text(self::byClass('g-blocknumber-text')));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/blocknumber.js')));
    }

    public function testBlockNumberConfigured(): void
    {
        $out = $this->renderParticle('blocknumber', [
            'title' => 'Steps', 'titleelement' => 'h2', 'number' => '42', 'heading' => 'Answer <small>x</small>', 'text' => '<p>Body</p>', 'layout' => 'center', 'alignment' => 'right',
            'class' => 'bn', 'numberfont' => 'family=Mono', 'numbersize' => 40, 'numberborderstyle' => 'dashed', 'headingmargin' => '0',
        ]);

        $root = $out->one(self::byClass('g-blocknumber'));
        self::assertSame(['g-blocknumber', 'bn'], self::classes($root));
        self::assertSame('family=Mono', $root->getAttribute('data-number-font'));
        self::assertSame('40px', self::cssVar($root, '--gbn-number-size'));
        self::assertSame('dashed', self::cssVar($root, '--gbn-border-style'));
        self::assertSame('0', self::cssVar($root, '--gbn-heading-margin'));

        self::assertSame(['g-title'], self::classes($out->one(self::byClass('g-blocknumber') . '/h2')));
        self::assertSame('Steps', $out->text('//h2'));
        self::assertSame(['g-blocknumber-inner', 'g-blocknumber-center', 'text-right'], self::classes($out->one(self::byClass('g-blocknumber-inner'))));
        self::assertSame('42', $out->text(self::byClass('g-blocknumber-number')));
        self::assertSame('x', $out->text(self::byClass('g-blocknumber-heading') . '/small'), 'Heading accepts HTML by design.');
        self::assertSame('Body', $out->text(self::byClass('g-blocknumber-text') . '/p'));
    }

    public function testBlockNumberEmptyValuesAndPayloads(): void
    {
        $empty = $this->renderParticle('blocknumber', ['number' => '', 'heading' => '', 'text' => '', 'layout' => '', 'numbersize' => '']);
        self::assertSame('01', $empty->text(self::byClass('g-blocknumber-number')));
        self::assertSame(0, $empty->count(self::byClass('g-blocknumber-heading')));
        self::assertSame(['g-blocknumber-inner', 'g-blocknumber-left', 'text-left'], self::classes($empty->one(self::byClass('g-blocknumber-inner'))));

        $settings = ['title' => 'T', 'titleelement' => self::XSS_ATTR_ONLY, 'number' => self::XSS_SCRIPT, 'class' => self::XSS_ATTR, 'layout' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR,
            'numberfont' => self::XSS_ATTR, 'headingfont' => self::XSS_ATTR_ONLY, 'textfont' => self::XSS_ATTR, 'headingmargin' => self::XSS_ATTR];
        foreach (['numbersize', 'numberboxsize', 'numbercolor', 'numberbackground', 'numberborderwidth', 'numberborderstyle', 'numberbordercolor', 'numberradius', 'gap', 'headingsize', 'headingcolor', 'textsize', 'textcolor'] as $i => $key) {
            $settings[$key] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('blocknumber', $settings);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text(self::byClass('g-blocknumber-number')), 'The number is plain text.');
        self::assertSame('T', $out->text('//h3[' . self::hasClass('g-title') . ']'), 'Unknown title element: h3.');

        $raw = $this->renderParticle('blocknumber', ['title' => '<b class="t">T</b>', 'text' => '<i class="x"></i>']);
        self::assertRawHtmlField($raw, '//h3/b[@class="t"]', 'Title accepts HTML by design.');
        self::assertRawHtmlField($raw, self::byClass('g-blocknumber-text') . '/i[@class="x"]');
    }

    public function testAnimatedNumberDefaults(): void
    {
        $out = $this->renderParticle('animatednumber');

        $root = $out->one("//div[@id='animatednumber-1-particle']/div[" . self::hasClass('g-animated-number') . ']');
        self::assertSame(['g-animated-number', 'g-animated-number-stacked', 'text-center'], self::classes($root));
        self::assertTrue($root->hasAttribute('data-animated-number'));
        foreach (['data-number' => '1000', 'data-fraction' => '', 'data-duration' => '2000', 'data-format' => 'enable', 'data-separator' => ',', 'data-fraction-separator' => '.', 'data-number-font' => '', 'data-title-font' => ''] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        foreach (['--gan-number-size' => '48px', '--gan-number-color' => '#3366ff', '--gan-title-size' => '18px', '--gan-title-color' => '#555555', '--gan-gap' => '10px'] as $var => $value) {
            self::assertSame($value, self::cssVar($root, $var), $var);
        }
        $spans = $out->all(self::byClass('g-animated-number-value') . '/span');
        self::assertCount(3, $spans);
        self::assertSame('0', RenderedParticle::normalize($spans[1]->textContent), 'The counter starts at 0; the script animates it.');
        self::assertTrue($spans[1]->hasAttribute('data-number-value'));
        self::assertSame('', RenderedParticle::normalize($spans[0]->textContent));
        self::assertSame(0, $out->count(self::byClass('g-animated-number-title')));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/animatednumber.js')));
    }

    public function testAnimatedNumberConfigured(): void
    {
        $out = $this->renderParticle('animatednumber', [
            'number' => 2500, 'fraction' => '75', 'duration' => 500, 'prefix' => '$', 'suffix' => '+', 'format' => 'disable', 'separator' => ' ', 'fractionseparator' => ',',
            'title' => 'Customers <b>served</b>', 'layout' => 'inline', 'alignment' => 'left', 'class' => 'counter', 'numbercolor' => '#000000',
        ]);

        $root = $out->one(self::byClass('g-animated-number'));
        self::assertSame(['g-animated-number', 'g-animated-number-inline', 'text-left', 'counter'], self::classes($root));
        self::assertSame('2500', $root->getAttribute('data-number'));
        self::assertSame('75', $root->getAttribute('data-fraction'));
        self::assertSame('500', $root->getAttribute('data-duration'));
        self::assertSame('disable', $root->getAttribute('data-format'));
        self::assertSame(' ', $root->getAttribute('data-separator'));
        self::assertSame(',', $root->getAttribute('data-fraction-separator'));
        self::assertSame('#000000', self::cssVar($root, '--gan-number-color'));

        $spans = $out->all(self::byClass('g-animated-number-value') . '/span');
        self::assertSame('$', RenderedParticle::normalize($spans[0]->textContent));
        self::assertSame('+', RenderedParticle::normalize($spans[2]->textContent));
        self::assertSame('served', $out->text(self::byClass('g-animated-number-title') . '/b'), 'Title accepts HTML by design.');

        $zero = $this->renderParticle('animatednumber', ['number' => 0]);
        self::assertSame('0', $zero->attr(self::byClass('g-animated-number'), 'data-number'), 'Zero is a valid target number.');
    }

    public function testAnimatedNumberPayloadsAreEscaped(): void
    {
        $settings = ['prefix' => self::XSS_SCRIPT, 'suffix' => self::XSS_ATTR, 'number' => self::XSS_ATTR, 'fraction' => self::XSS_ATTR_ONLY, 'duration' => self::XSS_ATTR, 'format' => self::XSS_ATTR_ONLY,
            'separator' => self::XSS_ATTR, 'fractionseparator' => self::XSS_ATTR_ONLY, 'numberfont' => self::XSS_ATTR, 'titlefont' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR, 'layout' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR,
            'numbersize' => self::XSS_ATTR, 'numbercolor' => self::XSS_ATTR_ONLY, 'titlesize' => self::XSS_ATTR, 'titlecolor' => self::XSS_ATTR_ONLY, 'gap' => self::XSS_ATTR];
        $out = $this->renderParticle('animatednumber', $settings);

        self::assertNoInjectedMarkup($out);
        $root = $out->one(self::byClass('g-animated-number-value') . '/..');
        self::assertSame(self::XSS_ATTR, $root->getAttribute('data-number'));
        self::assertSame(self::XSS_ATTR_ONLY, $root->getAttribute('data-fraction'));
        $spans = $out->all(self::byClass('g-animated-number-value') . '/span');
        self::assertSame(self::XSS_SCRIPT, RenderedParticle::normalize($spans[0]->textContent), 'Prefix is plain text.');
        self::assertSame(self::XSS_ATTR, RenderedParticle::normalize($spans[2]->textContent), 'Suffix is plain text.');
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('blocknumber', ['number' => '07', 'heading' => 'Default heading']);
        $this->configureParticle('blocknumber', ['heading' => 'Outline heading'], 'about');
        $this->configureParticle('animatednumber', ['number' => 10, 'suffix' => '%']);
        $this->configureParticle('animatednumber', ['number' => 99], 'about');

        $block = $this->renderParticle('blocknumber', [], 'about');
        self::assertSame('07', $block->text(self::byClass('g-blocknumber-number')));
        self::assertSame('Outline heading', $block->text(self::byClass('g-blocknumber-heading')));

        $number = $this->renderParticle('animatednumber', [], 'about');
        self::assertSame('99', $number->attr(self::byClass('g-animated-number'), 'data-number'));
        self::assertSame('%', RenderedParticle::normalize($number->all(self::byClass('g-animated-number-value') . '/span')[2]->textContent));
        self::assertSame('10', $this->renderParticle('animatednumber')->attr(self::byClass('g-animated-number'), 'data-number'));
    }
}
