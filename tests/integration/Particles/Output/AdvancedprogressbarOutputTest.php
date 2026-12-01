<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Advanced Progress Bar: one Bootstrap 5.3 progress bar (role="progressbar" on .progress),
 * filled by genesis-advancedprogressbar.js from data-progress.
 */
final class AdvancedprogressbarOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['advancedprogressbar'];

    private const ROOT = "//section[contains(concat(' ', normalize-space(@class), ' '), ' g-advanced-progress ')]";
    private const PROGRESS = self::ROOT . "/div[contains(concat(' ', normalize-space(@class), ' '), ' progress ')]";
    private const BAR = self::PROGRESS . "/div[contains(concat(' ', normalize-space(@class), ' '), ' progress-bar ')]";

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('advancedprogressbar');

        $root = $out->one(self::ROOT);
        self::assertSame('75', $root->getAttribute('data-progress'));
        self::assertSame('enable', $root->getAttribute('data-animate'));
        self::assertSame('1000', $root->getAttribute('data-duration'));
        self::assertSame('--gap-height:24px;--gap-track:#e9ecef;--gap-color:#ffffff;--gap-custom:#3366ff;', $root->getAttribute('style'));
        self::assertTrue($root->hasAttribute('data-advanced-progress'));
        self::assertSame(0, $out->count('//h3'), 'No title by default.');

        self::assertSame(['Progress', '75%'], array_map(static fn (\DOMElement $span): string => trim($span->textContent), $out->all(self::ROOT . "/div[@class='g-advanced-progress-heading']/span")));

        $progress = $out->one(self::PROGRESS);
        self::assertSame('progressbar', $progress->getAttribute('role'));
        self::assertSame('75', $progress->getAttribute('aria-valuenow'));
        self::assertSame('0', $progress->getAttribute('aria-valuemin'));
        self::assertSame('100', $progress->getAttribute('aria-valuemax'));
        self::assertHasClass('g-progress-shape-rounded', $progress);

        self::assertSame(['progress-bar', 'bg-primary'], self::classes($out->one(self::BAR)));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/genesis-advancedprogressbar.js'], $out->scripts('footer'));
    }

    public function testOptionsChangeTheOutput(): void
    {
        $out = $this->renderParticle('advancedprogressbar', [
            'title' => 'Skills',
            'text' => 'Design',
            'progress' => 40,
            'showpercentage' => 'disable',
            'type' => 'success',
            'striped' => 'enable',
            'animatedstripes' => 'enable',
            'shape' => 'pill',
            'height' => 10,
            'trackcolor' => '#111111',
            'textcolor' => '#222222',
            'customcolor' => '#333333',
            'class' => 'one two',
            'animate' => 'disable',
            'duration' => 0,
        ]);

        $root = $out->one(self::ROOT);
        self::assertHasClass('one', $root);
        self::assertHasClass('two', $root);
        self::assertSame('40', $root->getAttribute('data-progress'));
        self::assertSame('disable', $root->getAttribute('data-animate'));
        self::assertSame('0', $root->getAttribute('data-duration'), 'A duration of 0 is kept, not replaced by the default.');
        self::assertSame('--gap-height:10px;--gap-track:#111111;--gap-color:#222222;--gap-custom:#333333;', $root->getAttribute('style'));
        self::assertSame('Skills', $out->text(self::ROOT . "/h3[@class='g-title']"));
        self::assertSame(['Design'], array_map(static fn (\DOMElement $span): string => trim($span->textContent), $out->all(self::ROOT . "/div[@class='g-advanced-progress-heading']/span")), 'Percentage hidden.');
        self::assertSame('40', $out->attr(self::PROGRESS, 'aria-valuenow'));
        self::assertHasClass('g-progress-shape-pill', $out->one(self::PROGRESS));
        self::assertSame(['progress-bar', 'bg-success', 'progress-bar-striped', 'progress-bar-animated'], self::classes($out->one(self::BAR)));
    }

    public function testCustomColorUsesTheCustomClassInsteadOfABootstrapBackground(): void
    {
        $out = $this->renderParticle('advancedprogressbar', ['type' => 'custom', 'customcolor' => '#abcdef']);

        self::assertSame(['progress-bar', 'g-progress-custom'], self::classes($out->one(self::BAR)));
        self::assertStringContainsString('--gap-custom:#abcdef;', $out->attr(self::ROOT, 'style'));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function progressValues(): iterable
    {
        yield 'zero is kept' => [0, '0'];
        yield 'decimal' => [33.5, '33.5'];
        yield 'numeric string' => ['60', '60'];
        yield 'above 100' => [150, '100'];
        yield 'negative' => [-5, '0'];
        yield 'not a number' => ['abc', '0'];
    }

    /**
     * The script clamps the bar width to 0-100; the markup (aria-valuenow, label) did not,
     * so screen readers announced "150" of a maximum of 100.
     *
     * @dataProvider progressValues
     */
    public function testProgressIsANumberBetween0And100(mixed $progress, string $expected): void
    {
        $out = $this->renderParticle('advancedprogressbar', ['progress' => $progress]);

        self::assertSame($expected, $out->attr(self::PROGRESS, 'aria-valuenow'));
        self::assertSame($expected, $out->attr(self::ROOT, 'data-progress'));
        self::assertSame($expected . '%', trim($out->all(self::ROOT . "/div[@class='g-advanced-progress-heading']/span")[1]->textContent));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('advancedprogressbar', [
            'text' => self::XSS_SCRIPT,
            'class' => self::XSS_ATTR_ONLY,
            'type' => self::XSS_ATTR_ONLY,
            'shape' => self::XSS_ATTR,
            'customcolor' => self::XSS_ATTR,
            'trackcolor' => self::XSS_ATTR_ONLY,
            'textcolor' => self::XSS_SCRIPT,
            'height' => self::XSS_ATTR,
            'animate' => self::XSS_ATTR,
            'duration' => self::XSS_ATTR_ONLY,
            'striped' => self::XSS_ATTR,
            'showpercentage' => self::XSS_ATTR,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, trim($out->first(self::ROOT . "/div[@class='g-advanced-progress-heading']/span")->textContent));
        self::assertSame(self::XSS_ATTR, $out->attr(self::ROOT, 'data-animate'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::ROOT, 'data-duration'));
        // Values that are not CSS values are dropped (css_value): they cannot end the declaration.
        self::assertStringContainsString('--gap-custom:;', $out->attr(self::ROOT, 'style'));
    }

    public function testTitleAcceptsHtmlByDesign(): void
    {
        $out = $this->renderParticle('advancedprogressbar', ['title' => 'My <em class="t">Skills</em>']);

        self::assertRawHtmlField($out, "//h3[@class='g-title']/em[@class='t']");
    }

    public function testUnknownOptionValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('advancedprogressbar', ['type' => 'unknown', 'shape' => '', 'striped' => 'maybe', 'showpercentage' => null, 'height' => '', 'title' => null, 'text' => '']);

        self::assertSame(['progress-bar', 'bg-unknown'], self::classes($out->one(self::BAR)), 'Unknown colors are an inert class.');
        self::assertHasClass('g-progress-shape-rounded', $out->one(self::PROGRESS), 'Empty shape falls back to rounded.');
        self::assertStringContainsString('--gap-height:24px;', $out->attr(self::ROOT, 'style'));
        self::assertSame('Progress75%', str_replace(' ', '', $out->text(self::ROOT . "/div[@class='g-advanced-progress-heading']")), 'Empty label and percentage use their defaults.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('advancedprogressbar', ['text' => 'Default label', 'progress' => 20, 'type' => 'danger']);
        $this->configureParticle('advancedprogressbar', ['progress' => 90], 'home');

        $default = $this->renderParticle('advancedprogressbar');
        self::assertSame('20', $default->attr(self::PROGRESS, 'aria-valuenow'));

        $outline = $this->renderParticle('advancedprogressbar', [], 'home');
        self::assertSame('90', $outline->attr(self::PROGRESS, 'aria-valuenow'));
        self::assertStringContainsString('Default label', $outline->text(self::ROOT), 'Inherited from the default outline.');
        self::assertHasClass('bg-danger', $outline->one(self::BAR));
    }

    public function testDisabledRendersNothing(): void
    {
        self::assertTrue($this->renderParticle('advancedprogressbar', ['enabled' => 0])->isEmpty());
    }
}
