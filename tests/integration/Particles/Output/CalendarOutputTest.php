<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Calendar particle: container with size / color variables, and an inline
 * footer script creating the calendar with its events (JavaScript-escaped).
 */
final class CalendarOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['calendar'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('calendar');

        self::assertSame(['g-calendar-particle'], self::classes($out->one("//div[@id='calendar-1-particle']/div")));
        $calendar = $out->one('//div[@id="g-calendar-1"]');
        self::assertSame(['g-calendar'], self::classes($calendar));
        self::assertFalse($calendar->hasAttribute('style'), 'No size or color overrides by default.');
        self::assertSame(0, $out->count('//h2'));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/calendar.js'], $out->scripts('footer'));

        $config = $this->config($out);
        self::assertSame(['Events', 'fa fa-arrow-circle-left', 'fa fa-arrow-circle-right', 'fa fa-close', []], [$config['eventsHeader'], $config['previousIcon'], $config['nextIcon'], $config['closeIcon'], $config['events']]);
        self::assertSame("document.getElementById('g-calendar-1')", $config['element']);
    }

    public function testTitleVariablesAndEvents(): void
    {
        $out = $this->renderParticle('calendar', [
            'title' => 'Our <b>events</b>', 'class' => 'cal', 'eventsheader' => 'Upcoming', 'iconprev' => 'fa fa-chevron-left', 'iconnext' => 'fa fa-chevron-right', 'closeicon' => 'fa fa-times',
            'titlefontsize' => 20, 'iconcolor' => '#ff0000', 'eventdescfontsize' => 12,
            'events' => [
                ['title' => 'Launch', 'begin' => '2026-12-01', 'end' => '2026-12-02', 'description' => 'Launch party', 'link' => 'https://example.test/launch', 'target' => '_self'],
                ['title' => 'Meetup', 'begin' => '2026-12-10'],
            ],
        ]);

        self::assertHasClass('cal', $out->one("//div[@id='calendar-1-particle']/div"));
        self::assertSame('events', $out->text('//h2[@class="g-title"]/b'), 'The title accepts HTML by design.');
        self::assertSame(['--g-calendar-title-size' => '20px', '--g-calendar-icon-color' => '#ff0000', '--g-calendar-event-desc-size' => '12px'], self::cssVars($out->attr('//div[@id="g-calendar-1"]', 'style')));

        $config = $this->config($out);
        self::assertSame(['Upcoming', 'fa fa-chevron-left', 'fa fa-chevron-right', 'fa fa-times'], [$config['eventsHeader'], $config['previousIcon'], $config['nextIcon'], $config['closeIcon']]);
        self::assertSame([
            ['id' => 'g-calendar-1-event-1', 'startDate' => '2026-12-01', 'endDate' => '2026-12-02', 'title' => 'Launch', 'url' => 'https://example.test/launch', 'target' => '_self', 'desc' => 'Launch party'],
            ['id' => 'g-calendar-1-event-2', 'startDate' => '2026-12-10', 'endDate' => '', 'title' => 'Meetup', 'url' => '', 'target' => '_blank', 'desc' => ''],
        ], $config['events'], 'Missing values are empty strings; the target defaults to a new window.');
    }

    public function testEventValuesCannotLeaveTheirJavascriptStrings(): void
    {
        $payload = "'); alert(1); ('" . self::XSS_SCRIPT . "</script><script>alert(2)</script>\\";
        $out = $this->renderParticle('calendar', ['eventsheader' => $payload, 'closeicon' => $payload, 'events' => [
            ['title' => $payload, 'begin' => $payload, 'end' => $payload, 'description' => $payload, 'link' => $payload, 'target' => $payload],
        ]]);

        [$script] = $out->inlineScripts('footer');
        self::assertStringNotContainsString('</script', $script);
        self::assertStringNotContainsString("');", $script);
        $config = $this->config($out);
        self::assertSame($payload, $config['eventsHeader']);
        self::assertSame($payload, $config['closeIcon']);
        foreach (['startDate', 'endDate', 'title', 'url', 'target', 'desc'] as $key) {
            self::assertSame($payload, $config['events'][0][$key], $key);
        }
    }

    public function testCssVariablesAndClassAreEscaped(): void
    {
        $attributes = ['class' => self::XSS_ATTR_ONLY, 'title' => 'T'];
        foreach (['titlefontsize', 'numbersfontsize', 'iconsize', 'iconcolor', 'closeiconsize', 'closeiconcolor', 'closebuttoncolor', 'closebuttonhovercolor', 'eventtitlefontsize', 'eventdescfontsize'] as $field) {
            $attributes[$field] = self::XSS_ATTR;
        }

        $out = $this->renderParticle('calendar', $attributes);

        self::assertNoInjectedMarkup($out);
        // Not a CSS value: dropped (css_value), so it cannot end the declaration either.
        self::assertSame('px', self::cssVars($out->attr('//div[@id="g-calendar-1"]', 'style'))['--g-calendar-title-size']);
        self::assertSame('12px', self::cssVars($this->renderParticle('calendar', ['titlefontsize' => '12'])->attr('//div[@id="g-calendar-1"]', 'style'))['--g-calendar-title-size']);
    }

    public function testIdsFollowTheParticleId(): void
    {
        $out = $this->renderParticle('calendar', ['events' => [['title' => 'A']]], 'default', [], 'calendar-9');

        self::assertSame(1, $out->count('//div[@id="g-calendar-9"]'));
        self::assertSame("document.getElementById('g-calendar-9')", $this->config($out)['element']);
        self::assertSame('g-calendar-9-event-1', $this->config($out)['events'][0]['id']);
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('calendar', ['eventsheader' => 'Default header', 'events' => [['title' => 'Inherited']]]);
        $this->configureParticle('calendar', ['eventsheader' => 'Outline header'], 'home');

        self::assertSame('Default header', $this->config($this->renderParticle('calendar'))['eventsHeader']);
        $outline = $this->config($this->renderParticle('calendar', [], 'home'));
        self::assertSame('Outline header', $outline['eventsHeader']);
        self::assertSame('Inherited', $outline['events'][0]['title']);
    }

    /**
     * Reads the options of the GenesisCalendar.create() call in the inline footer script.
     *
     * Values are single-quoted JavaScript strings escaped with |e('js'); they are decoded here
     * as JSON strings (the escapes Twig uses, \uXXXX and \xXX, are converted).
     *
     * @return array<string, mixed>
     */
    private function config(RenderedParticle $out): array
    {
        $scripts = $out->inlineScripts('footer');
        self::assertCount(1, $scripts, 'One inline script creates the calendar.');
        $script = $scripts[0];
        self::assertMatchesRegularExpression('/GenesisCalendar\.create\((document\.getElementById\(\'[^\']*\'\)),/', $script);
        preg_match('/GenesisCalendar\.create\((document\.getElementById\(\'[^\']*\'\)),/', $script, $element);

        $decode = static function (string $value): string {
            $value = preg_replace_callback('/\\\\x([0-9A-Fa-f]{2})/', static fn (array $m): string => sprintf('\\u00%s', $m[1]), $value);

            return (string) json_decode('"' . str_replace('"', '\\"', (string) $value) . '"', false, 512, JSON_THROW_ON_ERROR);
        };

        $string = "'((?:[^'\\\\]|\\\\.)*)'";
        $config = ['element' => $element[1]];
        foreach (['locale', 'eventsHeader', 'previousIcon', 'nextIcon', 'closeIcon'] as $key) {
            self::assertMatchesRegularExpression("/\\b{$key}: {$string},/", $script, $key);
            preg_match("/\\b{$key}: {$string},/", $script, $m);
            $config[$key] = $decode($m[1]);
        }

        $config['events'] = [];
        preg_match_all("/\\{\\s*id: {$string},\\s*startDate: {$string},\\s*endDate: {$string},\\s*title: {$string},\\s*url: {$string},\\s*target: {$string},\\s*desc: {$string}\\s*\\}/", $script, $events, PREG_SET_ORDER);
        foreach ($events as $event) {
            $config['events'][] = array_combine(['id', 'startDate', 'endDate', 'title', 'url', 'target', 'desc'], array_map($decode, array_slice($event, 1)));
        }
        self::assertSame(substr_count($script, 'startDate:'), count($config['events']), 'Every event has the expected shape.');

        return $config;
    }
}
