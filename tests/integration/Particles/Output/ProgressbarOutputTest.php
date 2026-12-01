<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Progress Bar: a list of Bootstrap progress bars, stacked (one .progress per item)
 * or segmented (one .progress with a bar per item). progressbar.js fills each bar
 * from data-progressbar-target; the markup starts at width 0.
 */
final class ProgressbarOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['progressbar'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-progressbar-particle ')]";
    private const BARS = "//div[contains(concat(' ', normalize-space(@class), ' '), ' progress-bar ')]";

    private const ITEMS = [
        ['title' => 'HTML', 'progress' => 90, 'color' => 'success'],
        ['title' => 'CSS', 'progress' => 60, 'color' => 'custom', 'customcolor' => '#123456', 'textcolor' => '#000000', 'striped' => 'enable', 'stripedcustom' => 'enable', 'stripedcolor' => '#eeeeee', 'animatedstripes' => 'enable'],
        ['title' => 'JS', 'progress' => 0],
    ];

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('progressbar');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-progressbar-particle'], self::classes($root));
        self::assertTrue($root->hasAttribute('data-progressbar'));
        self::assertSame('enable', $root->getAttribute('data-animate'));
        self::assertSame('1000', $root->getAttribute('data-duration'));
        self::assertSame('', $root->getAttribute('data-progressbar-label-font'));
        self::assertSame('--gpb-height:24px;--gpb-track:#e9ecef;--gpb-label-color:#222222;--gpb-label-size:14px;', $root->getAttribute('style'));
        self::assertSame(0, $out->count(self::BARS), 'No bars by default.');
        self::assertSame(0, $out->count('//h3'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/progressbar.js'], $out->scripts('footer'));
    }

    public function testStackedLayoutRendersOneProgressPerItem(): void
    {
        $out = $this->renderParticle('progressbar', ['title' => 'Skills', 'shape' => 'pill', 'progressbar' => self::ITEMS]);

        self::assertSame('Skills', $out->text(self::ROOT . "/h3[@class='g-title']"));
        $rows = $out->all(self::ROOT . "/div[@class='g-progressbar-row']");
        self::assertCount(3, $rows);
        self::assertSame(['HTML', 'CSS', 'JS'], array_map(static fn (\DOMElement $label): string => trim($label->textContent), $out->all(self::ROOT . "/div[@class='g-progressbar-row']/div[@class='g-progressbar-label']")));

        $progress = $out->all(self::ROOT . "/div[@class='g-progressbar-row']/div[contains(@class, 'progress ') or @class='progress']");
        self::assertCount(3, $progress);
        self::assertSame(['progress', 'g-progressbar-shape-pill'], self::classes($progress[0]));

        $bars = $out->all(self::BARS);
        self::assertCount(3, $bars);
        foreach ([['90', 'HTML'], ['60', 'CSS'], ['0', 'JS']] as $i => [$value, $label]) {
            self::assertSame('progressbar', $bars[$i]->getAttribute('role'));
            self::assertSame($value, $bars[$i]->getAttribute('aria-valuenow'));
            self::assertSame('0', $bars[$i]->getAttribute('aria-valuemin'));
            self::assertSame('100', $bars[$i]->getAttribute('aria-valuemax'));
            self::assertSame($label, $bars[$i]->getAttribute('aria-label'));
            self::assertSame($value, $bars[$i]->getAttribute('data-progressbar-target'));
            self::assertSame($value . '%', trim($bars[$i]->textContent), 'Percentage shown.');
            self::assertStringStartsWith('width:0;', $bars[$i]->getAttribute('style'), 'The script animates the width from 0.');
        }

        self::assertSame(['progress-bar', 'g-progressbar-bar', 'bg-success'], self::classes($bars[0]));
        self::assertSame(['progress-bar', 'g-progressbar-bar', 'g-progressbar-custom', 'progress-bar-striped', 'g-progressbar-stripe-custom', 'progress-bar-animated'], self::classes($bars[1]));
        self::assertSame('width:0;--gpb-bar-color:#123456;--gpb-bar-text:#000000;--gpb-stripe-color:#eeeeee;', $bars[1]->getAttribute('style'));
        self::assertSame(['progress-bar', 'g-progressbar-bar', 'bg-primary'], self::classes($bars[2]), 'Default color: primary.');
        self::assertSame('width:0;--gpb-bar-color:#3366ff;--gpb-bar-text:#ffffff;', $bars[2]->getAttribute('style'));
    }

    public function testSegmentedLayoutRendersOneProgressWithALegend(): void
    {
        $out = $this->renderParticle('progressbar', ['layout' => 'segmented', 'title' => 'Budget <em>2026</em>', 'progressbar' => self::ITEMS]);

        $progress = $out->one(self::ROOT . "/div[contains(concat(' ', normalize-space(@class), ' '), ' progress ')]");
        self::assertSame(['progress', 'g-progressbar-shape-rounded'], self::classes($progress));
        // A progressbar role without a value around three progressbars was announced as an
        // indeterminate progress bar: the container is a labelled group (Bootstrap multiple bars).
        self::assertSame('group', $progress->getAttribute('role'));
        self::assertSame('Budget 2026', $progress->getAttribute('aria-label'), 'The label is text, without the title markup.');
        self::assertCount(3, $out->all(self::ROOT . "/div[contains(concat(' ', normalize-space(@class), ' '), ' progress ')]/div[@role='progressbar']"));
        self::assertSame(0, $out->count("//div[@class='g-progressbar-row']"));

        self::assertSame(['HTML — 90%', 'CSS — 60%', 'JS — 0%'], array_map(static fn (\DOMElement $li): string => trim($li->textContent), $out->all(self::ROOT . "/ul[@class='g-progressbar-legend']/li[@class='g-progressbar-label']")));

        $hidden = $this->renderParticle('progressbar', ['layout' => 'segmented', 'showpercentage' => 'disable', 'progressbar' => self::ITEMS]);
        self::assertSame(0, $hidden->count('//ul'), 'No legend without percentages.');
        self::assertSame('', trim($hidden->first(self::BARS)->textContent));
        self::assertSame('Progress', $hidden->attr("//div[@role='group']", 'aria-label'), 'Default label.');
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('progressbar', [
            'class' => 'skills',
            'height' => 8,
            'trackcolor' => '#000',
            'labelcolor' => '#111',
            'labelfontsize' => 18,
            'labelfont' => 'family=Roboto',
            'animate' => 'disable',
            'duration' => 0,
            'showpercentage' => 'disable',
            'progressbar' => [['title' => 'A', 'progress' => 50]],
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-progressbar-particle', 'skills'], self::classes($root));
        self::assertSame('disable', $root->getAttribute('data-animate'));
        self::assertSame('0', $root->getAttribute('data-duration'));
        self::assertSame('family=Roboto', $root->getAttribute('data-progressbar-label-font'));
        self::assertSame('--gpb-height:8px;--gpb-track:#000;--gpb-label-color:#111;--gpb-label-size:18px;', $root->getAttribute('style'));
        self::assertSame('', trim($out->one(self::BARS)->textContent), 'Percentage hidden.');
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function progressValues(): iterable
    {
        yield 'decimal' => [12.5, '12.5'];
        yield 'numeric string' => ['40', '40'];
        yield 'above 100' => [250, '100'];
        yield 'negative' => [-10, '0'];
        yield 'not a number' => ['lots', '0'];
        yield 'empty' => ['', '0'];
    }

    /**
     * progressbar.js clamps the width; aria-valuenow, the target and the label were not clamped.
     *
     * @dataProvider progressValues
     */
    public function testProgressIsANumberBetween0And100(mixed $progress, string $expected): void
    {
        $out = $this->renderParticle('progressbar', ['layout' => 'segmented', 'progressbar' => [['title' => 'A', 'progress' => $progress]]]);

        $bar = $out->one(self::BARS);
        self::assertSame($expected, $bar->getAttribute('aria-valuenow'));
        self::assertSame($expected, $bar->getAttribute('data-progressbar-target'));
        self::assertSame($expected . '%', trim($bar->textContent));
        self::assertSame('A — ' . $expected . '%', trim($out->text('//li')));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('progressbar', [
            'class' => self::XSS_ATTR_ONLY,
            'shape' => self::XSS_ATTR,
            'height' => self::XSS_ATTR,
            'trackcolor' => self::XSS_ATTR_ONLY,
            'labelfont' => self::XSS_ATTR,
            'animate' => self::XSS_ATTR_ONLY,
            'duration' => self::XSS_SCRIPT,
            'progressbar' => [
                ['title' => 'T', 'progress' => self::XSS_ATTR, 'color' => self::XSS_ATTR_ONLY, 'customcolor' => self::XSS_ATTR, 'textcolor' => self::XSS_ATTR_ONLY, 'striped' => 'enable', 'stripedcustom' => 'enable', 'stripedcolor' => self::XSS_ATTR],
                ['title' => 'U', 'color' => 'custom', 'customcolor' => self::XSS_SCRIPT],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr(self::ROOT, 'data-progressbar-label-font'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::ROOT, 'data-animate'));
        self::assertSame('0', $out->first(self::BARS)->getAttribute('aria-valuenow'));

        // Titles are HTML by design in the visible label, and escaped in aria-label.
        $label = $this->renderParticle('progressbar', ['progressbar' => [['title' => self::XSS_ATTR_ONLY, 'progress' => 5]]]);
        self::assertNoInjectedMarkup($label);
        self::assertSame(self::XSS_ATTR_ONLY, $label->one(self::BARS)->getAttribute('aria-label'));
    }

    public function testTitlesAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('progressbar', ['title' => '<em class="t">T</em>', 'progressbar' => [['title' => '<i class="fa fa-code"></i> Code', 'progress' => 10]]]);

        self::assertRawHtmlField($out, "//h3/em[@class='t']");
        self::assertRawHtmlField($out, "//div[@class='g-progressbar-label']/i[@class='fa fa-code']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('progressbar', ['layout' => 'unknown', 'shape' => '', 'progressbar' => [[], ['color' => '']]]);

        self::assertCount(2, $out->all("//div[@class='g-progressbar-row']"), 'Unknown layouts are stacked.');
        self::assertSame(['progress-bar', 'g-progressbar-bar', 'bg-primary'], self::classes($out->all(self::BARS)[1]));
        self::assertSame('0', $out->all(self::BARS)[0]->getAttribute('aria-valuenow'));
        self::assertSame('', $out->all(self::BARS)[0]->getAttribute('aria-label'));
        self::assertHasClass('g-progressbar-shape-rounded', $out->first("//div[@class='g-progressbar-row']/div[2]"));

        $none = $this->renderParticle('progressbar', ['layout' => 'segmented', 'progressbar' => null]);
        self::assertSame(0, $none->count(self::BARS));
        self::assertSame(0, $none->count('//li'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('progressbar', ['title' => 'Default title', 'progressbar' => [['title' => 'A', 'progress' => 10]]]);
        $this->configureParticle('progressbar', ['layout' => 'segmented'], 'home');

        $default = $this->renderParticle('progressbar');
        self::assertCount(1, $default->all("//div[@class='g-progressbar-row']"));

        $outline = $this->renderParticle('progressbar', [], 'home');
        self::assertSame(0, $outline->count("//div[@class='g-progressbar-row']"));
        self::assertSame('10', $outline->one(self::BARS)->getAttribute('aria-valuenow'), 'Items inherited from the default outline.');
        self::assertSame('Default title', $outline->text('//h3'));
    }
}
