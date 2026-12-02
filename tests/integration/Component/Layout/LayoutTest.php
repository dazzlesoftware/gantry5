<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Layout;

use Genesis\Component\Layout\Layout;
use Genesis\Component\Layout\LayoutReader;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The layout model (Genesis\Component\Layout\Layout): references and lookups, presets,
 * saving (atoms move into the outline configuration), indexes, inheritance between
 * outlines, section copies, column balancing and structure checks.
 */
final class LayoutTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
        Layout::reset();
    }

    protected function tearDown(): void
    {
        Layout::reset();
        parent::tearDown();
    }

    /**
     * Presets are the YAML files of genesis-layouts://; "_" names are system presets.
     */
    public function testPresets(): void
    {
        $this->siteFile('theme/layouts/my_preset.yaml', Yaml::dump(LayoutReader::store(['name' => 'my_preset'], [])));
        $this->siteFile('theme/layouts/_system_only.yaml', Yaml::dump(LayoutReader::store(['name' => '_system_only'], [])));
        $this->siteFile('theme/layouts/.hidden.yaml', 'version: 3');
        $this->siteFile('theme/layouts/notes.txt', 'not a preset');

        $presets = Layout::presets();
        self::assertSame('My Preset', $presets['user']['my_preset'] ?? null);
        self::assertSame('System Only', $presets['system']['_system_only'] ?? null);
        self::assertArrayNotHasKey('.hidden', $presets['user'] + $presets['system']);
        self::assertArrayNotHasKey('notes', $presets['user'] + $presets['system']);

        $preset = Layout::preset('my_preset');
        self::assertSame('my_preset', $preset['preset']['name']);
        $this->expectExceptionObject(new \RuntimeException("Preset 'nope' not found", 404));
        Layout::preset('nope');
    }

    /**
     * Lookups: references by type, positions, sections, particles, blocks and parents.
     */
    public function testReferencesAndLookups(): void
    {
        $layout = new Layout('test', $this->items([
            $this->section('header', [
                $this->grid('grid-1', [
                    $this->block('block-1', [$this->particle('logo-1', 'logo', 'Logo')]),
                    $this->block('block-2', [
                        ['id' => 'position-1', 'type' => 'position', 'subtype' => 'position', 'title' => 'Header Position', 'attributes' => ['key' => 'header-pos']],
                        ['id' => 'position-2', 'type' => 'position', 'subtype' => 'position', 'title' => 'No Key', 'attributes' => []],
                    ]),
                ]),
                // A second grid with the same id gets a new one.
                $this->grid('grid-1', [$this->block('block-3', [])]),
                ['type' => 'spacer', 'subtype' => 'spacer', 'attributes' => []],
            ]),
            ['id' => 'offcanvas', 'type' => 'offcanvas', 'subtype' => 'offcanvas', 'title' => 'Offcanvas', 'attributes' => [], 'children' => []],
        ]));

        self::assertTrue($layout->exists());
        self::assertSame(['header-pos' => 'Header Position'], $layout->positions(), 'Positions without a key are skipped.');
        self::assertSame(['header' => 'Header', 'offcanvas' => 'Offcanvas'], $layout->sections());
        self::assertSame(['logo' => ['logo-1' => 'Logo'], 'position' => ['position-1' => 'Header Position', 'position-2' => 'No Key']], $layout->particles());
        self::assertSame(['logo-1' => 'Logo', 'position-1' => 'Header Position', 'position-2' => 'No Key'], $layout->particles(false));
        self::assertSame(['section', 'grid', 'block', 'particle', 'position', 'spacer', 'offcanvas'], array_keys($layout->referencesByType()));
        self::assertSame([], $layout->referencesByType('missing'));
        self::assertSame([], $layout->referencesByType('particle', 'missing'));
        self::assertCount(2, $layout->referencesByType('grid', 'grid'), 'Duplicate grid ids are renamed.');
        self::assertCount(1, $layout->referencesByType('spacer', 'spacer'), 'Items without an id are listed too.');

        self::assertSame('block-1', $layout->block('logo-1')->id);
        self::assertNull($layout->block('header'));
        self::assertSame('header', $layout->getParentId('logo-1')->id);
        self::assertNull($layout->getParentId('header'));
        self::assertSame('logo-1', $layout->find('logo-1')->id);
        self::assertNull($layout->find('missing', false));
        self::assertEquals((object) ['id' => 'missing', 'inherit' => new \stdClass()], $layout->find('missing'));
        self::assertTrue($layout->isLayoutType('grid'));
        self::assertFalse($layout->isLayoutType('particle'));
        self::assertContains('offcanvas', $layout->getLayoutTypes());

        $index = $layout->buildIndex();
        self::assertSame(Layout::VERSION, $index['version']);
        self::assertSame(['header-pos' => 'Header Position'], $index['positions']);

        self::assertFalse((new Layout('unknown'))->exists());
    }

    /**
     * Clearing sections removes empty grids and blocks; export gives the file format.
     */
    public function testClearSectionsAndExport(): void
    {
        $layout = new Layout('test', $this->items([
            $this->section('header', [$this->grid('grid-1', [$this->block('block-1', [])])]),
            $this->section('footer', [
                $this->grid('grid-2', [$this->block('block-2', [$this->particle('copyright-1', 'copyright', 'Copyright')])]),
                ['id' => 'container-1', 'type' => 'container', 'subtype' => 'container', 'attributes' => []],
            ]),
        ]));

        $layout->clearSections();
        $items = $layout->toArray();
        self::assertSame([], $items[0]->children, 'The empty grid and block are removed.');
        self::assertSame(['container-1'], array_column($items[1]->children, 'id'), 'Particles, blocks and grids are removed; other elements stay.');

        $export = $layout->export();
        self::assertSame(3, $export['version']);
        self::assertArrayHasKey('structure', $export);
    }

    /**
     * Saving: unnamed layouts cannot be saved; atoms move into the outline's page/head.yaml.
     */
    public function testSaveMovesAtomsIntoTheOutlineConfiguration(): void
    {
        $layout = new Layout('saved', $this->items([
            $this->section('header', [$this->grid('grid-1', [$this->block('block-1', [$this->particle('logo-1', 'logo', 'Logo')])])]),
            ['id' => 'atoms', 'type' => 'atoms', 'subtype' => 'atoms', 'title' => 'Atoms', 'attributes' => [], 'children' => [
                $this->grid('grid-a', [
                    $this->block('block-a', [['id' => 'analytics-1', 'type' => 'atom', 'subtype' => 'analytics', 'title' => 'Analytics', 'attributes' => ['enabled' => 1]]]),
                    $this->block('block-b', []),
                ]),
                $this->grid('grid-b', []),
            ]],
        ]));

        self::assertEquals([['title' => 'Analytics', 'type' => 'analytics', 'attributes' => (object) ['enabled' => 1]]], $layout->atoms(), 'Blocks without an atom and empty grids are skipped.');

        $layout->save();

        $head = Yaml::parseFile($this->site . '/theme/config/saved/page/head.yaml');
        self::assertSame([['title' => 'Analytics', 'type' => 'analytics', 'attributes' => ['enabled' => 1]]], $head['atoms']);
        self::assertNull($layout->atoms(), 'The atoms section is removed from the layout.');
        self::assertFileExists($this->site . '/theme/config/saved/layout.yaml');
        self::assertSame($layout, Layout::instance('saved'));
        self::assertTrue($layout->exists());

        $layout->saveIndex();
        $index = Yaml::parseFile($this->site . '/theme/config/saved/index.yaml');
        self::assertSame(['logo' => ['logo-1' => 'Logo']], $index['particles']);
        self::assertSame($index, Layout::index('saved'));

        // An atoms section without atoms is no atoms.
        $empty = new Layout('test', $this->items([['id' => 'atoms', 'type' => 'atoms', 'subtype' => 'atoms', 'attributes' => [], 'children' => []]]));
        self::assertNull($empty->atoms());
    }

    public function testUnnamedLayoutsCannotBeSaved(): void
    {
        try {
            (new Layout('', []))->save();
            self::fail('An unnamed layout was saved.');
        } catch (\LogicException $e) {
            self::assertSame('Cannot save unnamed layout', $e->getMessage());
        }

        $this->expectExceptionObject(new \LogicException('Cannot save unnamed layout'));
        (new Layout('', []))->saveIndex();
    }

    /**
     * Loading: names are required, a missing preset gives an empty layout, and the index of
     * an outline without a layout file is built from its preset (and the layout is saved).
     */
    public function testLoadAndIndex(): void
    {
        foreach (['', '0'] as $name) {
            try {
                Layout::load($name);
                self::fail("Layout \"{$name}\" was loaded.");
            } catch (\BadMethodCallException $e) {
                self::assertSame('Layout needs to have a name', $e->getMessage());
            }
        }

        self::assertFalse(Layout::load('nothing', 'missing-preset')->exists(), 'A missing preset gives an empty layout.');

        $this->siteFile('theme/layouts/simple.yaml', Yaml::dump(LayoutReader::store(['name' => 'simple'], $this->items([
            $this->section('header', [$this->grid('grid-1', [$this->block('block-1', [$this->particle('logo-1', 'logo', 'Logo')])])]),
        ])), 10));
        $this->siteFile('theme/config/fresh/index.yaml', Yaml::dump(['preset' => ['name' => 'simple']]));

        $index = Layout::index('fresh');
        self::assertSame('simple', $index['preset']['name']);
        self::assertSame(['logo' => ['logo-1' => 'Logo']], $index['particles']);
        self::assertFileExists($this->site . '/theme/config/fresh/layout.yaml', 'The layout of the preset is saved.');
        self::assertSame('simple', Layout::load('fresh')->preset['name']);
    }

    /**
     * Inheritance: sections inherit children, particles inherit attributes and block settings
     * from another outline; inheritance from missing outlines or particles is removed.
     */
    public function testInheritance(): void
    {
        $parent = new Layout('parent', $this->items([
            $this->section('header', [$this->grid('grid-1', [
                $this->block('block-1', [$this->particle('logo-1', 'logo', 'Parent Logo', ['image' => 'parent.png', 'nested' => ['a' => 1]])], ['size' => 50, 'class' => 'parent-block', 'fixed' => 1]),
            ])]),
        ]));
        $parent->save();
        Layout::reset();

        $this->siteFile('theme/config/child/index.yaml', Yaml::dump(['inherit' => ['parent' => ['header-logo-kept' => 'logo-1']]]));

        $child = new Layout('child', $this->items([
            $this->section('header', [], ['outline' => 'parent', 'include' => ['attributes', 'block', 'children']]),
            $this->section('main', [$this->grid('grid-1', [
                $this->block('block-9', [
                    $this->particle('my-logo', 'logo', 'Child Logo', ['image' => 'child.png'], ['outline' => 'parent', 'particle' => 'logo-1', 'include' => ['attributes', 'block']]),
                ], ['size' => 100, 'class' => 'child-block']),
                $this->block('block-10', [
                    $this->particle('lost', 'logo', 'Lost', ['image' => 'lost.png'], ['outline' => 'parent', 'particle' => 'missing-1', 'include' => ['attributes', 'children']]),
                ]),
                $this->block('block-11', [
                    $this->particle('orphan', 'logo', 'Orphan', ['image' => 'orphan.png'], ['outline' => 'deleted', 'include' => ['attributes', 'block', 'children']]),
                ]),
            ])]),
        ]));

        self::assertSame(['parent' => ['header' => 'header', 'my-logo' => 'logo-1', 'lost' => 'missing-1'], 'deleted' => ['orphan' => 'orphan']], $this->inheritList($child));

        $child->init();

        $header = $child->find('header');
        self::assertCount(1, $header->children, 'The section children come from the parent.');
        $kept = $child->find('header-logo-kept');
        self::assertSame('Parent Logo', $kept->title, 'The inherited particle keeps the id from the index.');
        self::assertSame('logo-1', $kept->inherit->particle);
        self::assertNotSame('grid-1', $header->children[0]->id, 'The inherited grid gets a new id (grid-1 is taken).');

        $logo = $child->find('my-logo');
        self::assertSame('parent.png', $logo->attributes->image, 'Attributes come from the parent particle.');
        self::assertSame(['a' => 1], (array) $logo->attributes->nested);
        $block = $child->block('my-logo');
        self::assertSame('parent-block', $block->attributes->class, 'Block settings come from the parent block.');
        self::assertSame(50, $block->attributes->size);
        self::assertObjectNotHasProperty('fixed', $block->attributes, 'Fixed width is not inherited.');

        self::assertEquals(new \stdClass(), $child->find('lost')->attributes, 'A missing parent particle clears the attributes.');
        self::assertSame([], $child->find('lost')->children);
        self::assertEquals(new \stdClass(), $child->find('lost')->inherit);
        self::assertEquals(new \stdClass(), $child->find('orphan')->inherit, 'Inheritance from a deleted outline is removed.');
        $inherited = ['header' => 'header', 'my-logo' => 'logo-1', 'header-logo-kept' => 'logo-1'];
        self::assertSame(['parent' => $inherited], $child->inherit(), 'Particles of inherited sections inherit too.');
        self::assertSame($inherited, $child->inherit('parent'));
        self::assertSame([], $child->inherit('deleted'));
    }

    /**
     * Renaming or removing the outline that is inherited from.
     */
    public function testUpdateInheritance(): void
    {
        $items = fn () => $this->items([
            $this->section('header', [$this->grid('grid-1', [$this->block('block-1', [
                $this->particle('a', 'logo', 'A', [], ['outline' => 'old', 'particle' => 'pa']),
                $this->particle('b', 'logo', 'B', [], ['outline' => 'old']),
            ])])], ['outline' => 'other']),
        ]);

        $layout = (new Layout('test', $items()))->init(false, false);
        $layout->updateInheritance('old', 'new', ['pa' => true]);
        self::assertSame('new', $layout->find('a')->inherit->outline);
        self::assertEquals(new \stdClass(), $layout->find('b')->inherit, 'Particles not in the list lose their inheritance.');
        self::assertSame('other', $layout->find('header')->inherit->outline);

        $layout = (new Layout('test', $items()))->init(false, false);
        $layout->updateInheritance('old');
        self::assertEquals(new \stdClass(), $layout->find('a')->inherit);
        self::assertSame(['other' => ['header' => 'header']], $layout->inherit());

        $layout->updateInheritance('nothing', 'new');
        self::assertSame(['other' => ['header' => 'header']], $layout->inherit());
    }

    /**
     * Inherit everything / nothing and cleaning inherited content.
     */
    public function testInheritAllNothingAndClean(): void
    {
        $layout = new Layout('base', $this->items([
            $this->section('header', [$this->grid('grid-1', [$this->block('block-1', [$this->particle('logo-1', 'logo', 'Logo', ['image' => 'x.png'])])])]),
            ['id' => 'offcanvas', 'type' => 'offcanvas', 'subtype' => 'offcanvas', 'attributes' => [], 'children' => []],
        ]));
        // The outline inherited from must exist.
        $layout->save();

        $layout->inheritAll();
        self::assertSame(['attributes', 'block'], $layout->find('logo-1')->inherit->include);
        self::assertSame(['attributes', 'block', 'children'], $layout->find('offcanvas')->inherit->include);
        self::assertObjectNotHasProperty('inherit', $layout->find('grid-1'));
        $layout->inheritAll();
        self::assertSame('base', $layout->find('header')->inherit->outline, 'Existing inheritance is kept.');

        $layout->clean();
        self::assertSame([], $layout->find('header')->children, 'Inherited children are removed.');
        self::assertEquals(new \stdClass(), $layout->find('offcanvas')->attributes);

        $layout->inheritNothing();
        self::assertObjectNotHasProperty('inherit', $layout->find('header'));
        self::assertSame([], $layout->inherit());
    }

    /**
     * Copying sections, offcanvas and atoms from an old layout; leftovers are reported.
     */
    public function testCopySections(): void
    {
        $layout = new Layout('new', $this->items([
            $this->section('header', []),
            ['id' => 'offcanvas', 'type' => 'offcanvas', 'subtype' => 'offcanvas', 'attributes' => [], 'children' => []],
            ['id' => 'atoms', 'type' => 'atoms', 'subtype' => 'atoms', 'attributes' => [], 'children' => []],
        ]));

        $leftover = $layout->copySections($this->items([
            $this->section('header', [$this->grid('grid-1', [])]),
            $this->section('footer', [$this->grid('grid-2', [])], null, 'Footer'),
            ['id' => 'offcanvas', 'type' => 'offcanvas', 'subtype' => 'offcanvas', 'attributes' => [], 'children' => [$this->grid('grid-3', [])]],
            ['id' => 'atoms', 'type' => 'atoms', 'subtype' => 'atoms', 'attributes' => [], 'children' => [$this->grid('grid-4', [])]],
        ]));

        self::assertSame(['footer' => 'Footer'], $leftover, 'Sections the new layout does not have are left over.');
        self::assertSame('grid-1', $layout->find('header')->children[0]->id);
        self::assertSame('grid-3', $layout->find('offcanvas')->children[0]->id);
        self::assertSame('grid-4', $layout->find('atoms')->children[0]->id);
    }

    /**
     * Responsive columns: fixed blocks keep their width, the others share the rest.
     */
    public function testPrepareColumnsWithFixedBlocks(): void
    {
        $layout = new Layout('test', $this->items([$this->section('header', [$this->grid('grid-1', [
            $this->block('block-1', [], ['columns' => ['md' => 4], 'fixed' => 1]),
            $this->block('block-2', [], ['columns' => ['md' => 6]]),
            $this->block('block-3', [], ['columns' => ['md' => 6]]),
            $this->particle('x', 'logo', 'Not a block'),
        ])])]));

        $layout->prepareColumns();
        $blocks = $layout->find('grid-1')->children;
        self::assertSame([4, 4, 4], [$blocks[0]->attributes->columns['md'], $blocks[1]->attributes->columns['md'], $blocks[2]->attributes->columns['md']]);
    }

    /**
     * Structure checks of posted layouts.
     */
    public function testCheck(): void
    {
        $valid = $this->items([$this->section('header', [$this->grid('grid-1', [])])]);
        (new Layout('test', $valid))->check();

        $cases = [
            'Invalid layout element' => ['not an object'],
            'Type missing' => [(object) ['subtype' => 'x']],
            'Subtype missing' => [(object) ['type' => 'x']],
            'Attributes missing' => [(object) ['type' => 'x', 'subtype' => 'x']],
            'Attributes not object' => [(object) ['type' => 'x', 'subtype' => 'x', 'attributes' => []]],
            'Children not array' => [(object) ['type' => 'x', 'subtype' => 'x', 'attributes' => new \stdClass(), 'children' => 'no']],
        ];
        foreach ($cases as $message => $children) {
            try {
                (new Layout('test', $valid))->check($children);
                self::fail("Accepted: {$message}");
            } catch (\RuntimeException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
    }

    /**
     * The layout reader only reads and writes format 3; no file name gives no layout.
     */
    public function testLayoutReaderSupportsOnlyFormat3(): void
    {
        self::assertSame([], LayoutReader::read(''));

        foreach ([static fn () => LayoutReader::data(['version' => 2, 'layout' => []]), static fn () => LayoutReader::store([], [], 2)] as $call) {
            try {
                $call();
                self::fail('Another format was accepted.');
            } catch (\RuntimeException $e) {
                self::assertSame('Only Bootstrap layout format 3 is supported.', $e->getMessage());
            }
        }
    }

    // ---------------------------------------------------------------------------------

    /**
     * Items as the YAML reader gives them: objects with object attributes.
     */
    private function items(array $items): array
    {
        return json_decode((string) json_encode($items), false);
    }

    private function section(string $id, array $children, ?array $inherit = null, ?string $title = null): array
    {
        $section = ['id' => $id, 'type' => 'section', 'subtype' => $id, 'title' => $title ?? ucfirst($id), 'attributes' => ['boxed' => ''], 'children' => $children];
        if ($inherit) {
            $section['inherit'] = $inherit;
        }

        return $section;
    }

    private function grid(string $id, array $children): array
    {
        return ['id' => $id, 'type' => 'grid', 'subtype' => 'grid', 'attributes' => (object) [], 'children' => $children];
    }

    private function block(string $id, array $children, array $attributes = ['size' => 100]): array
    {
        return ['id' => $id, 'type' => 'block', 'subtype' => 'block', 'attributes' => $attributes, 'children' => $children];
    }

    private function particle(string $id, string $subtype, string $title, array $attributes = [], ?array $inherit = null): array
    {
        $particle = ['id' => $id, 'type' => 'particle', 'subtype' => $subtype, 'title' => $title, 'attributes' => (object) $attributes];
        if ($inherit) {
            $particle['inherit'] = $inherit;
        }

        return $particle;
    }

    /**
     * Inheritance list without initialising inheritance (references only).
     *
     * @return array<string, array<string, string>>
     */
    private function inheritList(Layout $layout): array
    {
        $copy = clone $layout;

        return $copy->init(false, false)->inherit();
    }
}
