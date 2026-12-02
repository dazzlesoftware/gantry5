<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Finding the YAML files of the configuration, blueprints and outlines. Paths are
 * reported relative to GENESIS_ROOT (as the stream paths of the platforms).
 */
final class ConfigFileFinderTest extends IntegrationTestCase
{
    private string $rel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rel = substr(str_replace('\\', '/', $this->site), strlen(str_replace('\\', '/', GENESIS_ROOT)) + 1);

        $this->siteFile('one/page.yaml', "a: 1\n");
        $this->siteFile('one/styles.yaml', "a: 1\n");
        $this->siteFile('one/notes.txt', 'ignored');
        $this->siteFile('one/particles/logo.yaml', "a: 1\n");
        $this->siteFile('two/page.yaml', "a: 2\n");
        $this->siteFile('two/extra.yaml', "a: 2\n");
        // Outline folders: <folder>/<name>/<name>.yaml or <folder>/<name>/<lookup>.yaml.
        $this->siteFile('outlines/home/home.yaml', "a: 1\n");
        $this->siteFile('outlines/home/index.yaml', "a: 1\n");
        $this->siteFile('outlines/blog/index.yaml', "a: 1\n");
        $this->siteFile('outlines/file.yaml', "a: 1\n");
    }

    public function testLocateFiles(): void
    {
        $finder = new ConfigFileFinder();
        $files = $finder->locateFiles([$this->site . '/one', $this->site . '/missing']);

        self::assertSame(["{$this->rel}/one", "{$this->rel}/missing"], array_keys($files));
        self::assertSame([], $files["{$this->rel}/missing"]);
        self::assertSame(['page', 'particles/logo', 'styles'], array_keys($files["{$this->rel}/one"]));
        self::assertSame("{$this->rel}/one/particles/logo.yaml", $files["{$this->rel}/one"]['particles/logo']['file']);
        self::assertSame(filemtime($this->site . '/one/page.yaml'), $files["{$this->rel}/one"]['page']['modified']);

        // Levels: only the top folder.
        $files = $finder->setBase('config')->locateFiles([$this->site . '/one'], '|\.yaml$|', 0);
        self::assertSame(['config/page', 'config/styles'], array_keys($files["{$this->rel}/one"]));
    }

    public function testGetFilesGivesTheFirstMatch(): void
    {
        $files = (new ConfigFileFinder())->getFiles([$this->site . '/one', $this->site . '/two', $this->site . '/missing'], '|\.yaml$|', 0);

        self::assertSame(['page', 'styles', 'extra'], array_keys($files));
        self::assertSame("{$this->rel}/one/page.yaml", $files['page']['file']);
        self::assertSame("{$this->rel}/two/extra.yaml", $files['extra']['file']);
    }

    public function testListFiles(): void
    {
        $files = (new ConfigFileFinder())->setBase('')->listFiles([$this->site . '/one', $this->site . '/two', $this->site . '/missing']);

        self::assertSame(['page', 'particles/logo', 'styles', 'extra'], array_keys($files));
        // Every folder that has the file, in order.
        self::assertSame(["{$this->rel}/one/page.yaml", "{$this->rel}/two/page.yaml"], array_keys($files['page']));
        self::assertSame([filemtime($this->site . '/two/extra.yaml')], array_values($files['extra']));
    }

    public function testLocateFileInFolder(): void
    {
        $finder = (new ConfigFileFinder())->setBase('outlines');

        $files = $finder->locateFileInFolder('index', [$this->site . '/outlines', $this->site . '/missing']);
        self::assertSame(['outlines/blog', 'outlines/home'], $this->sortedKeys($files));
        self::assertSame("{$this->rel}/outlines/home/index.yaml", $files['outlines/home']['file']);
        self::assertSame(filemtime($this->site . '/outlines/home/index.yaml'), $files['outlines/home']['modified']);
    }

    public function testLocateInFolders(): void
    {
        $files = (new ConfigFileFinder())->locateInFolders([$this->site . '/outlines/', $this->site . '/missing']);

        self::assertSame(["{$this->rel}/outlines", "{$this->rel}/missing"], array_keys($files));
        // Without a file name: <name>/<name>.yaml.
        self::assertSame(['home'], array_keys($files["{$this->rel}/outlines"]));
        self::assertSame("{$this->rel}/outlines/home/home.yaml", $files["{$this->rel}/outlines"]['home']['file']);
        self::assertSame([], $files["{$this->rel}/missing"]);
    }

    public function testFoldersOutsideTheRoot(): void
    {
        $outside = sys_get_temp_dir() . '/genesis-finder-' . bin2hex(random_bytes(4));
        mkdir($outside . '/home', 0777, true);
        file_put_contents($outside . '/home/home.yaml', "a: 1\n");

        try {
            $outside = str_replace('\\', '/', $outside);
            $files = (new ConfigFileFinder())->locateInFolders([$outside]);

            self::assertSame("{$outside}/home/home.yaml", $files[ltrim($outside, '/')]['home']['file']);
        } finally {
            unlink($outside . '/home/home.yaml');
            rmdir($outside . '/home');
            rmdir($outside);
        }
    }

    public function testRelativeFolders(): void
    {
        $cwd = getcwd();
        chdir(GENESIS_ROOT);

        try {
            $files = (new ConfigFileFinder())->locateFileInFolder('index', [$this->rel . '/outlines']);

            self::assertSame("{$this->rel}/outlines/blog/index.yaml", $files['blog']['file']);
        } finally {
            chdir((string) $cwd);
        }
    }

    public function testLocateFile(): void
    {
        $files = (new ConfigFileFinder())->setBase('config')->locateFile([$this->site . '/one', $this->site . '/two'], 'particles.logo');

        self::assertSame(
            [
                "{$this->rel}/one" => ['config/particles.logo' => ['file' => "{$this->rel}/one/particles/logo.yaml", 'modified' => filemtime($this->site . '/one/particles/logo.yaml')]],
                "{$this->rel}/two" => ['config/particles.logo' => ['file' => "{$this->rel}/two/particles/logo.yaml", 'modified' => 0]],
            ],
            $files
        );
    }

    /**
     * @param array<string, mixed> $array
     * @return list<string>
     */
    private function sortedKeys(array $array): array
    {
        $keys = array_keys($array);
        sort($keys);

        return $keys;
    }
}
