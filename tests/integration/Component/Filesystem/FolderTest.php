<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Filesystem;

use Genesis\Component\Filesystem\Folder;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Folder operations of the theme installer, the outline management and the
 * configuration finder, on the temporary site.
 */
final class FolderTest extends IntegrationTestCase
{
    public function testLastModifiedFolder(): void
    {
        $this->siteFile('tree/a.txt', 'a');
        $this->siteFile('tree/sub/b.txt', 'b');
        touch($this->site . '/tree/a.txt', 1000000000);
        touch($this->site . '/tree/sub/b.txt', 1500000000);
        touch($this->site . '/tree/sub', 1200000000);

        self::assertSame(1500000000, Folder::lastModifiedFolder($this->site . '/tree'));
    }

    public function testRelativePaths(): void
    {
        self::assertSame('themes/test/config', Folder::getRelativePath(GENESIS_ROOT . '\\themes//test/config'));
        self::assertSame('/elsewhere/file', Folder::getRelativePath('/elsewhere/file'));
        self::assertSame('b/c', Folder::getRelativePath('/a/b/c', '/a'));
    }

    public function testRelativePathsWithDotDot(): void
    {
        self::assertSame('', Folder::getRelativePathDotDot('/a/b', '/a/b'));
        self::assertSame('c.css', Folder::getRelativePathDotDot('/a/b/c.css', '/a/b/d.css'));
        self::assertSame('../x/c.css', Folder::getRelativePathDotDot('/a/x/c.css', '/a/b/d.css'));
        self::assertSame('../../y/c.css', Folder::getRelativePathDotDot('y/c.css', 'a/b/d.css'));
        self::assertSame('sub/c.css', Folder::getRelativePathDotDot('a\\sub\\c.css', 'a/d.css'));
        // Paths that would look absolute or like a scheme get "./".
        self::assertSame('./c:d', Folder::getRelativePathDotDot('/a/c:d', '/a/b'));
        self::assertSame('./c:d/e', Folder::getRelativePathDotDot('/a/c:d/e', '/a/b'));
        self::assertSame('a/b:c', Folder::getRelativePathDotDot('/x/a/b:c', '/x/f'));
        self::assertSame('./', Folder::getRelativePathDotDot('/a/', '/a/b'));
    }

    /**
     * Regression: the path is null after its last part was shifted; shifting it again
     * failed with a TypeError (trim() of null in a strict types file).
     */
    public function testShift(): void
    {
        $path = '/configurations/default/layout/';
        self::assertSame('configurations', Folder::shift($path));
        self::assertSame('default/layout', $path);
        self::assertSame('default', Folder::shift($path));
        self::assertSame('layout', Folder::shift($path));
        self::assertNull($path);
        self::assertNull(Folder::shift($path));
    }

    public function testAll(): void
    {
        $this->siteFile('all/a.yaml', 'a');
        $this->siteFile('all/b.txt', 'b');
        $this->siteFile('all/.hidden', 'h');
        $this->siteFile('all/sub/c.yaml', 'c');
        $this->siteFile('all/sub/deep/d.yaml', 'd');
        $folder = $this->site . '/all';

        self::assertSame(['a.yaml', 'b.txt', 'sub', 'sub/c.yaml', 'sub/deep', 'sub/deep/d.yaml'], $this->sorted(Folder::all($folder)));
        self::assertSame(['a.yaml', 'b.txt', 'sub'], $this->sorted(Folder::all($folder, ['recursive' => false])));
        self::assertSame(['a.yaml', 'b.txt', 'sub', 'sub/c.yaml', 'sub/deep'], $this->sorted(Folder::all($folder, ['levels' => 1])));
        self::assertSame(['a.yaml', 'b.txt', 'sub/c.yaml', 'sub/deep/d.yaml'], $this->sorted(Folder::all($folder, ['folders' => false])));
        self::assertSame(['sub', 'sub/deep'], $this->sorted(Folder::all($folder, ['files' => false])));
        self::assertSame(['a.yaml', 'sub/c.yaml', 'sub/deep/d.yaml'], $this->sorted(Folder::all($folder, ['compare' => 'Filename', 'pattern' => '/\.yaml$/'])));
        self::assertSame(['a.yaml', 'b.txt', 'sub'], $this->sorted(Folder::all($folder, ['recursive' => false, 'value' => 'Filename'])));

        // Keys and filters (regular expressions or callables).
        $list = Folder::all($folder, [
            'compare' => 'Filename',
            'pattern' => '/\.yaml$/',
            'key' => 'SubPathname',
            'filters' => ['key' => '/\.yaml$/', 'pre-key' => 'cfg/', 'value' => '/^sub\//'],
        ]);
        ksort($list);
        self::assertSame(['cfg/a' => 'a.yaml', 'cfg/sub/c' => 'c.yaml', 'cfg/sub/deep/d' => 'deep/d.yaml'], $list);

        $list = Folder::all($folder, [
            'recursive' => false,
            'files' => false,
            'key' => 'Filename',
            'filters' => ['key' => 'strtoupper', 'value' => static fn (\SplFileInfo $file): string => $file->getType()],
        ]);
        self::assertSame(['SUB' => 'dir'], $list);
    }

    public function testAllNeedsAPath(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Path doesn't exist.");

        Folder::all(realpath($this->site . '/missing'));
    }

    public function testCopy(): void
    {
        $this->siteFile('src/a.txt', 'a');
        $this->siteFile('src/sub/b.txt', 'b');
        $this->siteFile('src/skip/c.txt', 'c');
        mkdir($this->site . '/src/empty');
        mkdir($this->site . '/dst/sub', 0777, true);

        Folder::copy($this->site . '/src/', $this->site . '/dst/', '#^skip#');

        self::assertSame(['a.txt', 'empty', 'sub', 'sub/b.txt'], $this->sorted(Folder::all($this->site . '/dst')));
        self::assertSame('b', file_get_contents($this->site . '/dst/sub/b.txt'));
    }

    public function testCopyFailures(): void
    {
        try {
            Folder::copy($this->site . '/missing', $this->site . '/dst');
            self::fail('Copying a missing folder should fail.');
        } catch (\RuntimeException $e) {
            self::assertSame('Cannot copy non-existing folder.', $e->getMessage());
        }

        // The target has a folder where the source has a file.
        $this->siteFile('src/a.txt', 'a');
        mkdir($this->site . '/dst/a.txt', 0777, true);

        $this->expectException(\RuntimeException::class);
        Folder::copy($this->site . '/src', $this->site . '/dst');
    }

    public function testMove(): void
    {
        $this->siteFile('from/a.txt', 'a');

        Folder::move($this->site . '/from', $this->site . '/new/parent/to');

        self::assertDirectoryDoesNotExist($this->site . '/from');
        self::assertSame('a', file_get_contents($this->site . '/new/parent/to/a.txt'));
    }

    public function testMoveFailures(): void
    {
        try {
            Folder::move($this->site . '/missing', $this->site . '/to');
            self::fail('Moving a missing folder should fail.');
        } catch (\RuntimeException $e) {
            self::assertSame('Cannot move non-existing folder.', $e->getMessage());
        }

        // A folder cannot replace a folder that has files.
        $this->siteFile('from/a.txt', 'a');
        $this->siteFile('to/b.txt', 'b');

        $this->expectException(\RuntimeException::class);
        Folder::move($this->site . '/from', $this->site . '/to');
    }

    public function testMoveFile(): void
    {
        $this->siteFile('a.txt', 'a');

        Folder::moveFile($this->site . '/a.txt', $this->site . '/sub/b.txt');

        self::assertFileDoesNotExist($this->site . '/a.txt');
        self::assertSame('a', file_get_contents($this->site . '/sub/b.txt'));
    }

    public function testMoveFileFailures(): void
    {
        try {
            Folder::moveFile($this->site . '/missing.txt', $this->site . '/b.txt');
            self::fail('Moving a missing file should fail.');
        } catch (\RuntimeException $e) {
            self::assertSame('Cannot move non-existing file.', $e->getMessage());
        }

        // Neither renamed nor copied over a folder.
        $this->siteFile('a.txt', 'a');
        $this->siteFile('target/inside.txt', 'x');

        try {
            Folder::moveFile($this->site . '/a.txt', $this->site . '/target');
            self::fail('Moving a file over a folder should fail.');
        } catch (\RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
        }
        self::assertFileExists($this->site . '/a.txt');
    }

    public function testDelete(): void
    {
        $this->siteFile('del/a.txt', 'a');
        $this->siteFile('del/sub/b.txt', 'b');

        // Only the contents.
        Folder::delete($this->site . '/del', false);
        self::assertDirectoryExists($this->site . '/del');
        self::assertSame([], Folder::all($this->site . '/del'));

        Folder::delete($this->site . '/del');
        self::assertDirectoryDoesNotExist($this->site . '/del');

        // Nothing to delete.
        Folder::delete('');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot delete non-existing folder.');
        Folder::delete($this->site . '/del');
    }

    public function testDeleteRemovesALinkNotItsTarget(): void
    {
        $this->siteFile('target/a.txt', 'a');
        $link = $this->site . '/link';
        if (!@symlink($this->site . '/target', $link)) {
            self::markTestSkipped('Symbolic links cannot be created here (Windows without the privilege).');
        }

        Folder::delete($link);

        self::assertFalse(is_link($link));
        self::assertFileExists($this->site . '/target/a.txt');
    }

    public function testDeleteFailure(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('An open file only blocks its deletion on Windows (elsewhere, failing deletes need another user).');
        }

        $this->siteFile('locked/a.txt', 'a');
        $handle = fopen($this->site . '/locked/a.txt', 'r');

        try {
            Folder::delete($this->site . '/locked');
            self::fail('Deleting a folder with an open file should fail.');
        } catch (\RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
        } finally {
            fclose($handle);
        }
    }

    public function testCreate(): void
    {
        Folder::create($this->site . '/new/deep/folder');
        self::assertDirectoryExists($this->site . '/new/deep/folder');

        // Already there.
        Folder::create($this->site . '/new/deep/folder');
        self::assertDirectoryExists($this->site . '/new/deep/folder');

        // A file in the way.
        $this->siteFile('file', 'x');
        $this->expectException(\RuntimeException::class);
        Folder::create($this->site . '/file/folder');
    }

    /**
     * @param array<int|string, string> $list
     * @return list<string>
     */
    private function sorted(array $list): array
    {
        $list = array_values($list);
        sort($list);

        return $list;
    }
}
