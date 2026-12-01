<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Custom HTML particle: its title, title tag and HTML are raw HTML by design (the
 * particle exists to add markup); stream URLs in them are resolved (|html); the HTML can
 * be compiled as Twig and passed through the platform's content filter.
 */
final class CustomOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['custom'];

    private const WRAP = '//div[@id="custom-1-particle"]';

    public function testNothingByDefault(): void
    {
        self::assertTrue($this->renderParticle('custom')->isEmpty(), 'No title and no HTML: no wrapper.');
    }

    public function testHtmlIsRawByDesign(): void
    {
        $out = $this->renderParticle('custom', ['html' => '<section class="promo"><p>Hello <script>window.custom = 1;</script></p></section>']);

        self::assertSame('Hello', trim($out->one(self::WRAP . '/section[@class="promo"]/p')->firstChild->textContent));
        self::assertRawHtmlField($out, self::WRAP . '//script[contains(., "window.custom")]', 'Custom HTML may contain scripts.');
        self::assertSame(0, $out->count(self::WRAP . '/h2'), 'No title.');
    }

    public function testTitleAndTitleTag(): void
    {
        $out = $this->renderParticle('custom', ['title' => 'Our <em>news</em>', 'titletag' => 'Latest', 'html' => '<p>Body</p>']);

        $title = $out->one(self::WRAP . '/h2[@class="title"]');
        self::assertSame('Our news', trim($title->firstChild->textContent . $title->childNodes->item(1)->textContent));
        self::assertRawHtmlField($out, self::WRAP . '/h2/em', 'The title accepts HTML by design.');
        self::assertSame('Latest', $out->text(self::WRAP . '/h2/span[@class="rt-title-tag"]'));
        self::assertSame('Body', $out->text(self::WRAP . '/p'));
    }

    public function testTitleTagWithoutTitleIsNotShown(): void
    {
        $out = $this->renderParticle('custom', ['titletag' => 'Latest', 'html' => '<p>Body</p>']);

        self::assertSame(0, $out->count('//h2'));
        self::assertSame(0, $out->count('//span[@class="rt-title-tag"]'));
    }

    public function testStreamUrlsAreResolved(): void
    {
        $out = $this->renderParticle('custom', ['html' => '<img src="genesis-assets://css/lightcase.css" alt=""><a href="genesis-assets://js/heading.js">x</a>']);

        self::assertSame('/assets/common/css/lightcase.css', $out->attr('//img', 'src'));
        self::assertSame('/assets/common/js/heading.js', $out->attr('//a', 'href'));
    }

    public function testTwigIsOnlyCompiledWhenEnabled(): void
    {
        $plain = $this->renderParticle('custom', ['html' => '<p class="sum">{{ 1 + 2 }}</p>']);
        self::assertSame('{{ 1 + 2 }}', $plain->text('//p[@class="sum"]'), 'Twig is off by default (blueprint).');

        $twig = $this->renderParticle('custom', ['html' => '<p class="sum">{{ 1 + 2 }}</p>', 'twig' => '1']);
        self::assertSame('3', $twig->text('//p[@class="sum"]'));
    }

    public function testFilterUsesThePlatformFilter(): void
    {
        // The test platform's filter() returns the text unchanged (Base\Platform default): no CMS code is reached.
        $out = $this->renderParticle('custom', ['html' => '<p class="f">{loadposition x}</p>', 'filter' => '1']);

        self::assertSame('{loadposition x}', $out->text('//p[@class="f"]'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('custom', ['title' => 'Default title', 'html' => '<p>Default</p>']);
        $this->configureParticle('custom', ['title' => 'Outline title'], 'home');

        $default = $this->renderParticle('custom');
        self::assertSame('Default title', $default->text('//h2'));

        $outline = $this->renderParticle('custom', [], 'home');
        self::assertSame('Outline title', $outline->text('//h2'));
        self::assertSame('Default', $outline->text(self::WRAP . '/p'), 'HTML inherited from the default outline.');
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        // Twig and the platform filter turned on without HTML (or with HTML removed) used to throw a TypeError.
        self::assertTrue($this->renderParticle('custom', ['title' => '', 'html' => null, 'twig' => '1', 'filter' => '1'])->isEmpty());
        self::assertTrue($this->renderParticle('custom', ['html' => '', 'twig' => '1'])->isEmpty());

        $out = $this->renderParticle('custom', ['title' => 'Only a title', 'twig' => '1', 'filter' => '1']);
        self::assertSame('Only a title', $out->text('//h2'));
    }
}
