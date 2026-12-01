<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Simple Counter: countdown to a date (simplecounter.js builds the blocks from
 * data-countdown and the unit label attributes).
 */
final class SimplecounterOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['simplecounter'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-simplecounter ')]";
    private const CALENDAR = self::ROOT . "/div[@class='g-simplecounter-block']/div[@data-simplecounter]";

    private const LABELS = [
        'daytext' => 'Day', 'daystext' => 'Days', 'hourtext' => 'Hour', 'hourstext' => 'Hours',
        'minutetext' => 'Minute', 'minutestext' => 'Minutes', 'secondtext' => 'Second', 'secondstext' => 'Seconds',
    ];

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('simplecounter');

        $root = $out->one(self::ROOT);
        self::assertSame(['g-simplecounter', 'g-simplecounter-shape-rounded'], self::classes($root));
        self::assertSame(
            '--g-simplecounter-number-size:32px; --g-simplecounter-number-color:#ffffff;--g-simplecounter-label-size:14px;--g-simplecounter-block-height:80px; --g-simplecounter-block-start:var(--bs-primary); --g-simplecounter-block-end:#0037dd; --g-simplecounter-block-angle:135deg;',
            RenderedParticle::normalize($root->getAttribute('style'))
        );
        self::assertSame(0, $out->count('//h2'));

        $calendar = $out->one(self::CALENDAR);
        self::assertSame(['g-simplecounter-calendar', 'row'], self::classes($calendar));
        self::assertSame('g-simplecounter-1', $calendar->getAttribute('id'));
        self::assertSame('2030-01-01', $calendar->getAttribute('data-countdown'));
        foreach (self::LABELS as $field => $label) {
            self::assertSame($label, $calendar->getAttribute('data-simplecounter-' . $field), $field);
        }
        foreach (['titlefont', 'descriptionfont', 'numberfont', 'labelfont'] as $font) {
            self::assertSame('', $calendar->getAttribute('data-simplecounter-' . $font));
        }

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/simplecounter.js'], $out->scripts('footer'));
    }

    public function testDateLabelsAndContent(): void
    {
        $labels = ['daytext' => 'Tag', 'daystext' => 'Tage', 'hourtext' => 'Stunde', 'hourstext' => 'Stunden', 'minutetext' => 'Minute', 'minutestext' => 'Minuten', 'secondtext' => 'Sekunde', 'secondstext' => 'Sekunden'];
        $out = $this->renderParticle('simplecounter', [
            'title' => 'Launch',
            'desc' => '<p>Coming soon</p>',
            'year' => 2031,
            'month' => 11,
            'date' => 24,
            'class' => 'launch',
            'titlefont' => 'family=Roboto',
        ] + $labels);

        self::assertSame('Launch', $out->text(self::ROOT . "/h2[@class='g-title title g-simplecounter-title']"));
        self::assertSame('Coming soon', $out->text(self::ROOT . "/div[@class='g-simplecounter-content']/p"));
        self::assertHasClass('launch', $out->one(self::ROOT));

        $calendar = $out->one(self::CALENDAR);
        self::assertSame('2031-12-24', $calendar->getAttribute('data-countdown'), 'Month options are 0-based (0 = January).');
        foreach ($labels as $field => $label) {
            self::assertSame($label, $calendar->getAttribute('data-simplecounter-' . $field));
        }
        self::assertSame('family=Roboto', $calendar->getAttribute('data-simplecounter-titlefont'));
    }

    public function testBlockColorsGradientShapeAndTypography(): void
    {
        $out = $this->renderParticle('simplecounter', [
            'blockcolor' => 'custom',
            'customcolor' => '#ff0000',
            'gradient' => 'enable',
            'gradientcolor' => '#00ff00',
            'gradientangle' => 90,
            'blockshape' => 'pill',
            'blockheight' => 100,
            'titlefontsize' => 40,
            'titlecolor' => '#111111',
            'descriptionfontsize' => 16,
            'descriptioncolor' => '#222222',
            'labelcolor' => '#333333',
        ]);

        $root = $out->one(self::ROOT);
        self::assertSame(['g-simplecounter', 'g-simplecounter-shape-pill', 'g-simplecounter-gradient'], self::classes($root));
        $style = RenderedParticle::normalize($root->getAttribute('style'));
        foreach ([
            '--g-simplecounter-title-size:40px;', '--g-simplecounter-title-color:#111111;',
            '--g-simplecounter-description-size:16px;', '--g-simplecounter-description-color:#222222;',
            '--g-simplecounter-label-color:#333333;', '--g-simplecounter-block-height:100px;',
            '--g-simplecounter-block-start:#ff0000;', '--g-simplecounter-block-end:#00ff00;', '--g-simplecounter-block-angle:90deg;',
        ] as $variable) {
            self::assertStringContainsString($variable, $style);
        }

        $success = $this->renderParticle('simplecounter', ['blockcolor' => 'success']);
        self::assertStringContainsString('--g-simplecounter-block-start:var(--bs-success);', $success->attr(self::ROOT, 'style'));
        self::assertNotHasClass('g-simplecounter-gradient', $success->one(self::ROOT));
    }

    public function testPayloadsAreEscaped(): void
    {
        $payloads = [];
        foreach (array_keys(self::LABELS) as $i => $field) {
            $payloads[$field] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('simplecounter', $payloads + [
            'year' => self::XSS_ATTR,
            'blockcolor' => self::XSS_ATTR_ONLY,
            'blockshape' => self::XSS_ATTR,
            'class' => self::XSS_ATTR_ONLY,
            'titlecolor' => self::XSS_ATTR,
            'gradientcolor' => self::XSS_SCRIPT,
            'numberfont' => self::XSS_ATTR,
            'labelfont' => self::XSS_ATTR_ONLY,
        ]);

        self::assertNoInjectedMarkup($out);
        $calendar = $out->one(self::CALENDAR);
        foreach ($payloads as $field => $payload) {
            self::assertSame($payload, $calendar->getAttribute('data-simplecounter-' . $field));
        }
        self::assertSame(self::XSS_ATTR . '-01-01', $calendar->getAttribute('data-countdown'));
    }

    public function testTitleAndDescriptionAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('simplecounter', ['title' => 'Go <em class="t">live</em>', 'desc' => '<strong class="d">Soon</strong>']);

        self::assertRawHtmlField($out, "//h2/em[@class='t']");
        self::assertRawHtmlField($out, "//div[@class='g-simplecounter-content']/strong[@class='d']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('simplecounter', ['year' => '', 'month' => '', 'date' => '', 'blockshape' => '', 'daytext' => '', 'numberfontsize' => null]);

        self::assertSame('2030-01-01', $out->attr(self::CALENDAR, 'data-countdown'), 'Empty values use the defaults.');
        self::assertSame('Day', $out->attr(self::CALENDAR, 'data-simplecounter-daytext'));
        self::assertHasClass('g-simplecounter-shape-rounded', $out->one(self::ROOT));
        self::assertStringContainsString('--g-simplecounter-number-size:32px;', $out->attr(self::ROOT, 'style'));

        $numbers = $this->renderParticle('simplecounter', ['month' => '5', 'date' => '9']);
        self::assertSame('2030-06-09', $numbers->attr(self::CALENDAR, 'data-countdown'), 'Numeric strings from the form.');

        $text = $this->renderParticle('simplecounter', ['month' => 'june', 'date' => 'first']);
        self::assertSame('2030-01-01', $text->attr(self::CALENDAR, 'data-countdown'), 'Values that are not numbers use the defaults.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('simplecounter', ['year' => 2040, 'month' => 2, 'title' => 'Default title']);
        $this->configureParticle('simplecounter', ['date' => 15], 'home');

        self::assertSame('2040-03-01', $this->renderParticle('simplecounter')->attr(self::CALENDAR, 'data-countdown'));
        $outline = $this->renderParticle('simplecounter', [], 'home');
        self::assertSame('2040-03-15', $outline->attr(self::CALENDAR, 'data-countdown'));
        self::assertSame('Default title', $outline->text('//h2'));
    }
}
