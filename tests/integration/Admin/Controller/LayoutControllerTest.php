<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Events\LayoutEvent;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The layout manager (Admin\Controller\Html\Configurations\Layout) driven through the admin
 * router ("configurations/<outline>/layout/..."): the editor page, loading and switching
 * presets (particles kept), the particle and section settings modals, validating the
 * settings of every layout item type, and saving the layout of an outline and of the
 * outlines inheriting from it. A real theme (nectarion, read-only) gives the presets.
 */
final class LayoutControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';
        $this->nextRequest('default', 'nectarion');
    }

    public function testTheEditorShowsTheLayoutAndTheParticlePicker(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/layout')->getContent();
        $xpath = $this->xpath($html);

        // The layout manager gets the layout as JSON and the preset.
        $root = $xpath->query('//*[@data-lm-root]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $root, 'The layout manager root.');
        $layout = json_decode($root->getAttribute('data-lm-root'), true);
        self::assertIsArray($layout);
        self::assertNotEmpty($this->ids($layout, 'section'), 'The layout has sections.');
        self::assertStringContainsString('configurations/default/layout/switch', $html, 'The preset switcher URL.');

        // Particle picker: positions, spacer, system particles and the particles by category.
        foreach (['position', 'spacer', 'messages', 'content', 'logo', 'copyright', 'menu'] as $particle) {
            self::assertGreaterThan(0, $xpath->query("//*[@data-lm-blocktype and @data-lm-subtype='{$particle}']")->length, "Picker offers {$particle}.");
        }
    }

    /**
     * Regression: "layout/create/<preset>" loaded the preset as the outline "presets/<preset>" and failed.
     */
    public function testCreateShowsAPresetAndNeedsOne(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/layout/create/home')->getContent();
        self::assertStringContainsString('data-lm-root', $html);
        self::assertStringContainsString('logo-8575', $html, 'The layout of the home preset.');
        self::assertDirectoryDoesNotExist($this->config . '/home', 'Showing a preset creates no outline.');

        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(404, 'GET', 'configurations/default/layout/create', [], 'html', 'Not Implemented');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(404, 'GET', 'configurations/default/layout/create/missing', [], 'html', "Preset 'missing' not found");
    }

    public function testTheSwitcherListsThePresets(): void
    {
        $json = $this->adminJson('GET', 'configurations/default/layout/switch');

        self::assertTrue($json['success']);
        foreach (['home', 'default', '3_column', 'coming_soon'] as $preset) {
            self::assertStringContainsString("configurations/default/layout/preset/{$preset}&", $json['html'], "Preset {$preset} is listed.");
        }
    }

    public function testLoadingAPresetReturnsItsLayout(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/layout/preset/home');

        self::assertTrue($json['success']);
        self::assertSame('Home', $json['title']);
        self::assertSame('home', json_decode($json['preset'], true)['name']);
        $layout = json_decode($json['data'], true);
        self::assertContains('logo', $this->subtypes($layout));
        self::assertSame([], $json['deleted']);
        self::assertNull($json['message']);
    }

    public function testLoadingAPresetKeepsTheParticlesOfTheCurrentLayout(): void
    {
        $current = json_decode($this->adminJson('POST', 'configurations/default/layout/preset/home')['data'], true);
        // A section the other preset does not have is lost with its particles, and reported.
        $current[] = $this->section('only-here', [$this->particle('copyright-9999', 'copyright', 'Lost Copyright')]);

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/default/layout/preset/default', ['layout' => json_encode($current)]);

        self::assertTrue($json['success']);
        self::assertSame('Default', $json['title']);
        self::assertSame('Only-here', $json['deleted']['only-here'] ?? null, 'The missing section is reported.');
        self::assertStringContainsString('Only-here', (string) $json['message']);
        self::assertStringNotContainsString('copyright-9999', $json['data']);
        // Particles of sections both presets have are kept.
        $layout = json_decode($json['data'], true);
        self::assertContains('logo', $this->subtypes($layout));
    }

    public function testUnknownPresetsAndHtmlRequestsAreRejected(): void
    {
        $this->assertAdminError(404, 'POST', 'configurations/default/layout/preset/missing', [], 'json', "Preset 'missing' not found");
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(405, 'POST', 'configurations/default/layout/preset/home', [], 'html');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(404, 'GET', 'configurations/default/layout/switch/home', [], 'html');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(405, 'POST', 'configurations/default/layout/particles/logo/validate', [], 'html');
    }

    public function testSwitchingTheBaseOutlineLayoutInheritsNothing(): void
    {
        $json = $this->adminJson('GET', 'configurations/default/layout/switch/3_column');

        self::assertTrue($json['success']);
        self::assertSame('3 Column', $json['title']);
        self::assertSame([], $json['deleted']);
        self::assertStringNotContainsString('"outline"', $json['data'], 'Nothing is inherited in the base outline.');
    }

    public function testSwitchingAnOutlineToAPresetCanInheritEverything(): void
    {
        $this->createOutline('Blog');

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/blog/layout/switch/default', ['inherit' => '1']);
        $layout = json_decode($json['data'], true);
        $inherited = array_filter($this->items($layout), static fn ($item) => ($item['inherit']['outline'] ?? null) === 'default');
        self::assertNotEmpty($inherited, 'The sections inherit from the base outline.');

        // Regression: an unknown outline threw "Preset not found" instead of falling back to the base outline.
        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/blog/layout/switch/missing');
        self::assertTrue($json['success']);
        self::assertNotEmpty($this->items(json_decode($json['data'], true)));
    }

    public function testSwitchingKeepsTheParticlesOfTheCurrentLayout(): void
    {
        $current = json_decode($this->adminJson('POST', 'configurations/default/layout/preset/home')['data'], true);

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/default/layout/switch/3_column', ['layout' => json_encode($current)]);

        self::assertTrue($json['success']);
        $layout = json_decode($json['data'], true);
        self::assertContains('logo', $this->subtypes($layout), 'The logo of the header section is kept.');
        self::assertIsArray($json['deleted']);
        if ($json['deleted']) {
            self::assertStringContainsString('particles', strtolower((string) $json['message']));
        }
    }

    public function testSaveWritesTheLayoutAndItsIndexAndFiresTheEvent(): void
    {
        $preset = $this->adminJson('POST', 'configurations/default/layout/preset/home');
        $layout = json_decode($preset['data'], true);
        $layout[] = $this->section('saved-section', [$this->particle('copyright-1234', 'copyright', 'My Copyright', ['owner' => 'Saved Owner'])]);

        $this->nextRequest('default', 'nectarion');
        $events = [];
        $this->genesis['events']->addListener('admin.layout.save', static function (LayoutEvent $event) use (&$events) {
            $events[] = $event;
        });
        $response = $this->adminRequest('POST', 'configurations/default/layout', ['layout' => json_encode($layout), 'preset' => $preset['preset']], 'json');

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $events, 'admin.layout.save is fired once.');
        self::assertSame('default', $events[0]->layout->name);

        $saved = Yaml::parseFile("{$this->config}/default/layout.yaml");
        self::assertSame(3, $saved['version']);
        self::assertSame('home', $saved['preset']['name']);
        $yaml = Yaml::dump($saved, 20);
        self::assertStringContainsString('copyright-1234', $yaml);
        self::assertSame('Saved Owner', $saved['content']['copyright-1234']['attributes']['owner'] ?? null, 'Particle settings are saved.');
        self::assertSame('My Copyright', $saved['content']['copyright-1234']['title'] ?? null);
        // A block posted with a width in percent only also gets its Bootstrap span (Format 3).
        self::assertSame(['size' => 100, 'columns' => ['xs' => 12]], $saved['content']['copyright-1234']['block'] ?? null, 'The block settings are saved.');

        $index = Yaml::parseFile("{$this->config}/default/index.yaml");
        self::assertSame('home', $index['preset']['name']);
        self::assertArrayHasKey('copyright', $index['particles'] ?? [], 'The index lists the particles of the layout.');

        // The next request loads the saved layout.
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('GET', 'configurations/default/layout')->getContent();
        self::assertStringContainsString('copyright-1234', $html);
    }

    public function testSaveNeedsTheLayoutStructure(): void
    {
        $this->assertAdminError(400, 'POST', 'configurations/default/layout', ['preset' => '{}'], 'json', 'Structure missing');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(400, 'POST', 'configurations/default/layout', ['layout' => '{not json'], 'json', 'Structure missing');
        self::assertFileDoesNotExist("{$this->config}/default/layout.yaml");
    }

    /**
     * Saving the base outline updates the sections and particles the other outlines inherit.
     */
    public function testSaveUpdatesInheritingOutlines(): void
    {
        $preset = $this->adminJson('POST', 'configurations/default/layout/preset/home');
        $this->nextRequest('default', 'nectarion');
        $layout = json_decode($preset['data'], true);
        $this->adminRequest('POST', 'configurations/default/layout', ['layout' => json_encode($layout), 'preset' => $preset['preset']], 'json');

        // "blog" inherits everything from the base outline.
        $this->createOutline('Blog');
        $this->nextRequest('default', 'nectarion');
        $switched = $this->adminJson('POST', 'configurations/blog/layout/switch/default', ['inherit' => '1']);
        $this->nextRequest('default', 'nectarion');
        $this->adminRequest('POST', 'configurations/blog/layout', ['layout' => $switched['data'], 'preset' => $switched['preset']], 'json');
        self::assertStringContainsString('outline: default', (string) file_get_contents("{$this->config}/blog/layout.yaml"));

        // The base outline changes the logo: the inheriting outline is saved again.
        $this->nextRequest('default', 'nectarion');
        $before = filemtime("{$this->config}/blog/layout.yaml");
        touch("{$this->config}/blog/layout.yaml", $before - 10);
        $this->adminRequest('POST', 'configurations/default/layout', ['layout' => json_encode($layout), 'preset' => $preset['preset']], 'json');
        clearstatcache();
        self::assertGreaterThan($before - 10, filemtime("{$this->config}/blog/layout.yaml"), 'The inheriting outline was saved.');
        self::assertStringContainsString('outline: default', (string) file_get_contents("{$this->config}/blog/layout.yaml"));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function layoutItemTypes(): array
    {
        return [
            'section' => ['section'],
            'container' => ['container'],
            'offcanvas' => ['offcanvas'],
            'wrapper' => ['wrapper'],
            'grid' => ['grid'],
            'spacer' => ['spacer'],
            'system particle' => ['messages'],
            'position' => ['position'],
            'particle' => ['copyright'],
        ];
    }

    /**
     * @dataProvider layoutItemTypes
     */
    public function testValidateReturnsTheItemOfEveryType(string $particle): void
    {
        $json = $this->adminJson('POST', "configurations/default/layout/particles/{$particle}/validate", [
            'particles' => [$particle => ['class' => 'my-class']],
            'title' => 'My Title',
            'block' => ['size' => '50', 'class' => '', 'variations' => 'box1'],
        ]);

        self::assertTrue($json['success']);
        $data = $json['data'];
        self::assertSame('my-class', $data['options']['class']);
        self::assertSame(['size' => '50', 'variations' => 'box1'], $data['block'], 'Empty block values are dropped.');
        if (in_array($particle, ['section', 'container', 'offcanvas', 'wrapper', 'grid'], true)) {
            self::assertSame($particle, $data['type']);
            self::assertArrayNotHasKey('title', $data, 'Layout sections have no title here.');
            self::assertArrayNotHasKey('enabled', $data['options']);
        } else {
            self::assertSame(in_array($particle, ['spacer', 'position'], true) ? $particle : 'particle', $data['type']);
            self::assertSame('My Title', $data['title']);
            self::assertSame(1, $data['options']['enabled'], 'Particles are enabled by default.');
            if ($data['type'] !== $particle) {
                self::assertSame($particle, $data['subtype']);
            }
        }
    }

    public function testValidateKeepsInheritanceAndClonesChildren(): void
    {
        // Inherit a particle: only the included parts are kept (no block when none was sent).
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/copyright/validate', [
            'particles' => ['copyright' => ['owner' => 'X']],
            'inherit' => ['outline' => 'default', 'include' => 'attributes,block', 'particle' => 'copyright-1', 'mode' => 'inherit'],
        ]);
        self::assertSame(['outline' => 'default', 'include' => ['attributes'], 'particle' => 'copyright-1'], $json['data']['inherit']);

        // Clone mode: no inheritance; the children of the section are sent.
        $this->nextRequest('default', 'nectarion');
        $layout = \Genesis\Component\Layout\Layout::instance('default');
        $section = $this->ids(json_decode($layout->prepareColumns()->toJson(), true), 'section')[0];
        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/section/validate', [
            'inherit' => ['outline' => 'default', 'include' => 'children', 'section' => $section, 'mode' => 'clone'],
        ]);
        self::assertArrayNotHasKey('inherit', $json['data']);
        self::assertArrayHasKey('children', $json['data']);
    }

    public function testValidateInheritsTheChildrenOfASection(): void
    {
        $section = $this->firstId('section');

        // Inherit mode: the inheritance and the children of the inherited section.
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/section/validate', [
            'inherit' => ['outline' => 'default', 'include' => 'attributes,children', 'section' => $section, 'mode' => 'inherit'],
        ]);
        self::assertSame(['outline' => 'default', 'include' => ['attributes', 'children'], 'section' => $section], $json['data']['inherit']);
        self::assertNotEmpty($json['data']['children']);

        // A section that does not exist: no children.
        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/section/validate', [
            'inherit' => ['outline' => '', 'include' => 'children', 'section' => 'missing-1234', 'mode' => 'clone'],
        ]);
        self::assertSame([], $json['data']['children']);
    }

    public function testValidateNeedsAParticleType(): void
    {
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Layout($this->genesis);
        $controller->setParams(['ajax' => true, 'outline' => 'default']);
        unset($this->genesis['request']);
        $this->genesis['request'] = new \Genesis\Tests\Integration\Support\AdminRequest('POST');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(400);
        $controller->validate('');
    }

    public function testParticleSettingsModal(): void
    {
        $id = $this->firstId('logo');
        $html = $this->adminRequest('POST', "configurations/default/layout/particle/{$id}", [
            'subtype' => 'logo',
            'title' => 'My <Logo>',
            'options' => ['class' => 'my-logo'],
        ])->getContent();

        $xpath = $this->xpath($html);
        self::assertGreaterThan(0, $xpath->query("//*[contains(@name, 'particles[logo]')]")->length, 'The logo settings form.');
        self::assertStringContainsString('configurations/default/layout/particles/logo/validate', $html);
        self::assertStringNotContainsString('My <Logo>', $html, 'The title is escaped.');
        self::assertStringContainsString('my-logo', $html);
        self::assertGreaterThan(0, $xpath->query("//*[contains(@name, 'block[')]")->length, 'Particles have block settings.');
    }

    public function testSectionSettingsModalOfTheBaseOutline(): void
    {
        $id = $this->firstId('section');
        $html = $this->adminRequest('POST', "configurations/default/layout/section/{$id}", ['title' => 'Header'])->getContent();

        $xpath = $this->xpath($html);
        self::assertGreaterThan(0, $xpath->query("//*[contains(@name, 'particles[section]')]")->length, 'The section settings form.');
        self::assertSame(0, $xpath->query("//*[contains(@name, 'block[')]")->length, 'Sections without a block have no block settings.');
    }

    public function testInheritanceOptionsOfAnOutlineParticle(): void
    {
        $preset = $this->adminJson('POST', 'configurations/default/layout/preset/home');
        $this->nextRequest('default', 'nectarion');
        $this->adminRequest('POST', 'configurations/default/layout', ['layout' => $preset['data'], 'preset' => $preset['preset']], 'json');
        $this->createOutline('Blog');

        $this->nextRequest('default', 'nectarion');
        $id = $this->firstId('logo', 'blog');
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', "configurations/blog/layout/particle/{$id}", ['subtype' => 'logo'])->getContent();

        self::assertStringContainsString('inherit[outline]', $html, 'The particle can inherit from the base outline.');
    }

    public function testTheModalOfANewItem(): void
    {
        // A particle just dropped into the layout manager is not in the saved layout yet.
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/logo-0000', ['subtype' => 'logo', 'title' => 'New Logo'])->getContent();

        $xpath = $this->xpath($html);
        self::assertGreaterThan(0, $xpath->query("//*[contains(@name, 'particles[logo]')]")->length, 'The logo settings form.');
        self::assertStringContainsString('New Logo', $html);
    }

    public function testTheParticleModalShowsThePostedBlockSettings(): void
    {
        $id = $this->firstId('logo');
        $html = $this->adminRequest('POST', "configurations/default/layout/particle/{$id}", [
            'subtype' => 'logo',
            'block' => ['class' => 'posted-block-class'],
        ])->getContent();

        self::assertStringContainsString('posted-block-class', $html);
    }

    public function testSectionSettingsModalWithABlock(): void
    {
        $id = $this->firstId('section');
        $html = $this->adminRequest('POST', "configurations/default/layout/section/{$id}", ['title' => 'Header', 'block' => ['size' => '50']])->getContent();

        $xpath = $this->xpath($html);
        self::assertGreaterThan(0, $xpath->query("//*[contains(@name, 'block[')]")->length, 'Sections in a block have block settings.');
    }

    /**
     * The inheritance tab of the settings modals: what the item can inherit, or why it cannot.
     */
    public function testTheInheritanceTabOfTheSettingsModals(): void
    {
        $preset = $this->adminJson('POST', 'configurations/default/layout/preset/home');
        $this->nextRequest('default', 'nectarion');
        $this->adminRequest('POST', 'configurations/default/layout', ['layout' => $preset['data'], 'preset' => $preset['preset']], 'json');

        // "blog" inherits everything from the base outline.
        $this->createOutline('Blog');
        $this->nextRequest('default', 'nectarion');
        $switched = $this->adminJson('POST', 'configurations/blog/layout/switch/default', ['inherit' => '1']);
        $this->nextRequest('default', 'nectarion');
        $this->adminRequest('POST', 'configurations/blog/layout', ['layout' => $switched['data'], 'preset' => $switched['preset']], 'json');

        // The base outline: its section is inherited by "blog".
        $this->nextRequest('default', 'nectarion');
        $section = $this->firstId('section');
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', "configurations/default/layout/section/{$section}", ['title' => 'Header'])->getContent();
        self::assertStringContainsString('This section has been inherited by the following Outlines:', $html);
        self::assertStringContainsString('<li>Blog</li>', $html);

        // "shop" has the sections of the base outline (another preset): a section without block
        // can inherit them, without the block option.
        $this->createOutline('Shop');
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', "configurations/shop/layout/section/{$section}", ['title' => 'Header'])->getContent();
        self::assertStringContainsString('inherit[outline]', $html);
        self::assertStringNotContainsString('inherit[include][block]', $html);
        self::assertStringNotContainsString('value="block"', $html);

        // "soon" has a particle that no other outline has: nothing to inherit.
        $this->createOutline('Soon', 'coming_soon');
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', 'configurations/soon/layout/particle/simplecounter-7630', ['subtype' => 'simplecounter'])->getContent();
        self::assertStringContainsString('This item does not exist in any other Outline and cannot be inherited because of that.', $html);
        self::assertStringNotContainsString('inherit[outline]', $html);
    }

    public function testValidateWithInheritedChildren(): void
    {
        $layout = \Genesis\Component\Layout\Layout::instance('default');
        $section = $this->ids(json_decode($layout->prepareColumns()->toJson(), true), 'section')[0];
        $this->nextRequest('default', 'nectarion');

        // Inherit mode: the children of the section the outline inherits are sent with the item.
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/section/validate', [
            'block' => ['class' => 'x'],
            'inherit' => ['outline' => 'default', 'include' => 'attributes,block,children', 'section' => $section, 'mode' => 'inherit'],
        ]);
        self::assertSame(['outline' => 'default', 'include' => ['attributes', 'block', 'children'], 'section' => $section], $json['data']['inherit']);
        self::assertNotEmpty($json['data']['children']);
    }

    public function testAtomsHaveNoLayoutModal(): void
    {
        self::assertSame('', $this->adminRequest('POST', 'configurations/default/layout/atom/analytics-1')->getContent());
    }

    // ---------------------------------------------------------------------------------

    private function createOutline(string $title, string $preset = 'home'): void
    {
        $this->nextRequest('default', 'nectarion');
        $this->adminJson('POST', 'configurations/create/new', ['title' => $title, 'preset' => $preset]);
    }

    private function firstId(string $typeOrSubtype, string $outline = 'default'): string
    {
        $layout = json_decode(\Genesis\Component\Layout\Layout::instance($outline)->prepareColumns()->toJson(), true);
        foreach ($this->items($layout) as $item) {
            if (($item['type'] ?? null) === $typeOrSubtype || ($item['subtype'] ?? null) === $typeOrSubtype) {
                return $item['id'];
            }
        }

        self::fail("No {$typeOrSubtype} in the layout of {$outline}.");
    }

    /**
     * @return list<array<string, mixed>> every item of the layout tree
     */
    private function items(array $items): array
    {
        $list = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $list[] = $item;
            $list = array_merge($list, $this->items($item['children'] ?? []));
        }

        return $list;
    }

    /**
     * @return list<string>
     */
    private function ids(array $layout, string $type): array
    {
        return array_values(array_map(static fn ($item) => $item['id'], array_filter($this->items($layout), static fn ($item) => ($item['type'] ?? null) === $type)));
    }

    /**
     * @return list<string>
     */
    private function subtypes(array $layout): array
    {
        return array_values(array_filter(array_map(static fn ($item) => $item['subtype'] ?? null, $this->items($layout))));
    }

    private function section(string $id, array $particles): array
    {
        return ['id' => $id, 'type' => 'section', 'subtype' => 'section', 'title' => ucfirst($id), 'attributes' => new \stdClass(), 'children' => [
            ['id' => "grid-{$id}", 'type' => 'grid', 'subtype' => false, 'attributes' => new \stdClass(), 'children' => array_map(
                static fn ($particle) => ['id' => "block-{$particle['id']}", 'type' => 'block', 'subtype' => false, 'attributes' => ['size' => 100], 'children' => [$particle]],
                $particles
            )],
        ]];
    }

    private function particle(string $id, string $subtype, string $title, array $attributes = []): array
    {
        return ['id' => $id, 'type' => 'particle', 'subtype' => $subtype, 'title' => $title, 'attributes' => $attributes + ['enabled' => 1]];
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
