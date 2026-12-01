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
