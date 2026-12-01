<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Frameworks and Lightcase atoms: they only load a framework into the document.
 */
final class FrameworkAtomsOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['frameworks', 'lightcase'];

    public function testFrameworksLoadsBootstrapByDefault(): void
    {
        $out = $this->renderParticle('frameworks');

        self::assertTrue($out->isEmpty(), 'Atoms render no HTML.');
        self::assertSame(['bootstrap.5'], $out->frameworks(), 'Bootstrap 5 is enabled by default (blueprint).');
    }

    public function testFrameworksWithBootstrapDisabled(): void
    {
        $out = $this->renderParticle('frameworks', ['bootstrap5' => ['enabled' => 0]]);

        self::assertSame([], $out->frameworks());
    }

    public function testFrameworksOutlineOverride(): void
    {
        $this->configureParticle('frameworks', ['bootstrap5' => ['enabled' => 0]], 'home');

        self::assertSame(['bootstrap.5'], $this->renderParticle('frameworks')->frameworks());
        self::assertSame([], $this->renderParticle('frameworks', [], 'home')->frameworks(), 'The outline turns Bootstrap off.');
    }

    public function testFrameworksInvalidValues(): void
    {
        self::assertSame([], $this->renderParticle('frameworks', ['bootstrap5' => ['enabled' => '']])->frameworks(), 'Empty means off.');
        $out = $this->renderParticle('frameworks', ['bootstrap5' => 'unexpected']);
        self::assertTrue($out->isEmpty(), 'A malformed setting renders no garbage.');
        self::assertSame([], $out->frameworks(), 'A malformed setting replaces the default: nothing is enabled.');
    }

    public function testLightcaseLoadsItsFramework(): void
    {
        $out = $this->renderParticle('lightcase');

        self::assertTrue($out->isEmpty());
        self::assertSame(['lightcase.init'], $out->frameworks());
    }

    public function testDisabledAtomsLoadNothing(): void
    {
        $this->configureParticle('lightcase', ['enabled' => false]);

        self::assertSame([], $this->renderParticle('lightcase')->frameworks());
        self::assertSame([], $this->renderParticle('frameworks', ['enabled' => 0])->frameworks());
    }
}
