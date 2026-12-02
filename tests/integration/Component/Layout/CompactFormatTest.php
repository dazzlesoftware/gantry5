<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Layout;

use Genesis\Component\Layout\Version\CompactFormat;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The compact layout file format (Genesis\Component\Layout\Version\CompactFormat, the base
 * of the format 3 reader): "[section] [span]" keys, "/boxed/" sections, content strings
 * ("[type]-[subtype]-[id] [span]"), structure / content details, and storing a layout back
 * into the compact form. Tested through a plain subclass, independent of format 3's columns.
 */
final class CompactFormatTest extends IntegrationTestCase
{
    /**
     * Sections, boxed markers, rows, spans, content strings and their details.
     */
    public function testLoad(): void
    {
        $layout = $this->format([
            'preset' => ['name' => 'test'],
            'layout' => [
                '/header/' => [['logo-1234 4', 'position-header 8']],
                'navigation/' => [['menu-5555']],
                '/main' => [['block-content 8' => ['system-content-1111'], 'block-1 4' => ['position-module-77', 'spacer-1']]],
                'section-12' => ['system-messages-2222'],
                'offcanvas' => [['mobile-menu-3333']],
                'aside-sidebar' => null,
                'container-main' => ['footer' => [['copyright-1 6', 'branding']]],
            ],
            'structure' => [
                'main' => ['attributes' => ['class' => 'main-class']],
                'footer' => ['inherit' => ['outline' => 'default', 'include' => ['attributes']]],
            ],
            'content' => [
                'logo-1234' => ['title' => 'My Logo', 'attributes' => ['image' => 'x'], 'block' => ['class' => 'logo-block'], 'inherit' => ['outline' => 'default', 'include' => ['attributes']]],
                'position-module-77' => ['block' => ['class' => 'module-block']],
            ],
        ])->load();

        self::assertSame(['name' => 'test'], $layout['preset']);
        [$header, $navigation, $main, $section, $offcanvas, $aside, $container] = [$layout[0], $layout[1], $layout[2], $layout[3], $layout[4], $layout[5], $layout[6]];

        // "/header/": boxed both sides; one row with two content items and their spans.
        self::assertSame(['section', 'header', 'Header', ''], [$header->type, $header->subtype, $header->title, $header->attributes->boxed]);
        $row = $header->children[0];
        self::assertSame('grid', $row->type);
        [$logoBlock, $positionBlock] = $row->children;
        self::assertSame('block', $logoBlock->type);
        self::assertEquals((object) ['class' => 'logo-block', 'columns' => ['xs' => 4]], $logoBlock->attributes, 'Block details and the span go to the block.');
        $logo = $logoBlock->children[0];
        self::assertSame(['logo-1234', 'particle', 'logo', 'My Logo'], [$logo->id, $logo->type, $logo->subtype, $logo->title]);
        self::assertEquals((object) ['image' => 'x', 'enabled' => 1], $logo->attributes);
        self::assertEquals((object) ['outline' => 'default', 'include' => ['attributes']], $logo->inherit);
        $position = $positionBlock->children[0];
        self::assertSame(['position-header', 'position', 'position', 'Header', 'header'], [$position->id, $position->type, $position->subtype, $position->title, $position->attributes->key]);
        self::assertSame(['xs' => 8], $positionBlock->attributes->columns);

        // "navigation/": boxed on the right only; not a structure name, so a plain section.
        self::assertSame(['section', 'Navigation', '0'], [$navigation->subtype, $navigation->title, $navigation->attributes->boxed]);
        self::assertSame('menu-5555', $navigation->children[0]->children[0]->children[0]->id);

        // "/main": boxed on the left only, details from the structure.
        self::assertSame(['main', '1', 'main-class'], [$main->subtype, $main->attributes->boxed, $main->attributes->class]);
        $named = $main->children[0]->children;
        self::assertSame(['block-content', 'block-1'], [$named[0]->id, $named[1]->id], 'Named blocks keep their ids.');
        self::assertNull($named[0]->title);
        self::assertSame('block-content', $named[0]->attributes->id);
        $module = $named[1]->children[0]->children[0];
        self::assertSame(['position', 'module', 'Module'], [$module->children[0]->type, $module->children[0]->subtype, $module->children[0]->title]);
        self::assertObjectNotHasProperty('key', $module->children[0]->attributes, 'Module positions have no key.');
        self::assertSame('module-block', $module->attributes->class);
        self::assertSame(['spacer-1', 'Spacer'], [$named[1]->children[1]->children[0]->children[0]->id, $named[1]->children[1]->children[0]->children[0]->title]);

        // Content directly in a section is wrapped into a grid and a block.
        self::assertSame(['section', 'Section-12'], [$section->subtype, $section->title]);
        $messages = $section->children[0]->children[0]->children[0];
        self::assertSame(['grid', 'block'], [$section->children[0]->type, $section->children[0]->children[0]->type]);
        self::assertSame(['system', 'messages', 'System Messages'], [$messages->type, $messages->subtype, $messages->title]);
        self::assertSame('Page Content', $named[0]->children[0]->children[0]->children[0]->title);

        self::assertSame(['offcanvas', 'Offcanvas'], [$offcanvas->type, $offcanvas->title]);
        self::assertSame('Mobile-menu', $offcanvas->children[0]->children[0]->children[0]->title);

        self::assertSame(['section', 'aside', 'Sidebar'], [$aside->type, $aside->subtype, $aside->title]);
        self::assertObjectNotHasProperty('children', $aside, 'An empty section has no children.');

        self::assertSame(['container', 'Container-main'], [$container->type, $container->title]);
        $footer = $container->children[0];
        self::assertEquals((object) ['outline' => 'default', 'include' => ['attributes']], $footer->inherit);
        [$copyright, $branding] = [$footer->children[0]->children[0]->children[0], $footer->children[0]->children[1]->children[0]];
        self::assertSame('copyright-1', $copyright->id);
        self::assertMatchesRegularExpression('/^branding-\d{4}$/', $branding->id, 'Content without an id gets a generated one.');
    }

    /**
     * Storing a layout: defaults removed, details into structure / content, spans into keys.
     */
    public function testStore(): void
    {
        $stored = $this->format([])->store(['name' => 'x'], $this->structure());

        self::assertSame(2, $stored['version']);
        self::assertSame(['name' => 'x'], $stored['preset']);
        self::assertSame([
            '/header/' => [['logo-1234 4', 'position-header 8'], 'grid-2' => ['position-module-77 5']],
            'section-12' => [[['nav-1 6' => []]]],
            'main' => [],
            'footer' => [['copyright-1 6']],
            'offcanvas' => [],
            'custom-thing' => [],
        ], $stored['layout']);

        self::assertSame([
            'grid-2' => ['attributes' => ['id' => 'custom-grid-id']],
            'header' => ['attributes' => ['boxed' => '']],
            'nav-1' => ['block' => ['columns' => ['xs' => 6]]],
            'main' => ['inherit' => ['outline' => 'default', 'include' => ['attributes', 'children']]],
            'offcanvas' => ['attributes' => ['position' => 'g-offcanvas-left']],
            'custom-thing' => ['type' => 'container'],
        ], $stored['structure']);

        self::assertSame([
            'logo-1234' => ['title' => 'My Logo', 'attributes' => ['image' => 'x'], 'block' => ['columns' => ['xs' => 4], 'class' => 'logo-block']],
            'position-header' => ['attributes' => ['key' => 'header'], 'block' => ['columns' => ['xs' => 8], 'fixed' => 1]],
            'position-module-77' => ['attributes' => ['enabled' => 0, 'columns' => ['xs' => 5]]],
            'copyright-1' => ['inherit' => ['outline' => 'default', 'include' => ['attributes', 'block']], 'block' => ['columns' => ['xs' => 6]]],
        ], $stored['content']);

        $empty = $this->format([])->store([], []);
        self::assertSame(['version' => 2, 'preset' => [], 'layout' => []], $empty, 'No structure or content sections when empty.');
    }

    /**
     * A stored layout loads back with the same sections and content.
     */
    public function testRoundTrip(): void
    {
        $stored = $this->format([])->store(['name' => 'x'], $this->structure());
        $loaded = $this->format($stored)->load();

        $ids = [];
        $walk = static function (array $items) use (&$walk, &$ids): void {
            foreach ($items as $item) {
                if (!\in_array($item->type, ['grid', 'block'], true)) {
                    $ids[] = $item->id;
                }
                $walk($item->children ?? []);
            }
        };
        unset($loaded['preset']);
        $walk($loaded);

        self::assertSame(['header', 'logo-1234', 'position-header', 'position-module-77', 'section-12', 'nav-1', 'main', 'footer', 'copyright-1', 'offcanvas', 'custom-thing'], $ids);
    }

    private function structure(): array
    {
        $block = static fn (string $id, array $children, array $attributes = []): array => ['id' => $id, 'type' => 'block', 'subtype' => 'block', 'layout' => true, 'attributes' => $attributes, 'children' => $children];
        $grid = static fn (string $id, array $children, array $attributes = []): array => ['id' => $id, 'type' => 'grid', 'subtype' => 'grid', 'layout' => true, 'attributes' => $attributes, 'children' => $children];

        return [
            ['id' => 'header', 'type' => 'section', 'subtype' => 'header', 'title' => 'Header', 'attributes' => ['boxed' => '', 'extra' => []], 'children' => [
                $grid('grid-1', [
                    $block('block-1', [['id' => 'logo-1234', 'type' => 'particle', 'subtype' => 'logo', 'title' => 'My Logo', 'attributes' => ['enabled' => 1, 'image' => 'x']]], ['columns' => ['xs' => 4], 'class' => 'logo-block', 'fixed' => 0, 'extra' => []]),
                    $block('block-2', [['id' => 'position-header', 'type' => 'position', 'subtype' => 'position', 'title' => 'Header', 'attributes' => ['enabled' => 1, 'key' => 'header', 'title' => 'Header']]], ['columns' => ['xs' => 8], 'fixed' => 1]),
                ], ['id' => 'grid-1']),
                $grid('grid-2', [$block('block-3', [['id' => 'position-module-77', 'type' => 'position', 'subtype' => 'module', 'title' => 'Module', 'attributes' => ['enabled' => 0, 'columns' => ['xs' => 5]]]])], ['id' => 'custom-grid-id']),
            ]],
            ['id' => 'section-12', 'type' => 'section', 'subtype' => 'section', 'title' => 'Section-12', 'attributes' => [], 'children' => [
                $grid('grid-3', [$block('block-4', [
                    ['id' => 'nav-1', 'type' => 'section', 'subtype' => 'nav', 'title' => 'Untitled', 'attributes' => [], 'children' => []],
                ], ['columns' => ['xs' => 6]])]),
            ]],
            ['id' => 'main', 'type' => 'section', 'subtype' => 'main', 'title' => 'Main', 'attributes' => ['boxed' => '1'], 'inherit' => ['outline' => 'default', 'include' => ['attributes', 'children']], 'children' => []],
            ['id' => 'footer', 'type' => 'section', 'subtype' => 'footer', 'title' => 'Footer', 'attributes' => [], 'inherit' => ['outline' => '', 'include' => []], 'children' => [
                $grid('grid-4', [$block('block-5', [
                    ['id' => 'copyright-1', 'type' => 'particle', 'subtype' => 'copyright', 'title' => 'Copyright', 'attributes' => ['enabled' => 1, 'columns' => ['xs' => 3]], 'inherit' => ['outline' => 'default', 'include' => ['attributes', 'block']]],
                ], ['columns' => ['xs' => 6], 'class' => 'inherited-block'])]),
            ]],
            ['id' => 'offcanvas', 'type' => 'offcanvas', 'subtype' => 'offcanvas', 'title' => 'Offcanvas', 'attributes' => ['name' => 'Offcanvas Section', 'position' => 'g-offcanvas-left'], 'children' => []],
            ['id' => 'custom-thing', 'type' => 'container', 'subtype' => false, 'title' => '', 'attributes' => [], 'children' => []],
        ];
    }

    private function format(array $data): CompactFormat
    {
        return new class($data) extends CompactFormat {
        };
    }
}
