<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Finding configuration and blueprint files (Genesis\Component\Config\ConfigFileFinder):
 * keys (with a base and without the pattern), file paths relative to the Genesis root,
 * modification times, overrides between folders and missing folders.
 */
final class ConfigFileFinderBranchesTest extends IntegrationTestCase
{
    private string $a;
    private string $b;
    private string $relA;
    private string $relB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siteFile('a/page.yaml', "x: 1\n");
        $this->siteFile('a/styles/base.yaml', "y: 1\n");
        $this->siteFile('a/readme.txt', 'not yaml');
        $this->siteFile('b/page.yaml', "x: 2\n");
        $this->siteFile('b/other.yaml', "z: 1\n");

        $this->a = $this->site . '/a';
        $this->b = $this->site . '/b';
        $root = str_replace('\\', '/', GENESIS_ROOT);
        $this->relA = ltrim(substr(str_replace('\\', '/', $this->a), strlen($root)), '/');
        $this->relB = ltrim(substr(str_replace('\\', '/', $this->b), strlen($root)), '/');
    }

    /**
     * locateFiles(): every matching file of every folder, keyed by folder, then by name.
     */
    public function testLocateFiles(): void
    {
        $files = (new ConfigFileFinder())->locateFiles([$this->a, $this->b, $this->site . '/missing']);

        self::assertSame([$this->relA, $this->relB, $this->relMissing()], array_keys($files));
        self::assertSame(['page', 'styles/base'], array_keys($files[$this->relA]), 'Sorted, without the extension; other files are ignored.');
        self::assertSame("{$this->relA}/styles/base.yaml", $files[$this->relA]['styles/base']['file']);
        self::assertSame(filemtime($this->a . '/page.yaml'), $files[$this->relA]['page']['modified']);
        self::assertSame([], $files[$this->relMissing()], 'A missing folder has no files.');

        $files = (new ConfigFileFinder())->setBase('particles')->locateFiles([$this->a], '|\.yaml$|', 0);
        self::assertSame(['particles/page'], array_keys($files[$this->relA]), 'With a base and no subfolders.');

        $files = (new ConfigFileFinder())->setBase('')->locateFiles([$this->a]);
        self::assertSame(['page', 'styles/base'], array_keys($files[$this->relA]), 'An empty base adds nothing.');
    }

    /**
     * getFiles(): the files of all folders in one list; the first folder wins.
     */
    public function testGetFiles(): void
    {
        $files = (new ConfigFileFinder())->getFiles([$this->a, $this->b, $this->site . '/missing']);

        self::assertSame(['page', 'styles/base', 'other'], array_keys($files));
        self::assertSame("{$this->relA}/page.yaml", $files['page']['file'], 'The first folder overrides the next ones.');
        self::assertSame("{$this->relB}/other.yaml", $files['other']['file']);
    }

    /**
     * listFiles(): all files of every folder with their modification time.
     */
    public function testListFiles(): void
    {
        $files = (new ConfigFileFinder())->listFiles([$this->a, $this->b, $this->site . '/missing']);

        ksort($files);
        self::assertSame(['other', 'page', 'styles/base'], array_keys($files));
        self::assertSame([
            "{$this->relA}/page.yaml" => filemtime($this->a . '/page.yaml'),
            "{$this->relB}/page.yaml" => filemtime($this->b . '/page.yaml'),
        ], $files['page'], 'Both locations of the file.');
        self::assertSame([], (new ConfigFileFinder())->listFiles([$this->site . '/missing']));
    }

    /**
     * locateFile(): one file in every folder, modified 0 when it does not exist there.
     */
    public function testLocateFile(): void
    {
        $files = (new ConfigFileFinder())->setBase('theme')->locateFile([$this->a, $this->b], 'styles.base');

        self::assertSame([
            $this->relA => ['theme/styles.base' => ['file' => "{$this->relA}/styles/base.yaml", 'modified' => filemtime($this->a . '/styles/base.yaml')]],
            $this->relB => ['theme/styles.base' => ['file' => "{$this->relB}/styles/base.yaml", 'modified' => 0]],
        ], $files);

        $files = (new ConfigFileFinder())->locateFile([$this->a], 'readme', '.txt');
        self::assertSame("{$this->relA}/readme.txt", $files[$this->relA]['readme']['file'], 'Another extension.');
        self::assertGreaterThan(0, $files[$this->relA]['readme']['modified']);
    }

    /**
     * locateFileInFolder() and locateInFolders(): subfolders that contain the file (by default
     * a file named as the folder), in folders below the Genesis root or anywhere else.
     */
    public function testLocateInFolders(): void
    {
        $this->siteFile('outlines/home/page.yaml', "x: 1\n");
        $this->siteFile('outlines/home/home.yaml', "x: 1\n");
        $this->siteFile('outlines/blog/home.yaml', "x: 1\n");
        $this->siteFile('outlines/file.yaml', "x: 1\n");
        $outlines = $this->site . '/outlines';
        $rel = ltrim(substr(str_replace('\\', '/', $outlines), strlen(str_replace('\\', '/', GENESIS_ROOT))), '/');

        $finder = new ConfigFileFinder();
        $page = $finder->locateFileInFolder('page', [$outlines . '/', $this->site . '/missing']);
        self::assertSame(['home' => ['file' => "{$rel}/home/page.yaml", 'modified' => filemtime($outlines . '/home/page.yaml')]], $page);

        $own = $finder->locateInFolders([$outlines]);
        self::assertSame([$rel], array_keys($own));
        self::assertSame(['home'], array_keys($own[$rel]), 'Without a name: the file named as the folder.');

        $named = $finder->locateInFolders([$outlines], 'home');
        ksort($named[$rel]);
        self::assertSame(['blog', 'home'], array_keys($named[$rel]));

        // A folder outside the Genesis root keeps its full path.
        $outside = str_replace('\\', '/', sys_get_temp_dir()) . '/genesis-finder-' . bin2hex(random_bytes(4));
        mkdir($outside . '/one', 0777, true);
        file_put_contents($outside . '/one/one.yaml', "x: 1\n");
        try {
            $found = (new ConfigFileFinder())->setBase('base')->locateInFolders([$outside]);
            self::assertSame([$outside => ['base/one' => ['file' => "{$outside}/one/one.yaml", 'modified' => filemtime($outside . '/one/one.yaml')]]], $found);
        } finally {
            unlink($outside . '/one/one.yaml');
            rmdir($outside . '/one');
            rmdir($outside);
        }

        // The Genesis root itself: paths relative to it.
        self::assertSame(['' => []], (new ConfigFileFinder())->locateInFolders([GENESIS_ROOT], 'genesis-no-such-file'));

        // A relative folder (below the current directory): the path is the folder.
        $cwd = getcwd();
        chdir($this->site);
        try {
            $found = (new ConfigFileFinder())->locateInFolders(['outlines']);
            self::assertSame(['outlines' => ['home' => ['file' => 'outlines/home/home.yaml', 'modified' => filemtime($outlines . '/home/home.yaml')]]], $found);
        } finally {
            chdir($cwd);
        }
    }

    private function relMissing(): string
    {
        return ltrim(substr(str_replace('\\', '/', $this->site . '/missing'), strlen(str_replace('\\', '/', GENESIS_ROOT))), '/');
    }
}
