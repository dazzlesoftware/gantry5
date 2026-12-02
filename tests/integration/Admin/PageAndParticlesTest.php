<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Page;
use Genesis\Admin\Particles;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The blueprints of the page settings (Admin\Page, $genesis['page']) and of the particles
 * (Admin\Particles, $genesis['particles']) as the administration reads them: one blueprint,
 * before and after all of them are loaded, and whether an outline overrides the particle
 * defaults (the settings page and the navigation offer the particle settings of an outline
 * only then).
 */
final class PageAndParticlesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->siteFile('theme/blueprints/page/sitelinks.yaml', Yaml::dump(['name' => 'Site Links', 'type' => 'global', 'form' => ['fields' => [
            'title' => ['type' => 'input.text', 'label' => 'Title'],
        ]]], 10));
        $this->bootTheme();
    }

    public function testOnePageSettingsBlueprint(): void
    {
        $page = new Page($this->genesis);

        // Before the blueprints are loaded: read from its file.
        self::assertSame('Site Links', $page->get('sitelinks')['name']);

        // After: from the loaded blueprints (the engine's and the theme's).
        $all = $page->all();
        self::assertArrayHasKey('head', $all);
        self::assertSame($all['sitelinks'], $page->get('sitelinks'));
        self::assertSame($all['head'], $page->get('head'));

        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Settings not found.');
        (new Page($this->genesis))->get('missing');
    }

    public function testThePageSettingsAreGroupedInTheDefaultOrder(): void
    {
        $groups = (new Page($this->genesis))->group();

        self::assertSame('global', array_key_first($groups));
        $names = array_keys($groups['global']);
        self::assertSame(['head', 'assets', 'body'], array_slice($names, 0, 3), 'Head, assets, body and generics first.');
        $others = array_slice($names, 3);
        self::assertContains('sitelinks', $others, 'Then the other blueprints by name.');
        $sorted = $others;
        sort($sorted);
        self::assertSame($sorted, $others);
    }

    public function testOneParticleBlueprint(): void
    {
        $particles = new Particles($this->genesis);

        self::assertSame('Copyright', $particles->get('copyright')['name']);
        $all = $particles->all();
        self::assertSame($all['logo'], $particles->get('logo'));

        $this->expectExceptionCode(404);
        $particles->get('missing');
    }

    public function testWhetherAnOutlineOverridesTheParticleDefaults(): void
    {
        $this->siteFile('theme/config/blog/particles/copyright.yaml', Yaml::dump(['owner' => 'Blog']));
        $this->siteFile('theme/config/shop/index.yaml', "name: shop\n");
        $particles = new Particles($this->genesis);

        self::assertFalse($particles->overrides(null));
        self::assertFalse($particles->overrides(''));
        self::assertTrue($particles->overrides('default'), 'The base outline has the defaults.');
        self::assertTrue($particles->overrides('blog'));
        self::assertTrue($particles->overrides('blog', 'copyright'));
        self::assertFalse($particles->overrides('blog', 'logo'));
        self::assertFalse($particles->overrides('shop'));
        self::assertFalse($particles->overrides('shop', 'copyright'));
    }
}
