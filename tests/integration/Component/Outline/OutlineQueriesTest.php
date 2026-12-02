<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Outline;

use Genesis\Component\Layout\Layout;
use Genesis\Framework\Outlines;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Questions the administration asks about the outlines (Genesis\Component\Outline\OutlineCollection):
 * which outlines have a section, particle or atom, which inherit from an outline, and the
 * errors of the outline actions. With a real theme's presets; outlines are written to the
 * temporary site.
 */
final class OutlineQueriesTest extends IntegrationTestCase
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

    public function testListsAndFilters(): void
    {
        $this->outlines->create('about', 'About', 'home');

        self::assertSame($this->outlines, $this->outlines->all());
        self::assertSame(['default', '_body_only', '_error', '_offline', 'about'], array_keys($this->outlines->toArray()));
        self::assertSame(['_body_only', '_error', '_offline'], array_keys($this->outlines->copy()->system()->toArray()));
        self::assertSame(['about'], array_keys($this->outlines->copy()->user()->toArray()));
        self::assertSame(['default', 'about'], array_keys($this->outlines->copy()->filter(['about', 'default'])->toArray()));
        self::assertCount(5, $this->outlines->copy()->filter(null));
        self::assertSame('About', $this->outlines->name('about'));
        self::assertNull($this->outlines->name(null));
        self::assertNull($this->outlines->name('missing'));
        self::assertSame('missing', $this->outlines->title('missing'));
        self::assertTrue($this->outlines->canDuplicate('about'));
        self::assertFalse($this->outlines->canDuplicate('missing'));
        self::assertSame('about', $this->outlines->preset('about'));
        self::assertSame('home', $this->outlines->layoutPreset('about')['name']);
        self::assertInstanceOf(Layout::class, $this->outlines->layout('about'));
    }

    public function testInheritedSectionsAndParticles(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->duplicate($source, 'Child', true);
        $section = (string) array_key_first(Layout::index($source)['sections']);
        $particles = Layout::index($source)['particles'];
        $particle = (string) array_key_first($particles);
        $particleId = (string) array_key_first($particles[$particle]);

        // An outline that cannot be read (no layout, no preset of its name) is skipped.
        $this->outlines['unreadable'] = 'Unreadable';

        $withSection = $this->outlines->getOutlinesWithSection($section);
        self::assertArrayHasKey($source, $withSection);
        self::assertArrayHasKey($child, $withSection);
        self::assertArrayNotHasKey('unreadable', $withSection);
        $own = $this->outlines->getOutlinesWithSection($section, false);
        self::assertArrayHasKey($source, $own);
        self::assertArrayNotHasKey($child, $own, 'The child inherits the section.');

        self::assertArrayHasKey($child, $this->outlines->getOutlinesWithParticle($particle));
        self::assertArrayNotHasKey($child, $this->outlines->getOutlinesWithParticle($particle, false), 'The child inherits the particle.');
        self::assertArrayHasKey($source, $this->outlines->getOutlinesWithParticle($particle, false));
        self::assertArrayNotHasKey('unreadable', $this->outlines->getOutlinesWithParticle($particle));

        $instances = $this->outlines->getParticleInstances($source, $particle);
        self::assertArrayHasKey($particleId, $instances);
        self::assertSame($particle, $instances[$particleId]->subtype);
        self::assertIsObject($instances[$particleId]->block);
        self::assertNotSame([], $this->outlines->getParticleInstances($child, $particle));
        self::assertSame([], $this->outlines->getParticleInstances($child, $particle, false));

        // Inheritance in both directions, for the outline or for some of its elements.
        self::assertArrayHasKey($child, $this->outlines->getInheritingOutlines($source, $section));
        self::assertSame([], $this->outlines->getInheritingOutlines($source, 'no-such-element'));
        self::assertSame([$source => 'Source'], $this->outlines->getInheritedOutlines($child));
        self::assertSame([], $this->outlines->getInheritedOutlines('unreadable'));
    }

    /**
     * Regression: getInheritedOutlines() with element ids used the id as an index of the
     * list of inherited elements and failed with a TypeError.
     */
    public function testInheritedOutlinesOfSomeElements(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->duplicate($source, 'Child', true);
        $section = (string) array_key_first(Layout::index($child)['inherit'][$source]);

        self::assertSame([$source => 'Source'], $this->outlines->getInheritedOutlines($child, $section));
        self::assertSame([$source => 'Source'], $this->outlines->getInheritedOutlines($child, [$section, 'other']));
        self::assertSame([], $this->outlines->getInheritedOutlines($child, 'no-such-element'));
    }

    public function testAtomsAndTheirInheritance(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        $child = $this->outlines->create('child', 'Child', 'home');
        $this->siteFile("theme/config/{$source}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-1', 'type' => 'analytics', 'title' => 'Analytics', 'attributes' => ['enabled' => '1']],
        ]], 10));
        $this->siteFile("theme/config/{$child}/page/head.yaml", Yaml::dump(['atoms' => [
            ['id' => 'analytics-2', 'type' => 'analytics', 'title' => 'Analytics', 'inherit' => ['outline' => $source, 'atom' => 'analytics-1']],
            ['type' => 'analytics', 'title' => 'Without an id'],
        ]], 10));

        self::assertSame([$source => 'Source', $child => 'Child'], $this->outlines->getOutlinesWithAtom('analytics'));
        self::assertSame([$source => 'Source'], $this->outlines->getOutlinesWithAtom('analytics', false));
        self::assertSame([], $this->outlines->getOutlinesWithAtom('custom'));
        self::assertSame(['analytics-2'], array_keys($this->outlines->getAtomInstances($child, 'analytics')));
        self::assertSame([], $this->outlines->getAtomInstances($child, 'analytics', false));

        self::assertSame([$child => 'Child'], $this->outlines->getInheritingOutlinesWithAtom($source));
        self::assertSame([$child => 'Child'], $this->outlines->getInheritingOutlinesWithAtom($source, 'analytics-1'));
        self::assertSame([], $this->outlines->getInheritingOutlinesWithAtom($source, 'analytics-9'));

        // Renaming updates the atoms inheriting from the outline; deleting removes their inheritance.
        $renamed = $this->outlines->rename($source, 'Renamed');
        $head = Yaml::parseFile("{$this->config}/{$child}/page/head.yaml");
        self::assertSame($renamed, $head['atoms'][0]['inherit']['outline']);

        $this->outlines->delete($renamed);
        $head = Yaml::parseFile("{$this->config}/{$child}/page/head.yaml");
        self::assertArrayNotHasKey('inherit', $head['atoms'][0]);
    }

    public function testRenamingKeepingTheFolderOnlyChangesTheTitle(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');

        self::assertSame('source', $this->outlines->rename($source, 'SOURCE'));
        self::assertSame('SOURCE', $this->outlines->title('source'));
        self::assertDirectoryExists("{$this->config}/source");
    }

    public function testActionErrors(): void
    {
        $this->assertOutlineError(400, 'Outline needs a name', fn () => $this->outlines->create('!!!', ''));
        $this->assertOutlineError(400, 'Outline "missing" cannot be duplicated.', fn () => $this->outlines->duplicate('missing'));
        $this->assertOutlineError(400, 'Outline "default" cannot be renamed.', fn () => $this->outlines->rename('default', 'Other'));
        $this->assertOutlineError(404, 'Outline not found', fn () => $this->outlines->rename('missing', 'Other'));
        $this->assertOutlineError(404, 'Outline not found', fn () => $this->outlines->delete('missing'));
    }

    public function testDuplicatingTheBaseOutline(): void
    {
        $copy = $this->outlines->duplicate('default');

        // Without a title: "Untitled".
        self::assertSame('untitled', $copy);
        self::assertSame('Untitled', $this->outlines->title($copy));
        self::assertFileExists("{$this->config}/{$copy}/layout.yaml");
    }

    public function testRenamingAFolderThatCannotBeMoved(): void
    {
        $source = $this->outlines->create('source', 'Source', 'home');
        // An open file in the folder: Windows does not move it.
        $handle = fopen($this->config . '/' . $source . '/layout.yaml', 'rb');

        try {
            if (PHP_OS_FAMILY !== 'Windows') {
                fclose($handle);
                self::markTestSkipped('Only Windows keeps open files from being moved.');
            }
            $this->assertOutlineError(500, 'Renaming outline failed.', fn () => $this->outlines->rename($source, 'Target'));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    public function testLoadingFromTheThemeConfiguration(): void
    {
        // Without a site folder the outlines are read through the stream (theme folders).
        rmdir($this->config . '/default');
        $outlines = (new Outlines($this->genesis))->load('genesis-config://default');

        self::assertSame(['default', '_body_only', '_error', '_offline'], array_keys($outlines->toArray()), 'No outline folders (with an index.yaml) there.');
    }

    private function assertOutlineError(int $code, string $message, \Closure $action): void
    {
        try {
            $action();
            self::fail("Expected: {$message}");
        } catch (\RuntimeException $e) {
            self::assertSame($message, $e->getMessage());
            self::assertSame($code, $e->getCode());
        }
    }
}
