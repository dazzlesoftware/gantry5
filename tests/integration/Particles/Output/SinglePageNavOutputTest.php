<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Single Page Navigation atom: one inline script (document head) that smooth-scrolls
 * the links of a navigation section and drives Bootstrap ScrollSpy.
 */
final class SinglePageNavOutputTest extends ParticleOutputTestCase
{
    use JavascriptStrings;

    public const PARTICLES = ['singlepagenav'];

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('singlepagenav');

        self::assertTrue($out->isEmpty(), 'Atoms render no HTML.');
        $scripts = $out->inlineScripts('head');
        self::assertCount(1, $scripts);
        $script = $scripts[0];

        self::assertSame('#g-navigation', self::jsString($script, 'document.querySelector('));
        self::assertSame('.g-social a', self::jsString($script, 'const excluded = '));
        self::assertSame('current', self::jsString($script, 'const currentClass = '));
        self::assertStringContainsString('const duration = 400;', $script);
        self::assertStringContainsString('const updateHash = false;', $script);
        self::assertStringContainsString("const offset = document.getElementById('g-navigation')?.offsetHeight || 0;", $script, 'Offset is enabled by default.');
        self::assertStringContainsString('new bootstrap.ScrollSpy(document.body', $script, 'Uses Bootstrap ScrollSpy.');
        self::assertStringNotContainsString('<script', $script, 'The document adds the script tags.');
    }

    public function testOptions(): void
    {
        $out = $this->renderParticle('singlepagenav', [
            'section' => '#my-menu',
            'offset' => 'disabled',
            'currentClass' => 'is-current',
            'updateHash' => 'enabled',
            'speed' => 900,
            'class' => '.skip',
        ]);

        $script = $out->inlineScripts('head')[0];
        self::assertSame('#my-menu', self::jsString($script, 'document.querySelector('));
        self::assertSame('.skip', self::jsString($script, 'const excluded = '));
        self::assertSame('is-current', self::jsString($script, 'const currentClass = '));
        self::assertStringContainsString('const duration = 900;', $script);
        self::assertStringContainsString('const updateHash = true;', $script);
        self::assertStringContainsString('const offset = 0;', $script);
    }

    public function testValuesCannotBreakOutOfTheScript(): void
    {
        $section = "#x');alert(1);//";
        $class = "a'b</script><script>alert(2)</script>";
        $out = $this->renderParticle('singlepagenav', [
            'section' => $section,
            'class' => $class,
            'currentClass' => 'c&d"',
            'speed' => '1;alert(3)',
        ]);

        $script = $out->inlineScripts('head')[0];
        self::assertSame($section, self::jsString($script, 'document.querySelector('), 'The selector is a JavaScript string with the configured value.');
        self::assertSame($class, self::jsString($script, 'const excluded = '));
        self::assertSame('c&d"', self::jsString($script, 'const currentClass = '));
        self::assertStringNotContainsString('</script>', $script);
        self::assertStringNotContainsString('alert(3)', $script, 'The speed is a number: code after it is not run.');
        self::assertStringContainsString('const duration = 1;', $script);
    }

    public function testNonNumericSpeedStillGivesValidJavascript(): void
    {
        $script = $this->renderParticle('singlepagenav', ['speed' => 'fast'])->inlineScripts('head')[0];

        self::assertMatchesRegularExpression('/const duration = \d+;/', $script);
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('singlepagenav', ['section' => '#default-nav', 'speed' => 250]);
        $this->configureParticle('singlepagenav', ['section' => '#outline-nav'], 'home');

        $default = $this->renderParticle('singlepagenav')->inlineScripts('head')[0];
        self::assertSame('#default-nav', self::jsString($default, 'document.querySelector('));

        $outline = $this->renderParticle('singlepagenav', [], 'home')->inlineScripts('head')[0];
        self::assertSame('#outline-nav', self::jsString($outline, 'document.querySelector('));
        self::assertStringContainsString('const duration = 250;', $outline, 'Inherited from the default outline.');
    }

    public function testDisabledAddsNothing(): void
    {
        self::assertSame([], $this->renderParticle('singlepagenav', ['enabled' => 0])->inlineScripts('head'));
    }
}
