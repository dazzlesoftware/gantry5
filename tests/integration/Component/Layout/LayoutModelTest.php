<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Layout;

use Genesis\Component\Layout\Layout;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The layout model (Genesis\Component\Layout\Layout) without rendering: validation of
 * posted layouts, lookups, atoms kept in older layouts, inheritance from outlines that no
 * longer exist and loading without a layout file.
 */
final class LayoutModelTest extends IntegrationTestCase
{
    private const PRESET = "version: 3
preset:
  name: simple
layout:
  /main/: []
";

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
    }

    public function testCheckValidatesPostedLayouts(): void
    {
        $layout = new Layout('test', $this->items());
        $layout->check();

        $errors = [
            'Invalid layout element' => [['type' => 'section']],
            'Type missing' => [(object) ['subtype' => 'x']],
            'Subtype missing' => [(object) ['type' => 'section']],
            'Attributes missing' => [(object) ['type' => 'section', 'subtype' => 'main']],
            'Attributes not object' => [(object) ['type' => 'section', 'subtype' => 'main', 'attributes' => []]],
            'Children not array' => [(object) ['type' => 'section', 'subtype' => 'main', 'attributes' => new \stdClass(), 'children' => 'x']],
            'Type missing ' => [(object) ['type' => 'section', 'subtype' => 'main', 'attributes' => new \stdClass(), 'children' => [new \stdClass()]]],
        ];
        foreach ($errors as $message => $items) {
            try {
                $layout->check($items);
                self::fail("Expected: {$message}");
            } catch (\RuntimeException $e) {
                self::assertSame(trim($message), $e->getMessage());
            }
        }
    }

    public function testLookups(): void
    {
        $layout = new Layout('test', $this->items());

        self::assertContains('section', $layout->getLayoutTypes());
        self::assertTrue($layout->isLayoutType('grid'));
        self::assertFalse($layout->isLayoutType('particle'));
        self::assertSame(['section', 'grid', 'block', 'particle', 'position'], array_keys($layout->referencesByType()));
        self::assertSame(['main'], array_keys($layout->referencesByType('section')));
        self::assertSame([], $layout->referencesByType('offcanvas'));
        self::assertSame([], $layout->referencesByType('section', 'footer'));
        // Positions without a key are not listed.
        self::assertSame(['sidebar' => 'Sidebar'], $layout->positions());
        self::assertSame('main', $layout->getParentId('logo-1')->id);
        self::assertNull($layout->getParentId('missing'));
        self::assertSame('block-1', $layout->block('logo-1')->id);
        self::assertNull($layout->block('missing'));
        self::assertNull($layout->find('missing', false));
        self::assertSame('missing', $layout->find('missing')->id);
        // Positions are particles of the layout too.
        self::assertSame(['logo' => ['logo-1' => 'Logo'], 'position' => ['position-sidebar' => 'Sidebar', 'position-nokey' => 'No key']], $layout->particles());
        self::assertSame(['logo-1' => 'Logo', 'position-sidebar' => 'Sidebar', 'position-nokey' => 'No key'], $layout->particles(false));
        self::assertNull($layout->atoms());
        self::assertSame(3, $layout->export()['version']);
    }

    public function testUnnamedLayoutsCannotBeSaved(): void
    {
        $layout = new Layout('', $this->items());

        try {
            $layout->save();
            self::fail('Saved an unnamed layout.');
        } catch (\LogicException $e) {
            self::assertSame('Cannot save unnamed layout', $e->getMessage());
        }

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cannot save unnamed layout');
        $layout->saveIndex();
    }

    /**
     * Layouts of older versions kept the atoms in an "atoms" section: saving moves them to
     * the page settings of the outline.
     */
    public function testAtomsOfOlderLayoutsMoveToThePageSettings(): void
    {
        $items = $this->items();
        $items[] = $this->atomsSection();
        $layout = new Layout('older', $items);

        self::assertEquals([['title' => 'Analytics', 'type' => 'analytics', 'attributes' => (object) ['ua' => 'x']]], array_map(
            static fn (array $atom): array => ['title' => $atom['title'], 'type' => $atom['type'], 'attributes' => $atom['attributes']],
            $layout->atoms()
        ));

        $layout->save();

        $head = Yaml::parseFile($this->site . '/theme/config/older/page/head.yaml');
        self::assertSame([['title' => 'Analytics', 'type' => 'analytics', 'attributes' => ['ua' => 'x']]], $head['atoms']);
        self::assertSame(['main'], array_map(static fn (object $section) => $section->id, $layout->toArray()), 'No atoms section in the layout.');

        // Without cascading the page settings are not touched.
        $items = $this->items();
        $items[] = $this->atomsSection('Other');
        (new Layout('older', $items))->save(false);
        self::assertSame('Analytics', Yaml::parseFile($this->site . '/theme/config/older/page/head.yaml')['atoms'][0]['title']);
    }

    public function testCopySectionsCopiesAtoms(): void
    {
        $layout = new Layout('test', [...$this->items(), $this->atomsSection()]);
        $old = json_decode((string) json_encode([...$this->items(), $this->atomsSection('Old atom')]), false);

        self::assertSame([], $layout->copySections($old));
        self::assertSame('Old atom', $layout->find('atoms')->children[0]->children[0]->children[0]->title);
    }

    public function testInheritanceFromAMissingOutlineIsRemoved(): void
    {
        $items = $this->items();
        $items[0]->inherit = (object) ['outline' => 'deleted', 'include' => ['attributes', 'block', 'children']];
        $items[0]->children[0]->children[0]->children[0]->inherit = (object) ['outline' => 'deleted', 'particle' => 'logo-9', 'include' => ['attributes', 'block']];

        $layout = new Layout('child', $items);

        self::assertSame([], $layout->inherit());
        self::assertEquals(new \stdClass(), $layout->find('main')->inherit);
        self::assertSame([], $layout->find('main')->children, 'Inherited children are gone with the outline.');
    }

    public function testInheritanceOfAParticleMissingFromTheOutline(): void
    {
        (new Layout('source', $this->items()))->save()->saveIndex();

        $items = $this->items();
        $logo = $items[0]->children[0]->children[0]->children[0];
        $logo->inherit = (object) ['outline' => 'source', 'particle' => 'logo-9', 'include' => ['attributes', 'block']];
        $layout = new Layout('child', $items);

        self::assertSame([], $layout->inherit(), 'Nothing to inherit: the inheritance is removed.');
        self::assertEquals(new \stdClass(), $layout->find('logo-1')->attributes);
        self::assertEquals((object) ['size' => 50], $layout->block('logo-1')->attributes, 'The block keeps its own attributes.');
    }

    public function testFixedBlocksKeepTheirColumns(): void
    {
        $items = $this->items();
        $blocks = $items[0]->children[0]->children;
        $blocks[0]->attributes->columns = ['md' => 4];
        $blocks[0]->attributes->fixed = 1;
        $blocks[1]->attributes->columns = ['md' => 4];
        $third = clone $blocks[1];
        $third->id = 'block-3';
        $third->attributes = (object) ['size' => 50, 'columns' => ['md' => 2]];
        $third->children = [];
        $items[0]->children[0]->children[] = $third;

        (new Layout('test', $items))->prepareColumns();

        self::assertSame(['md' => 4], $blocks[0]->attributes->columns);
        self::assertSame(['md' => 5], $blocks[1]->attributes->columns);
        self::assertSame(['md' => 3], $third->attributes->columns);
    }

    public function testIndexWithoutSaving(): void
    {
        $this->siteFile('theme/layouts/simple.yaml', self::PRESET);
        $this->siteFile('theme/config/indexed/index.yaml', Yaml::dump(['name' => 'indexed', 'preset' => ['name' => 'simple'], 'timestamp' => 0, 'version' => 0]));

        $index = Layout::loadIndex('indexed');

        self::assertSame('simple', $index['preset']['name']);
        self::assertSame(Layout::VERSION, $index['version']);
        self::assertFileDoesNotExist($this->site . '/theme/config/indexed/layout.yaml');
        self::assertSame(0, Yaml::parseFile($this->site . '/theme/config/indexed/index.yaml')['version'], 'The index file is not updated.');
    }

    public function testLoadingWithoutALayoutFile(): void
    {
        try {
            Layout::load('');
            self::fail('Loaded a layout without a name.');
        } catch (\BadMethodCallException $e) {
            self::assertSame('Layout needs to have a name', $e->getMessage());
        }

        // A preset that does not exist: an empty layout.
        $layout = Layout::load('nothing', 'no-such-preset');
        self::assertFalse($layout->exists());
        self::assertSame([], $layout->toArray());

        // The preset of the outline index.
        $this->siteFile('theme/layouts/simple.yaml', self::PRESET);
        $this->siteFile('theme/config/indexed/index.yaml', Yaml::dump(['name' => 'indexed', 'preset' => ['name' => 'simple'], 'timestamp' => 0, 'version' => 0]));
        $layout = Layout::load('indexed', 'other');
        self::assertTrue($layout->exists());
        self::assertSame('simple', $layout->preset['name']);
    }

    public function testPresetsListOnlyLayoutFiles(): void
    {
        $this->siteFile('theme/layouts/simple.yaml', self::PRESET);
        $this->siteFile('theme/layouts/_system.yaml', self::PRESET);
        $this->siteFile('theme/layouts/readme.txt', 'Not a layout');
        $this->siteFile('theme/layouts/.hidden.yaml', 'x: 1');
        mkdir($this->site . '/theme/layouts/folder.yaml');

        self::assertSame(['user' => ['simple' => 'Simple'], 'system' => ['_system' => 'System']], Layout::presets());
    }

    /**
     * @return list<\stdClass>
     */
    private function items(): array
    {
        return json_decode((string) json_encode([[
            'id' => 'main',
            'type' => 'section',
            'subtype' => 'main',
            'title' => 'Main',
            'attributes' => ['class' => ''],
            'children' => [[
                'id' => 'grid-1',
                'type' => 'grid',
                'subtype' => 'grid',
                'attributes' => new \stdClass(),
                'children' => [
                    ['id' => 'block-1', 'type' => 'block', 'subtype' => 'block', 'title' => 'Block', 'attributes' => ['size' => 50], 'children' => [
                        ['id' => 'logo-1', 'type' => 'particle', 'subtype' => 'logo', 'title' => 'Logo', 'attributes' => ['enabled' => 1]],
                    ]],
                    ['id' => 'block-2', 'type' => 'block', 'subtype' => 'block', 'title' => 'Block', 'attributes' => ['size' => 50], 'children' => [
                        ['id' => 'position-sidebar', 'type' => 'position', 'subtype' => 'position', 'title' => 'Sidebar', 'attributes' => ['key' => 'sidebar']],
                        ['id' => 'position-nokey', 'type' => 'position', 'subtype' => 'position', 'title' => 'No key', 'attributes' => new \stdClass()],
                    ]],
                ],
            ]],
        ]]), false);
    }

    private function atomsSection(string $title = 'Analytics'): \stdClass
    {
        return json_decode((string) json_encode([
            'id' => 'atoms',
            'type' => 'atoms',
            'subtype' => 'atoms',
            'title' => 'Atoms',
            'attributes' => new \stdClass(),
            'children' => [[
                'id' => 'grid-9',
                'type' => 'grid',
                'subtype' => 'grid',
                'attributes' => new \stdClass(),
                'children' => [
                    ['id' => 'block-9', 'type' => 'block', 'subtype' => 'block', 'attributes' => new \stdClass(), 'children' => [
                        ['id' => 'analytics-1', 'type' => 'atom', 'subtype' => 'analytics', 'title' => $title, 'attributes' => ['ua' => 'x']],
                    ]],
                    ['id' => 'block-10', 'type' => 'block', 'subtype' => 'block', 'attributes' => new \stdClass(), 'children' => []],
                ],
            ]],
        ]), false);
    }
}
