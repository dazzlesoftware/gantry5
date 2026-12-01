<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Outline;

use Genesis\Component\Layout\Layout;
use Genesis\Component\Outline\OutlineCollection;
use Genesis\Framework\Atoms;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Joomla outlines are template style ids ("46"). Outline collections keep
 * them as array keys, where PHP turns them into integers, and passing them on
 * failed with "Layout::index(): Argument #1 ($name) must be of type string, int given".
 *
 * Outline 47 inherits its sections from outline 46, like an outline
 * duplicated with inheritance in the layout manager.
 */
final class NumericOutlineIdsTest extends IntegrationTestCase
{
    private OutlineCollection $outlines;

    protected function setUp(): void
    {
        parent::setUp();

        // The theme's layout presets (system outlines such as _body_only use them).
        foreach (glob(GENESIS_ROOT . '/themes/nectarion/common/layouts/*.yaml') ?: [] as $file) {
            copy($file, $this->site . '/theme/layouts/' . basename($file));
        }

        $preset = (string) file_get_contents(GENESIS_ROOT . '/themes/nectarion/common/layouts/default.yaml');
        foreach (['default', '46'] as $outline) {
            $this->siteFile("theme/config/{$outline}/layout.yaml", $preset);
        }

        Layout::load('default')->save()->saveIndex();
        Layout::load('46')->save()->saveIndex();

        // Outline 47: a copy of 46 that inherits everything from it.
        $inheriting = Layout::load('46')->inheritAll();
        $inheriting->name = '47';
        $inheriting->save()->saveIndex();

        $this->outlines = (new OutlineCollection($this->genesis))->load();
    }

    public function testNumericOutlinesAreIntegerKeys(): void
    {
        self::assertContains(46, array_keys($this->outlines->toArray()));
        self::assertContains(47, array_keys($this->outlines->toArray()));
    }

    public function testLookupsAcrossOutlinesAcceptNumericIds(): void
    {
        $particle = $this->firstParticleType('46');
        $section = $this->firstSectionId('46');

        // Each of these walks every outline by its (integer) key.
        self::assertArrayHasKey(47, $this->outlines->getInheritingOutlines('46'), 'Outline 47 inherits from 46.');
        self::assertArrayHasKey(46, $this->outlines->getInheritedOutlines('47'));
        self::assertArrayHasKey(46, $this->outlines->getOutlinesWithSection($section));
        self::assertArrayHasKey(46, $this->outlines->getOutlinesWithParticle($particle));
        self::assertNotEmpty($this->outlines->getAllParticleInstances($particle));
        self::assertIsArray($this->outlines->getOutlinesWithAtom('analytics'));
        self::assertIsArray($this->outlines->getInheritingOutlinesWithAtom('46'));
        self::assertIsArray($this->outlines->positions());
    }

    public function testLayoutsAndAtomsLoadByIntegerId(): void
    {
        self::assertSame('46', $this->outlines->layout(46)->name);
        self::assertSame('46', Layout::index(46)['name']);
        self::assertSame('46', Layout::instance(46)->name);
        self::assertIsArray($this->outlines->layoutPreset(46));
        self::assertInstanceOf(Atoms::class, Atoms::instance(46));
    }

    private function firstParticleType(string $outline): string
    {
        foreach (Layout::index($outline)['particles'] ?? [] as $type => $instances) {
            if ($instances) {
                return (string) $type;
            }
        }
        self::fail("Outline {$outline} has no particles.");
    }

    private function firstSectionId(string $outline): string
    {
        $sections = Layout::index($outline)['sections'] ?? [];
        self::assertNotEmpty($sections, "Outline {$outline} has no sections.");

        return (string) array_key_first($sections);
    }
}
