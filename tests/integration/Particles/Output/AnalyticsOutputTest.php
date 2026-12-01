<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Google Analytics atom: adds the gtag.js loader and an inline configuration script to the
 * document head; renders no HTML of its own.
 */
final class AnalyticsOutputTest extends ParticleOutputTestCase
{
    use JavascriptStrings;

    public const PARTICLES = ['analytics'];

    public function testWithoutCodeAddsNothing(): void
    {
        $out = $this->renderParticle('analytics');

        self::assertTrue($out->isEmpty(), 'Atoms render no HTML.');
        self::assertSame([], $out->scripts('head'));
        self::assertSame([], $out->inlineScripts('head'));
        self::assertSame([], $out->scripts('footer'));
    }

    public function testCodeAddsLoaderAndConfiguration(): void
    {
        $out = $this->renderParticle('analytics', ['ua' => ['code' => 'G-ABC123']]);

        self::assertTrue($out->isEmpty());
        self::assertSame(['https://www.googletagmanager.com/gtag/js?id=G-ABC123'], $out->scripts('head'));
        $script = $out->assets()['scripts']['head'];
        $loader = array_values(array_filter($script, static fn (array $s): bool => isset($s['src'])))[0];
        self::assertTrue($loader['async'], 'The loader is async.');

        $inline = $out->inlineScripts('head');
        self::assertCount(1, $inline);
        self::assertSame('G-ABC123', self::jsString($inline[0], "gtag('config', "));
        self::assertStringContainsString('window.dataLayer = window.dataLayer || [];', $inline[0]);
        self::assertStringNotContainsString('anonymize_ip', $inline[0], 'IP anonymization is off by default (blueprint).');
    }

    public function testAnonymizeIp(): void
    {
        $out = $this->renderParticle('analytics', ['ua' => ['code' => 'G-ABC123', 'anonym' => true]]);

        self::assertStringContainsString("gtag('set', { 'anonymize_ip': true });", $out->inlineScripts('head')[0]);
    }

    public function testCodeCannotBreakOutOfTheJavascriptStringOrTheUrl(): void
    {
        $code = "x');alert(1);//</script><script>alert(2)</script>&a=b";
        $out = $this->renderParticle('analytics', ['ua' => ['code' => $code]]);

        $inline = $out->inlineScripts('head')[0];
        // The value is a JavaScript string literal: no quote, no "</script>", no HTML entities shown as text.
        self::assertSame($code, self::jsString($inline, "gtag('config', "), 'The JavaScript string is the configured code.');
        self::assertStringNotContainsString('</script>', $inline);
        self::assertStringNotContainsString('&#039;', $inline, 'HTML escaping in JavaScript showed entities as text.');

        // The loader URL carries the code as one query parameter.
        $src = $out->scripts('head')[0];
        self::assertStringStartsWith('https://www.googletagmanager.com/gtag/js?id=', $src);
        parse_str((string) parse_url($src, PHP_URL_QUERY), $query);
        self::assertSame(['id' => $code], $query, 'The code is URL-encoded: "&a=b" adds no parameter.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('analytics', ['ua' => ['code' => 'G-DEFAULT', 'anonym' => true]]);
        $this->configureParticle('analytics', ['ua' => ['code' => 'G-OUTLINE']], 'home');

        self::assertSame('G-DEFAULT', self::jsString($this->renderParticle('analytics')->inlineScripts('head')[0], "gtag('config', "));

        $inline = $this->renderParticle('analytics', [], 'home')->inlineScripts('head')[0];
        self::assertSame('G-OUTLINE', self::jsString($inline, "gtag('config', "));
        self::assertStringContainsString('anonymize_ip', $inline, 'Inherited from the default outline.');
    }

    public function testDisabledAddsNothing(): void
    {
        $out = $this->renderParticle('analytics', ['enabled' => 0, 'ua' => ['code' => 'G-ABC123']]);

        self::assertSame([], $out->scripts('head'));
        self::assertSame([], $out->inlineScripts('head'));
    }
}
