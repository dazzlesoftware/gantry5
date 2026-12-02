<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Particles;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The particle blueprints of the administration (Admin\Particles): outline overrides, platform
 * dependencies, the groups of the settings page (theme particles marked), one particle and the
 * picker categories.
 */
final class ParticlesTest extends IntegrationTestCase
{
    private function particles(): Particles
    {
        $this->siteFile('theme/particles/themeonly.yaml', Yaml::dump(['name' => 'Theme Only', 'type' => 'particle', 'category' => 'Dynamic Content', 'form' => ['fields' => []]]));
        $this->siteFile('theme/blueprints/particles/otherplatform.yaml', Yaml::dump(['name' => 'Joomla Only', 'dependencies' => ['platform' => 'joomla'], 'form' => ['fields' => []]]));
        $this->siteFile('theme/blueprints/particles/untyped.yaml', Yaml::dump(['name' => 'Untyped', 'form' => ['fields' => []]]));
        $this->bootTheme();

        return new Particles($this->genesis);
    }

    public function testOverridesOfAnOutline(): void
    {
        $this->siteFile('theme/config/blog/particles/logo.yaml', "enabled: 1\n");
        $particles = $this->particles();

        self::assertFalse($particles->overrides(null));
        self::assertFalse($particles->overrides(''));
        self::assertTrue($particles->overrides('default'));
        self::assertTrue($particles->overrides('blog'), 'The outline has particle settings.');
        self::assertTrue($particles->overrides('blog', 'logo'));
        self::assertFalse($particles->overrides('blog', 'copyright'));
        self::assertFalse($particles->overrides('other'));
    }

    public function testParticlesOfOtherPlatformsAreLeftOut(): void
    {
        $all = $this->particles()->all();

        self::assertArrayHasKey('themeonly', $all);
        self::assertArrayNotHasKey('otherplatform', $all);
        self::assertArrayHasKey('logo', $all, 'Engine particles.');
    }

    public function testGroupsOfTheSettingsPage(): void
    {
        $groups = $this->particles()->group(['atom']);

        self::assertArrayNotHasKey('atom', $groups, 'Excluded types.');
        self::assertSame('theme', $groups['particle']['themeonly']['_genesis_source'] ?? null, 'Theme particles are marked.');
        self::assertArrayNotHasKey('_genesis_source', $groups['particle']['logo']);
        self::assertArrayHasKey('untyped', $groups['particle'], 'Particles without type are particles.');
        self::assertArrayHasKey('spacer', $groups['position'], 'Spacers and system particles are positions.');
        self::assertSame(['position', 'spacer', 'messages', 'content'], array_slice(array_keys($groups['position']), 0, 4), 'The default order.');
    }

    public function testOneParticle(): void
    {
        $particles = $this->particles();

        self::assertSame('untyped', $particles->get('untyped')['subtype'], 'Read from its file.');
        $particles->all();
        self::assertSame('Theme Only', $particles->get('themeonly')['name'], 'From the loaded particles.');

        $this->expectExceptionCode(404);
        $particles->get('missing');
    }

    public function testCategories(): void
    {
        $particles = $this->particles();

        self::assertSame(['label' => 'Dynamic Content', 'slug' => 'dynamic-content'], $particles->category('x', ['category' => ' Dynamic_Content ']));
        self::assertSame(['label' => 'General', 'slug' => 'general'], $particles->category('x', ['category' => 'unknown']));
        self::assertSame(['label' => 'General', 'slug' => 'general'], $particles->category('x'));
    }
}
