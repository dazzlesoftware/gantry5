<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Text Block particle: title, HTML text (stream URLs filtered), columns,
 * drop cap and "show more" truncation.
 */
final class TextBlockOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['textblock'];

    private const SECTION = "//section[@id='g-textblock-textblock-1']";

    public function testDefaults(): void
    {
        $out = $this->renderParticle('textblock');

        $section = $out->one("//div[@id='textblock-1-particle']" . self::SECTION);
        self::assertSame(['g-textblock'], self::classes($section));
        self::assertTrue($section->hasAttribute('data-textblock'));
        self::assertSame('disable', $section->getAttribute('data-truncate'));
        self::assertSame('30', $section->getAttribute('data-max-words'));
        foreach (['--g-textblock-align' => 'left', '--g-textblock-columns' => '1', '--g-textblock-columns-tablet' => '1', '--g-textblock-columns-mobile' => '1', '--g-textblock-column-gap' => '30px', '--g-textblock-dropcap-size' => '56px', '--g-textblock-title-margin' => '10px', '--g-textblock-action-color' => '#3366ff'] as $var => $value) {
            self::assertSame($value, self::cssVar($section, $var), $var);
        }
        self::assertNull(self::cssVar($section, '--g-textblock-color'));

        self::assertSame(0, $out->count(self::byClass('g-textblock-title')));
        self::assertSame('Lorem ipsum dolor sit amet, consectetur adipiscing elit.', $out->text(self::byClass('g-textblock-content')));
        self::assertSame(0, $out->count('//template'));
        self::assertSame(0, $out->count('//button'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/textblock.js')));
    }

    public function testTitleColumnsDropCapAndStreamUrls(): void
    {
        $this->siteFile('media/doc.pdf', 'pdf');
        $out = $this->renderParticle('textblock', [
            'title' => 'About <span>us</span>', 'heading' => 'h2', 'text' => '<p>See <a href="genesis-media://doc.pdf">the doc</a>.</p>',
            'alignment' => 'justify', 'columns' => 3, 'columns_tablet' => 2, 'columngap' => 40, 'dropcap' => 'enable', 'dropcapcolor' => '#ff0000',
            'textcolor' => '#333333', 'fontsize' => 18, 'lineheight' => 1.6, 'titlecolor' => '#000000', 'class' => 'tb',
        ]);

        $section = $out->one(self::SECTION);
        self::assertSame(['g-textblock', 'g-textblock-dropcap', 'tb'], self::classes($section));
        foreach (['--g-textblock-align' => 'justify', '--g-textblock-columns' => '3', '--g-textblock-columns-tablet' => '2', '--g-textblock-column-gap' => '40px', '--g-textblock-dropcap-color' => '#ff0000', '--g-textblock-color' => '#333333', '--g-textblock-font-size' => '18px', '--g-textblock-line-height' => '1.6', '--g-textblock-title-color' => '#000000'] as $var => $value) {
            self::assertSame($value, self::cssVar($section, $var), $var);
        }

        $title = $out->one(self::SECTION . '/h2');
        self::assertSame(['g-textblock-title'], self::classes($title));
        self::assertSame('us', $out->text('//h2/span'), 'Title accepts HTML by design.');

        $href = $out->attr(self::byClass('g-textblock-content') . '/p/a', 'href');
        self::assertMatchesRegularExpression('#^/[^:]*media/doc\.pdf(\?[0-9a-f]+)?$#', $href, 'Stream URLs in the text are resolved (|html).');
    }

    public function testTruncation(): void
    {
        $out = $this->renderParticle('textblock', ['text' => '<p>Long text</p>', 'truncate' => 'enable', 'maxwords' => 5, 'actiontext' => 'Read <more>']);

        $section = $out->one(self::SECTION);
        self::assertSame('enable', $section->getAttribute('data-truncate'));
        self::assertSame('5', $section->getAttribute('data-max-words'));
        self::assertSame(1, $out->count(self::SECTION . '/template[@data-textblock-full]/p'), 'The full text is kept for the script.');
        $button = $out->one(self::SECTION . '/button');
        self::assertSame(['g-textblock-more', 'btn', 'btn-link', 'p-0'], self::classes($button));
        self::assertSame('button', $button->getAttribute('type'));
        self::assertTrue($button->hasAttribute('hidden'), 'Shown by the script when the text is truncated.');
        self::assertSame('Read <more>', RenderedParticle::normalize($button->textContent), 'The action text is plain text.');

        $default = $this->renderParticle('textblock', ['truncate' => 'enable', 'actiontext' => '']);
        self::assertSame('Show More', $default->text('//button'));
    }

    public function testPlatformFilterAndEmptyValues(): void
    {
        $out = $this->renderParticle('textblock', ['filter' => 1, 'text' => '<p class="f">Filtered</p>']);
        self::assertSame('Filtered', $out->text('//p[@class="f"]'), 'The test platform filter keeps the text.');

        $null = $this->renderParticle('textblock', ['filter' => 1, 'text' => null, 'heading' => 'nav', 'title' => 'T', 'columns' => '', 'dropcap' => 'maybe']);
        self::assertSame('', $null->text(self::byClass('g-textblock-content')), 'No text with the content filter enabled renders an empty block.');
        self::assertSame('T', $null->text(self::SECTION . '/h3'), 'Unknown title element: h3.');
        self::assertSame('1', self::cssVar($null->one(self::SECTION), '--g-textblock-columns'));
        self::assertSame(['g-textblock'], self::classes($null->one(self::SECTION)));
    }

    public function testPayloadsAreEscaped(): void
    {
        $settings = ['title' => 'T', 'heading' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR, 'truncate' => self::XSS_ATTR_ONLY, 'maxwords' => self::XSS_ATTR, 'actiontext' => self::XSS_SCRIPT];
        foreach (['alignment', 'columns', 'columns_tablet', 'columns_mobile', 'columngap', 'textcolor', 'fontsize', 'lineheight', 'dropcapcolor', 'dropcapsize', 'titlecolor', 'titlemargin', 'actioncolor'] as $i => $key) {
            $settings[$key] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('textblock', $settings);
        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::SECTION, 'data-truncate'));
        self::assertSame(self::XSS_ATTR, $out->attr(self::SECTION, 'data-max-words'));

        $truncated = $this->renderParticle('textblock', ['truncate' => 'enable', 'actiontext' => self::XSS_SCRIPT]);
        self::assertNoInjectedMarkup($truncated);
        self::assertSame(self::XSS_SCRIPT, $truncated->text('//button'));

        $raw = $this->renderParticle('textblock', ['title' => '<b class="t">T</b>', 'text' => '<em class="x">X</em>']);
        self::assertRawHtmlField($raw, '//h3/b[@class="t"]', 'Title accepts HTML by design.');
        self::assertRawHtmlField($raw, self::byClass('g-textblock-content') . '/em[@class="x"]', 'Text accepts HTML by design.');
    }

    public function testOutlineInheritance(): void
    {
        $this->configureParticle('textblock', ['text' => 'Default text', 'columns' => 2]);
        $this->configureParticle('textblock', ['text' => 'Outline text'], 'about');

        $out = $this->renderParticle('textblock', [], 'about');
        self::assertSame('Outline text', $out->text(self::byClass('g-textblock-content')));
        self::assertSame('2', self::cssVar($out->one(self::SECTION), '--g-textblock-columns'));
    }
}
