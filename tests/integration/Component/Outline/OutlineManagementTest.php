<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Outline;

use Genesis\Component\Layout\Layout;
use Genesis\Framework\Outlines;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Outline management (Genesis\Component\Outline\OutlineCollection, the administration's
 * outline actions): create, duplicate, rename and delete, with a real theme's presets.
 * The real theme is read-only; outlines are written to the temporary site.
 */
final class OutlineManagementTest extends IntegrationTestCase
{
    private Outlines $outlines;
    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme('default', 'nectarion');
        $this->outlines = $this->genesis['outlines'];
        $this->config = $this->site . '/theme/config';
    }

    public function testCreateSanitisesTheNameAndSavesLayoutAndIndex(): void
    {
        $name = $this->outlines->create(null, 'My Outline!', 'home');

        self::assertSame('my_outline_', $name);
        self::assertSame('My Outline', $this->outlines->title($name));
        $index = Yaml::parseFile("{$this->config}/{$name}/index.yaml");
        self::assertSame('home', $index['preset']['name'] ?? null, 'The index names the preset.');
        $layout = Yaml::parseFile("{$this->config}/{$name}/layout.yaml");
        self::assertSame(3, $layout['version']);

        // A second outline with the same name gets a free name.
        $second = $this->outlines->create(null, 'My Outline!', 'home');
        self::assertNotSame($name, $second);
        self::assertDirectoryExists("{$this->config}/{$second}");
    }

    public function testTheBaseOutlineNameIsReserved(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(400);

        $this->outlines->create('default', 'Default');
    }

    /**
     * Regression: atoms were read and saved through the theme's own configuration
     * (genesis-theme://config) instead of the configuration stream: atoms saved in the site
     * were not found, and saving wrote into the (read-only) theme.
     */
    public function testAtomsUseTheConfigurationStream(): void
    {
        $name = $this->outlines->create(null, 'Atoms', 'home');
        $this->siteFile("theme/config/{$name}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-1', 'type' => 'analytics', 'title' => 'Analytics', 'attributes' => ['enabled' => '1']],
        ]], 10));
        $themeHead = GENESIS_ROOT . "/themes/nectarion/common/config/{$name}/page/head.yaml";

        self::assertArrayHasKey('analytics-1', $this->outlines->getAtomInstances($name, 'analytics'));
        self::assertArrayHasKey($name, $this->outlines->getOutlinesWithAtom('analytics'));

        $atoms = \Genesis\Framework\Atoms::instance($name);
        self::assertNotSame([], $atoms->id('analytics-1'), 'The saved atom is loaded.');

        $atoms->save();
        self::assertFileDoesNotExist($themeHead, 'Nothing is written into the theme.');
        $saved = Yaml::parseFile("{$this->config}/{$name}/page/head.yaml");
        self::assertSame('analytics-1', $saved['atoms'][0]['id'] ?? null);
    }

    /**
     * Duplicating copies the layout and the outline's settings, but not its assignments
     * (regression: duplicated outlines took over the pages of the original, #1719).
     */
    public function testDuplicateCopiesSettingsButNotAssignments(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $this->siteFile("theme/config/{$source}/particles/copyright.yaml", "owner: Source Owner\n");
        $this->siteFile("theme/config/{$source}/page/body.yaml", "attribs:\n  class: source-body\n");
        $this->siteFile("theme/config/{$source}/assignments.yaml", "page:\n  - home\n");

        $copy = $this->outlines->duplicate($source, 'Copy');

        self::assertNotSame($source, $copy);
        self::assertFileEquals("{$this->config}/{$source}/particles/copyright.yaml", "{$this->config}/{$copy}/particles/copyright.yaml");
        self::assertFileEquals("{$this->config}/{$source}/page/body.yaml", "{$this->config}/{$copy}/page/body.yaml");
        self::assertFileDoesNotExist("{$this->config}/{$copy}/assignments.yaml", 'Assignments are not duplicated.');

        // Grid and block ids are generated when a layout is loaded; everything else is the same.
        $normalise = static fn (array $layout): string => preg_replace('/"(grid|block)-\d+"/', '"$1"', (string) json_encode($layout));
        self::assertSame($normalise(Layout::load($source)->toArray()), $normalise(Layout::load($copy)->toArray()), 'The layout is the same.');
    }

    /**
     * Duplicating with inheritance makes an outline whose sections inherit from the original:
     * changes to the original show in the copy.
     */
    public function testDuplicateWithInheritance(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $copy = $this->outlines->duplicate($source, 'Child', true);

        self::assertArrayHasKey($copy, $this->outlines->getInheritingOutlines($source), 'The copy inherits from the original.');
        self::assertArrayHasKey($source, $this->outlines->getInheritedOutlines($copy));
    }

    /**
     * Renaming moves the outline and updates the outlines that inherit from it.
     */
    public function testRenameMovesTheOutlineAndUpdatesInheritance(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->duplicate($source, 'Child', true);

        $renamed = $this->outlines->rename($source, 'Renamed Source');

        self::assertSame('renamed_source', $renamed);
        self::assertDirectoryDoesNotExist("{$this->config}/{$source}");
        self::assertDirectoryExists("{$this->config}/{$renamed}");

        Layout::reset();
        $outlines = (new Outlines($this->genesis))->load();
        self::assertArrayHasKey($child, $outlines->getInheritingOutlines($renamed), 'The child inherits from the renamed outline.');
        self::assertSame([], $outlines->getInheritingOutlines($source), 'Nothing inherits from the old name.');
        self::assertArrayHasKey($renamed, $outlines->user()->toArray(), 'The collection lists the new name.');
        self::assertArrayHasKey($renamed, $this->outlines->toArray(), 'The renamed outline is listed under its new name.');
        self::assertArrayNotHasKey($source, $this->outlines->toArray());
    }

    public function testRenameRejectsReservedAndEmptyNames(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');

        foreach (['Default', '_system', '', '!!!'] as $title) {
            try {
                $this->outlines->rename($source, $title);
                self::fail("Renamed to \"{$title}\".");
            } catch (\RuntimeException $e) {
                self::assertSame(400, $e->getCode(), "\"{$title}\": " . $e->getMessage());
            }
        }
        self::assertDirectoryExists("{$this->config}/{$source}");
    }

    public function testRenameRejectsAnExistingOutline(): void
    {
        $first = $this->outlines->create('first', 'First', 'home');
        $this->outlines->create('second', 'Second', 'home');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('"second" already exists');

        $this->outlines->rename($first, 'Second');
    }

    /**
     * Deleting an outline keeps the outlines that inherited from it working: they get their
     * own copy of what they inherited instead of losing their particles.
     */
    public function testDeleteKeepsInheritingOutlinesIntact(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->duplicate($source, 'Child', true);
        $before = $this->particleIds(Layout::load($child)->inheritAll());
        self::assertNotSame([], $before);

        $this->outlines->delete($source);

        self::assertDirectoryDoesNotExist("{$this->config}/{$source}");
        Layout::reset();
        $after = Layout::load($child);
        self::assertSame([], $after->inherit(), 'No inheritance from the deleted outline is left.');
        self::assertSame($before, $this->particleIds($after), 'The child still has every particle it inherited.');
    }

    public function testBaseAndSystemOutlinesCannotBeDeletedOrRenamed(): void
    {
        foreach (['default', '_error', '_offline', '_body_only'] as $outline) {
            self::assertFalse($this->outlines->canDelete($outline), $outline);
        }
        self::assertTrue($this->outlines->isDefault('default'));

        $this->expectException(\RuntimeException::class);
        $this->outlines->delete('default');
    }

    /**
     * Names, titles and the system / user / filtered lists.
     */
    public function testListsAndTitles(): void
    {
        $name = $this->outlines->create('my_page', 'My Page', 'home');
        // Folders without an index file and hidden folders are not outlines.
        mkdir("{$this->config}/no_index");
        mkdir("{$this->config}/.hidden");
        file_put_contents("{$this->config}/.hidden/index.yaml", "name: hidden\n");
        $outlines = (new Outlines($this->genesis))->load();

        self::assertSame('My Page', $this->outlines->title($name), 'The given title is kept.');
        self::assertSame('missing', $outlines->title('missing'));
        self::assertNull($outlines->name(null));
        self::assertNull($outlines->name('missing'));
        self::assertSame('Base Outline', $outlines->name('default'));
        self::assertSame($outlines, $outlines->all());
        self::assertArrayNotHasKey('no_index', $outlines->toArray());
        self::assertArrayNotHasKey('.hidden', $outlines->toArray());
        self::assertSame(['default', '_body_only', '_error', '_offline', 'my_page'], array_keys($outlines->filter()->toArray()), 'No filter keeps everything.');
        self::assertSame(['my_page'], array_keys((clone $outlines)->filter(['my_page'])->toArray()));
        self::assertSame(['_body_only', '_error', '_offline'], array_keys((clone $outlines)->system()->toArray()));
        self::assertFalse($outlines->canDuplicate('missing'));
        self::assertSame('home', $outlines->layoutPreset($name)['name']);
        self::assertSame($name, $outlines->preset($name));
    }

    /**
     * Outlines listed by section, particle and atom, with and without inherited ones;
     * outlines whose layout cannot be read are skipped.
     */
    public function testOutlinesWithSectionsParticlesAndAtoms(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->duplicate($source, 'Child', true);
        $this->siteFile('theme/config/broken/index.yaml', Yaml::dump(['preset' => ['name' => 'no-such-preset']]));
        $this->siteFile("theme/config/{$source}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-1', 'type' => 'analytics', 'title' => 'Analytics', 'attributes' => []],
        ]]));
        $this->siteFile("theme/config/{$child}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-2', 'type' => 'analytics', 'title' => 'Analytics', 'attributes' => [], 'inherit' => ['outline' => $source, 'atom' => 'analytics-1']],
        ]]));
        $outlines = (new Outlines($this->genesis))->load();
        self::assertArrayHasKey('broken', $outlines->toArray());

        $index = Layout::index($child);
        $section = (string) array_key_first($index['inherit'][$source]);
        self::assertArrayHasKey($section, $index['sections']);
        $particles = Layout::index($source)['particles'];
        $type = (string) array_key_first($particles);

        $withSection = $outlines->getOutlinesWithSection($section);
        self::assertArrayHasKey($source, $withSection);
        self::assertArrayHasKey($child, $withSection);
        self::assertArrayNotHasKey('broken', $withSection);
        self::assertArrayNotHasKey($child, $outlines->getOutlinesWithSection($section, false), 'The child only inherits the section.');
        self::assertArrayHasKey($source, $outlines->getOutlinesWithSection($section, false));

        self::assertArrayHasKey($child, $outlines->getOutlinesWithParticle($type));
        self::assertArrayHasKey($source, $outlines->getOutlinesWithParticle($type, false));
        self::assertArrayNotHasKey($child, $outlines->getOutlinesWithParticle($type, false), 'The child only inherits the particles.');
        self::assertSame([], $outlines->getOutlinesWithParticle('no-such-particle'));

        self::assertNotSame([], $outlines->getParticleInstances($child, $type));
        self::assertSame([], $outlines->getParticleInstances($child, $type, false));
        $instances = (clone $outlines)->filter([$source, $child])->getAllParticleInstances($type, false);
        self::assertSame(array_keys($particles[$type]), array_keys($instances));
        self::assertInstanceOf(\stdClass::class, reset($instances)->block);
        // Regression: an outline whose layout cannot be read ('broken') made the whole lookup fail;
        // it is skipped, like getOutlinesWith*() do.
        $all = $outlines->getAllParticleInstances($type, false);
        self::assertSame(array_keys($instances), array_keys(array_intersect_key($all, $instances)));

        self::assertArrayHasKey('analytics-2', $outlines->getAtomInstances($child, 'analytics'));
        self::assertSame([], $outlines->getAtomInstances($child, 'analytics', false), 'The atom is inherited.');
        self::assertSame([$child => 'Child', $source => 'Source'], $outlines->getOutlinesWithAtom('analytics'), 'Outlines are sorted by title.');
        self::assertSame([$source => 'Source'], $outlines->getOutlinesWithAtom('analytics', false));
        self::assertSame([$child => 'Child'], $outlines->getInheritingOutlinesWithAtom($source));
        self::assertSame([$child => 'Child'], $outlines->getInheritingOutlinesWithAtom($source, 'analytics-1'));
        self::assertSame([], $outlines->getInheritingOutlinesWithAtom($source, 'analytics-9'));

        self::assertSame([$child => 'Child'], $outlines->getInheritingOutlines($source, $section));
        self::assertSame([], $outlines->getInheritingOutlines($source, 'no-such-section'));
        self::assertSame([], $outlines->getInheritedOutlines('broken'), 'An unreadable layout inherits nothing.');
    }

    /**
     * Regression: filtering the inherited outlines by an id failed (the id was used as an
     * offset into the inherited ids: "array_intersect_key(): Argument #2 must be of type array").
     */
    public function testInheritedOutlinesFilteredById(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->duplicate($source, 'Child', true);
        $section = (string) array_key_first(Layout::index($child)['inherit'][$source]);

        self::assertSame([$source => 'Source'], $this->outlines->getInheritedOutlines($child, $section));
        self::assertSame([$source => 'Source'], $this->outlines->getInheritedOutlines($child, [$section, 'other']));
        self::assertSame([], $this->outlines->getInheritedOutlines($child, 'no-such-section'));

        $this->outlines->delete($source);
        $outlines = (new Outlines($this->genesis))->load();
        self::assertSame([], $outlines->getInheritedOutlines($child));
    }

    /**
     * Error cases of create, duplicate, rename and delete; renaming to the same name.
     */
    public function testManagementErrors(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');

        $errors = [
            'Outline needs a name' => fn () => $this->outlines->create('___'),
            'Outline "missing" cannot be duplicated.' => fn () => $this->outlines->duplicate('missing'),
            'Outline "_error" cannot be renamed.' => fn () => $this->outlines->rename('_error', 'Error'),
            'Outline "_error" cannot be deleted.' => fn () => $this->outlines->delete('_error'),
            'Outline not found' => fn () => $this->outlines->rename('missing', 'Anything'),
        ];
        foreach ($errors as $message => $call) {
            try {
                $call();
                self::fail("No error: {$message}");
            } catch (\RuntimeException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }

        try {
            $this->outlines->delete('missing');
            self::fail('A missing outline was deleted.');
        } catch (\RuntimeException $e) {
            self::assertSame(404, $e->getCode());
        }

        self::assertSame($source, $this->outlines->rename($source, 'Source'), 'Renaming to the same folder keeps the outline.');
        self::assertSame('Source', $this->outlines->title($source));
        self::assertDirectoryExists("{$this->config}/{$source}");
    }

    /**
     * Duplicating the base outline copies only the layout; an outline without a folder of its
     * own has nothing else to copy. Free names count up.
     */
    public function testDuplicateBaseAndFreeNames(): void
    {
        $base = $this->outlines->duplicate('default', 'From Base');
        self::assertSame('from_base', $base);
        self::assertFileExists("{$this->config}/{$base}/layout.yaml");

        self::assertSame('from_base_2', $this->outlines->create(null, 'From Base', 'home'));
        self::assertSame('from_base_3', $this->outlines->create(null, 'From Base_2', 'home'), 'The number of the name is increased.');
        self::assertSame(['index.yaml', 'layout.yaml'], $this->files("{$this->config}/{$base}"));
    }

    /**
     * Renaming and deleting update the atoms of outlines that inherit atoms.
     */
    public function testRenameAndDeleteUpdateInheritedAtoms(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->create('child', 'Child', 'home');
        $this->siteFile("theme/config/{$source}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-1', 'type' => 'analytics', 'title' => 'Analytics', 'attributes' => ['code' => 'source']],
        ]], 10));
        $this->siteFile("theme/config/{$child}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-2', 'type' => 'analytics', 'title' => 'Analytics', 'attributes' => [], 'inherit' => ['outline' => $source, 'atom' => 'analytics-1']],
        ]], 10));

        $renamed = $this->outlines->rename($source, 'Renamed');
        $head = Yaml::parseFile("{$this->config}/{$child}/page/head.yaml");
        self::assertSame($renamed, $head['atoms'][0]['inherit']['outline'] ?? null);

        $this->outlines->delete($renamed);
        $head = Yaml::parseFile("{$this->config}/{$child}/page/head.yaml");
        self::assertEmpty($head['atoms'][0]['inherit'] ?? null, 'Inheritance from the deleted outline is removed.');
    }

    /**
     * Without a configuration folder of the site, the outlines come from the theme.
     */
    public function testLoadWithoutSiteConfigurationFolder(): void
    {
        $this->deleteFolder($this->config);

        $outlines = (new Outlines($this->genesis))->load();
        self::assertArrayHasKey('default', $outlines->toArray());
        self::assertDirectoryDoesNotExist($this->config, 'Loading does not create the folder.');
    }

    /**
     * @return list<string>
     */
    private function files(string $folder): array
    {
        $files = array_values(array_diff(scandir($folder) ?: [], ['.', '..']));
        sort($files);

        return $files;
    }

    private function deleteFolder(string $folder): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($folder);
    }

    /**
     * @return list<string> ids of the particles of a layout, sorted
     */
    private function particleIds(Layout $layout): array
    {
        $ids = [];
        foreach ($layout->particles(false) as $id => $particle) {
            $ids[] = (string) $id;
        }
        sort($ids);

        return $ids;
    }
}
