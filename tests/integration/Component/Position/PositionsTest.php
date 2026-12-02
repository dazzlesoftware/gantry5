<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Position;

use Genesis\Component\Position\Module;
use Genesis\Component\Position\Position;
use Genesis\Component\Position\Positions;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Module positions stored in files (Genesis\Component\Position: Positions, Position,
 * Module), as on Grav and phpBB: genesis-positions://<position>.yaml (title, ordering)
 * and genesis-positions://<position>/<module>.yaml. The administration's positions
 * page (Html\Positions) uses these classes.
 *
 *   header.yaml          Header, ordering: [logo, menu]
 *   header/menu.yaml     particle (menu)
 *   header/logo.yaml     particle (logo)
 *   header/extra.yaml    not in the ordering
 *   footer.yaml          Footer <b>, no modules
 *   layout position      "sidebar" (Sidebar) of the base outline's layout, no file
 */
final class PositionsTest extends IntegrationTestCase
{
    private string $positions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->positions = $this->site . '/positions';
        $this->siteFile('positions/header.yaml', Yaml::dump(['title' => 'Header', 'ordering' => ['logo', 'menu']]));
        $this->siteFile('positions/header/menu.yaml', Yaml::dump(['title' => 'Main Menu', 'type' => 'particle', 'options' => ['type' => 'menu', 'particle' => ['menu' => 'mainmenu']], 'assignments' => 'all']));
        $this->siteFile('positions/header/logo.yaml', Yaml::dump(['title' => 'Logo', 'type' => 'particle', 'options' => ['type' => 'logo'], 'assignments' => ['page' => [['home' => true]]]]));
        $this->siteFile('positions/header/extra.yaml', Yaml::dump(['title' => 'Extra', 'type' => 'custom', 'assignments' => '']));
        $this->siteFile('positions/footer.yaml', Yaml::dump(['title' => 'Footer <b>']));
        $this->siteFile('positions/empty.yaml', '');
        $this->siteFile('positions/readme.txt', 'not a position');

        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump([
            'version' => 3,
            'preset' => ['name' => 'default'],
            'layout' => ['/mainbar/' => [['position-1001 8', 'position-1002 4']]],
            'content' => [
                'position-1001' => ['title' => 'Header position', 'attributes' => ['key' => 'header']],
                'position-1002' => ['title' => 'Sidebar', 'attributes' => ['key' => 'sidebar']],
            ],
        ], 6));

        $this->bootTheme();
        // The positions stream of the platforms that store positions in files (Grav: user://data/genesis/positions).
        $this->genesis['streams']->add(['genesis-positions' => ['type' => 'ReadOnlyStream', 'prefixes' => ['' => [$this->relative($this->positions)]]]]);
    }

    public function testPositionsOfTheFilesAndOfTheLayouts(): void
    {
        $positions = $this->load();

        self::assertSame(['footer', 'header', 'sidebar'], array_keys($positions->toArray()), 'Sorted; files without settings and other files are ignored.');
        self::assertSame('Header', $positions['header']->title, 'The file title wins over the layout title.');
        self::assertSame('Footer <b>', $positions['footer']->title);
        self::assertSame('Sidebar', $positions['sidebar']->title, 'Layout positions without a file.');
        self::assertSame([], $positions['sidebar']->toArray()['ordering']);

        // The container service.
        $service = $this->genesis['positions'];
        self::assertSame(['footer', 'header', 'sidebar'], array_keys($service->toArray()));
        self::assertNotSame($service, $this->genesis['positions'], 'Each use gets its own copy.');
    }

    public function testWithoutPositionsFolderTheLayoutPositionsAreListed(): void
    {
        $this->removeFolder($this->positions);

        $positions = $this->load();
        self::assertSame(['header', 'sidebar'], array_keys($positions->toArray()));
        self::assertSame('Header position', $positions['header']->title);
        self::assertSame([], $positions['header']->listModules());

        // The first position creates the folder.
        self::assertSame('top', $positions->create('Top'));
        self::assertSame(['name' => 'top', 'title' => 'Top', 'ordering' => []], $this->read('top.yaml'));
    }

    public function testAPositionListsItsModulesInOrder(): void
    {
        $header = $this->load()['header'];

        self::assertSame(['logo', 'menu', 'extra'], $header->toArray()['ordering'], 'The ordering, then modules missing from it.');
        self::assertSame(['header/logo', 'header/menu', 'header/extra'], $header->listModules());
        self::assertCount(3, $header);

        $modules = iterator_to_array($header);
        self::assertSame(['logo', 'menu', 'extra'], array_map(static fn (Module $m) => $m->name, $modules));
        self::assertSame('Main Menu', $header[1]['title']);
        self::assertSame('mainmenu', $header->get('menu')->get('options.particle.menu'));
        self::assertNull($header[7]);
        self::assertTrue(isset($header[0]));
        self::assertFalse(isset($header[3]));

        // Assignments: all, some pages, none.
        self::assertSame(['some', 'all', 'none'], array_map(static fn (Module $m) => $m->assigned, $modules));

        self::assertSame(['name' => 'header', 'title' => 'Header', 'ordering' => ['logo', 'menu', 'extra']], $header->toArray());
        $full = $header->toArray(true);
        self::assertSame(['position' => 'header', 'id' => 'logo', 'title' => 'Logo', 'type' => 'particle', 'options' => ['type' => 'logo'], 'assignments' => ['page' => [['home' => true]]]], $full['modules'][0]);
        self::assertSame($full, Yaml::parse($header->toYaml(3, 2, true)));
        self::assertSame($full, json_decode($header->toJson(true), true));
        self::assertSame('{"name":"header","title":"Header","ordering":["logo","menu","extra"]}', $header->toJson());
    }

    public function testCreateGivesAFreeSanitisedName(): void
    {
        $positions = $this->load();

        self::assertSame('my_position_', $positions->create('My Position!'));
        self::assertSame(['name' => 'my_position_', 'title' => 'My Position!', 'ordering' => []], $this->read('my_position_.yaml'), 'The title is kept as given.');
        self::assertSame('header_2', $positions->create('Header'), 'Taken names get a number.');
        self::assertSame('header_3', $positions->create('Header'), 'Created names are taken too.');
        self::assertSame('my_position__2', $positions->create('My Position!'));
        self::assertSame('custom-id', $positions->create('Title', 'Custom-ID'), 'An explicit id.');

        $positions = $this->load();
        self::assertSame('header_4', $positions->create('header_2'), 'The number of a taken numbered name is increased.');
        self::assertSame('header_2', $this->read('header_4.yaml')['title']);

        try {
            $positions->create('');
            self::fail('A position needs a name.');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
        }
    }

    public function testDuplicateCopiesThePositionAndItsModules(): void
    {
        $positions = $this->load();

        self::assertSame('header_2', $positions->duplicate('header'));
        self::assertSame(['name' => 'header_2', 'title' => 'Header', 'ordering' => ['logo', 'menu', 'extra']], $this->read('header_2.yaml'));
        foreach (['logo', 'menu', 'extra'] as $module) {
            self::assertSame($this->read("header/{$module}.yaml"), $this->read("header_2/{$module}.yaml"), $module);
        }
        self::assertSame('Header', $this->read('header.yaml')['title'], 'The original is kept.');

        self::assertSame('copy', $positions->duplicate('header', 'Copy'));
        self::assertFileExists($this->positions . '/copy/menu.yaml');

        // A second copy does not replace the first one.
        file_put_contents($this->positions . '/header_2/menu.yaml', "title: Edited copy
");
        self::assertSame('header_3', $positions->duplicate('header'));
        self::assertSame(['title' => 'Edited copy'], $this->read('header_2/menu.yaml'));

        $this->expectExceptionObject(new \RuntimeException("Duplicating Position failed: 'missing' not found.", 400));
        $positions->duplicate('missing');
    }

    /**
     * Renaming keeps the title, the ordering and the modules (regression: renamed positions lost their modules).
     */
    public function testRenameKeepsTheDataOfThePosition(): void
    {
        $positions = $this->load();
        $before = $positions['header']->toArray(true)['modules'];

        self::assertSame('top', $positions->rename('header', 'Top'));

        self::assertFileDoesNotExist($this->positions . '/header.yaml');
        self::assertDirectoryDoesNotExist($this->positions . '/header');
        self::assertSame(['name' => 'top', 'title' => 'Header', 'ordering' => ['logo', 'menu', 'extra']], $this->read('top.yaml'));
        self::assertSame(['footer', 'sidebar', 'top'], array_keys(array_filter($positions->toArray(), static fn ($p) => $p->name !== 'header')), 'The collection has the renamed position...');
        self::assertSame('top', $positions['top']->name);
        self::assertArrayNotHasKey('header', $positions->toArray(), '...and not the old one.');

        $top = $this->load()['top'];
        $after = $top->toArray(true)['modules'];
        self::assertSame(array_map(static fn ($m) => ['position' => 'top'] + $m, $before), $after, 'Same modules, now in the renamed position.');
        self::assertSame('Main Menu', $top->get('menu')['title']);
    }

    public function testRenameRefusesTakenAndMissingPositions(): void
    {
        $positions = $this->load();

        try {
            $positions->rename('header', 'Footer');
            self::fail('Taken name');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame("Renaming Position failed: 'footer' already exists.", $e->getMessage());
        }
        self::assertSame('Header', $this->read('header.yaml')['title'], 'Nothing changed.');
        self::assertSame('Footer <b>', $this->read('footer.yaml')['title']);

        try {
            $positions->rename('header', '');
            self::fail('Empty name');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
        }
        self::assertFileDoesNotExist($this->positions . '/.yaml', 'No position without a name.');
        self::assertFileExists($this->positions . '/header.yaml');

        $this->expectExceptionObject(new \RuntimeException("Renaming Position failed: 'missing' not found.", 400));
        $positions->rename('missing', 'x');
    }

    public function testDeleteRemovesThePositionAndItsModules(): void
    {
        $positions = $this->load();
        $positions->delete('header');

        self::assertFileDoesNotExist($this->positions . '/header.yaml');
        self::assertDirectoryDoesNotExist($this->positions . '/header');
        self::assertFileExists($this->positions . '/footer.yaml');
        self::assertSame('Header position', $this->load()['header']->title, 'The layout position stays, without settings.');

        // A layout position without a file: nothing to delete.
        $this->load()->delete('sidebar');

        $this->expectExceptionObject(new \RuntimeException("Deleting Position failed: 'missing' not found.", 400));
        $positions->delete('missing');
    }

    public function testImportSavesTheOrderingAndMovesModulesBetweenPositions(): void
    {
        $positions = $this->load();

        // As the positions page posts it: the menu moves to the footer, a new module is added there.
        $positions->import([
            ['name' => 'header', 'modules' => [
                ['id' => 'extra', 'position' => 'header', 'title' => 'Extra', 'type' => 'custom', 'assignments' => ''],
                ['id' => 'logo', 'position' => 'header', 'title' => 'Logo', 'type' => 'particle', 'options' => ['type' => 'logo']],
            ]],
            ['name' => 'footer', 'modules' => [
                ['id' => 'menu', 'position' => 'header', 'title' => 'Footer Menu', 'type' => 'particle', 'options' => ['type' => 'menu']],
                ['title' => 'New copyright', 'type' => 'particle', 'options' => ['type' => 'copyright']],
                ['title' => 'Another copyright', 'type' => 'particle', 'options' => ['type' => 'copyright']],
            ]],
        ]);

        self::assertSame(['extra', 'logo'], $this->read('header.yaml')['ordering']);
        self::assertSame(['menu', 'copyright', 'copyright_2'], $this->read('footer.yaml')['ordering'], 'New modules are named after their particle.');
        self::assertFileDoesNotExist($this->positions . '/header/menu.yaml', 'Moved.');
        self::assertSame(['title' => 'Footer Menu', 'type' => 'particle', 'options' => ['type' => 'menu']], $this->read('footer/menu.yaml'));
        self::assertSame('New copyright', $this->read('footer/copyright.yaml')['title']);
        self::assertArrayNotHasKey('id', $this->read('footer/copyright.yaml'), 'Ids and positions are file names.');
        self::assertArrayNotHasKey('position', $this->read('footer/copyright.yaml'));

        $reloaded = $this->load();
        self::assertSame(['footer/menu', 'footer/copyright', 'footer/copyright_2'], $reloaded['footer']->listModules());
        self::assertSame(['header/extra', 'header/logo'], $reloaded['header']->listModules());
    }

    public function testUpdateRemovesModulesThatAreNoLongerListed(): void
    {
        $header = $this->load()['header'];
        $header->update(['menu', new Module('new', 'header', ['type' => 'custom'])])->save();

        self::assertSame(['menu', 'new'], $this->read('header.yaml')['ordering']);
        self::assertFileDoesNotExist($this->positions . '/header/logo.yaml');
        self::assertFileDoesNotExist($this->positions . '/header/extra.yaml');
        self::assertFileExists($this->positions . '/header/menu.yaml');

        // Removing from the list only (the module file stays).
        $header->remove('menu')->remove(new Module('new', 'header', ['type' => 'custom']));
        self::assertSame([], $header->toArray()['ordering']);
        self::assertFileExists($this->positions . '/header/menu.yaml');

        $header[] = new Module('menu', 'header');
        $header['x'] = new Module('logo', 'header', ['title' => 'Logo']);
        self::assertSame([0 => 'menu', 'x' => 'logo'], $header->toArray()['ordering']);
        unset($header['x'], $header['missing']);
        self::assertSame(['menu'], $header->toArray()['ordering']);

        $this->expectException(\InvalidArgumentException::class);
        $header[] = 'menu';
    }

    public function testModules(): void
    {
        $this->load();
        $module = new Module('menu', 'header');
        self::assertTrue($module->exists());
        self::assertSame('all', $module->assigned);
        self::assertSame(['position' => 'header', 'id' => 'menu', 'title' => 'Main Menu'], array_slice($module->toArray(), 0, 3));

        $module->update(['title' => 'Changed', 'id' => 'ignored', 'position' => 'ignored', 'assignments' => ['page' => []]]);
        self::assertSame('some', $module->assigned);
        self::assertSame(['position' => 'header', 'id' => 'menu', 'title' => 'Changed', 'assignments' => ['page' => []]], $module->toArray());
        $module->save('menu2', 'footer');
        self::assertSame(['title' => 'Changed', 'assignments' => ['page' => []]], $this->read('footer/menu2.yaml'));
        self::assertFileExists($this->positions . '/header/menu.yaml', 'Saving under another name keeps the original.');

        // A new module without a name: named after its type.
        $new = new Module('', null, ['type' => 'custom']);
        self::assertFalse($new->exists());
        $new->save();
        self::assertSame('custom', $new->name);
        self::assertFileExists($this->positions . '/_unassigned_/custom.yaml', 'Modules without a position.');

        $new->delete();
        self::assertFileDoesNotExist($this->positions . '/_unassigned_/custom.yaml');
        self::assertFalse((new Module('missing', 'header'))->exists());
        (new Module('missing', 'header'))->delete();
    }

    /**
     * A position built from posted data (with its modules; new modules have no id yet),
     * added to the collection; updating with a module name that is not listed adds it.
     */
    public function testPositionFromDataAndAdd(): void
    {
        $positions = $this->load();
        $position = new Position('imported', ['title' => 'Imported', 'modules' => [
            ['id' => 'a', 'title' => 'A', 'type' => 'custom'],
            ['id' => '', 'title' => 'New', 'type' => 'custom'],
        ]]);

        self::assertSame('Imported', $position->title);
        self::assertCount(2, $position);
        self::assertSame('a', $position->toArray()['ordering'][0]);
        self::assertMatchesRegularExpression('/^\d+$/', (string) $position->toArray()['ordering'][1], 'A new module gets a temporary name.');
        self::assertSame(['A', 'New'], array_map(static fn (Module $m) => $m['title'], iterator_to_array($position)));

        $positions->add($position)->add('not a position');
        self::assertSame($position, $positions['imported']);
        self::assertArrayNotHasKey('not a position', $positions->toArray());

        $position->update(['a', 'logo']);
        self::assertSame(['a', 'logo'], $position->toArray()['ordering'], 'Unlisted modules are removed, new names added.');
    }

    // ---------------------------------------------------------------------------------

    private function load(): Positions
    {
        // A new request (the locator caches the files it found).
        $this->genesis['locator']->clearCache();

        return (new Positions($this->genesis))->load();
    }

    private function read(string $file): mixed
    {
        return Yaml::parseFile($this->positions . '/' . $file);
    }

    private function relative(string $path): string
    {
        return ltrim(substr(str_replace('\\', '/', $path), strlen(str_replace('\\', '/', GENESIS_ROOT))), '/');
    }

    private function removeFolder(string $path): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($path);
    }
}
