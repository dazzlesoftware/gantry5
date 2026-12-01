<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use PHPUnit\Framework\TestCase;

/**
 * Every engine particle (engines/common/genesis-core/particles/*.yaml) has a
 * behavioural output test: a ParticleOutputTestCase subclass in this folder
 * listing it in PARTICLES. Adding a particle without an output test fails here.
 */
final class ParticleOutputCoverageTest extends TestCase
{
    /**
     * @return array<string, class-string<ParticleOutputTestCase>> particle => test class
     */
    public static function coverage(): array
    {
        $map = [];
        foreach (glob(__DIR__ . '/*OutputTest.php') ?: [] as $file) {
            $class = __NAMESPACE__ . '\\' . basename($file, '.php');
            if (!class_exists($class) || !is_subclass_of($class, ParticleOutputTestCase::class)) {
                continue;
            }
            foreach ($class::PARTICLES as $particle) {
                self::assertArrayNotHasKey($particle, $map, "{$particle} is listed by {$class} and " . ($map[$particle] ?? '') . '.');
                $map[$particle] = $class;
            }
        }

        return $map;
    }

    public function testEveryEngineParticleHasAnOutputTest(): void
    {
        $particles = array_map(static fn (string $file): string => basename($file, '.yaml'), glob(GENESIS_ROOT . '/engines/common/genesis-core/particles/*.yaml') ?: []);
        self::assertNotEmpty($particles);

        $missing = array_values(array_diff($particles, array_keys(self::coverage())));

        self::assertSame([], $missing, 'Engine particles without an output test (add a ParticleOutputTestCase subclass in tests/integration/Particles/Output listing them in PARTICLES).');
    }

    public function testOutputTestsOnlyListExistingParticles(): void
    {
        foreach (self::coverage() as $particle => $class) {
            self::assertFileExists(GENESIS_ROOT . "/engines/common/genesis-core/particles/{$particle}.yaml", "{$class} lists an unknown particle.");
        }
    }

    public function testEveryOutputTestClassCoversAParticle(): void
    {
        foreach (glob(__DIR__ . '/*OutputTest.php') ?: [] as $file) {
            $class = __NAMESPACE__ . '\\' . basename($file, '.php');
            self::assertTrue(is_subclass_of($class, ParticleOutputTestCase::class), "{$class} extends ParticleOutputTestCase.");
            self::assertNotEmpty($class::PARTICLES, "{$class} lists the particles it covers in PARTICLES.");
        }
    }
}
