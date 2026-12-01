<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * To Top particle: a "#" link with an optional icon before or after the text
 * (the text accepts HTML by design) and a title / aria-label.
 */
final class TotopOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['totop'];

    private const LINK = '//div[@id="totop-1-particle"]/div/div[@class="g-totop"]/a[@id="g-totop"]';

    public function testDefaults(): void
    {
        $out = $this->renderParticle('totop');

        self::assertSame(['totop', 'g-particle'], self::classes($out->one('//div[@id="totop-1-particle"]/div')), 'Default CSS class from the blueprint.');
        $link = $out->one(self::LINK);
        self::assertSame('#', $link->getAttribute('href'));
        self::assertSame('nofollow', $link->getAttribute('rel'));
        self::assertFalse($link->hasAttribute('title'));
        self::assertFalse($link->hasAttribute('aria-label'));
        self::assertSame('To Top', $out->text(self::LINK . '/span[@class="g-totop-text"]'), 'Without icon and text: "To Top".');
        self::assertSame(0, $out->count('//i'));
    }

    public function testIconBeforeTextAndTitle(): void
    {
        $out = $this->renderParticle('totop', ['icon' => 'fa fa-arrow-up', 'content' => 'Back <b>up</b>', 'title' => 'Scroll to the top', 'css' => ['class' => 'my-top']]);

        self::assertSame(['my-top', 'g-particle'], self::classes($out->one('//div[@id="totop-1-particle"]/div')));
        $link = $out->one(self::LINK);
        self::assertSame('Scroll to the top', $link->getAttribute('title'));
        self::assertSame('Scroll to the top', $link->getAttribute('aria-label'));
        self::assertSame('fa fa-arrow-up', $out->attr(self::LINK . '/i', 'class'));
        self::assertSame(1, $out->count(self::LINK . '/i/following-sibling::span'), 'Icon before the text (blueprint default).');
        self::assertSame('Back up', $out->text(self::LINK . '/span'));
        self::assertRawHtmlField($out, self::LINK . '/span/b', 'The text accepts HTML by design.');
    }

    public function testIconAfterText(): void
    {
        $out = $this->renderParticle('totop', ['icon' => 'fa fa-arrow-up', 'iconposition' => 'after']);

        self::assertSame(1, $out->count(self::LINK . '/span/following-sibling::i'));
        self::assertSame('', $out->text(self::LINK . '/span'), 'Icon only: no "To Top" text.');
    }

    public function testTitleIsEscapedOnce(): void
    {
        $out = $this->renderParticle('totop', ['title' => 'Top & "back"']);

        self::assertSame('Top & "back"', $out->attr(self::LINK, 'title'), 'Not double escaped ("&amp;amp;").');
        self::assertSame('Top & "back"', $out->attr(self::LINK, 'aria-label'));
    }

    public function testAttributesAreEscaped(): void
    {
        $out = $this->renderParticle('totop', ['title' => self::XSS_ATTR, 'icon' => self::XSS_ATTR_ONLY, 'css' => ['class' => self::XSS_ATTR_ONLY]]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr(self::LINK, 'title'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::LINK . '/i', 'class'));
    }

    public function testUnknownIconPositionShowsTheIconFirst(): void
    {
        $out = $this->renderParticle('totop', ['icon' => 'fa fa-up', 'iconposition' => 'sideways', 'content' => '']);

        self::assertSame(1, $out->count(self::LINK . '/i'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('totop', ['content' => 'Default text', 'title' => 'Default title']);
        $this->configureParticle('totop', ['content' => 'Outline text'], 'home');

        self::assertSame('Default text', $this->renderParticle('totop')->text(self::LINK));
        $outline = $this->renderParticle('totop', [], 'home');
        self::assertSame('Outline text', $outline->text(self::LINK));
        self::assertSame('Default title', $outline->attr(self::LINK, 'title'), 'Inherited from the default outline.');
    }
}
