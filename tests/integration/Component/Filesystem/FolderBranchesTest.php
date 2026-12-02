<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Filesystem;

use Genesis\Component\Filesystem\Folder;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Folder helpers: relative paths, recursive listings with filters, copying, moving and deleting
 * folders and files (in the temporary site folder).
 */
final class FolderBranchesTest extends IntegrationTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->site . '/folder';
        foreach (['a/b', 'c'] as $folder) {
            mkdir($this->dir . '/' . $folder, 0777, true);
        }
        file_put_contents($this->dir . '/one.txt', '1');
        file_put_contents($this->dir . '/two.yaml', '2');
        file_put_contents($this->dir . '/.hidden', 'h');
        file_put_contents($this->dir . '/a/three.txt', '3');
        file_put_contents($this->dir . '/a/b/four.yaml', '4');
    }

    /**
     * The newest modification time of anything below the folder.
     */
    public function testLastModifiedFolder(): void
    {
        touch($this->dir . '/one.txt', 1000000000);
        touch($this->dir . '/a/b/four.yaml', 1500000000);
        foreach (['two.yaml', '.hidden', 'a/three.txt', 'a/b', 'a', 'c'] as $path) {
            touch($this->dir . '/' . $path, 1200000000);
        }

        self::assertSame(1500000000, Folder::lastModifiedFolder($this->dir));
    }

    /**
     * Paths below the base become relative, others stay as given (with forward slashes).
     */
    public function testGetRelativePath(): void
    {
        self::assertSame('a/b/c.txt', Folder::getRelativePath('/site/a/b/c.txt', '/site'));
        self::assertSame('a/b/c.txt', Folder::getRelativePath('C:\\site\\a\\\\b\\c.txt', 'C:/site/'));
        self::assertSame('/other/c.txt', Folder::getRelativePath('/other/c.txt', '/site'));
        self::assertSame('src/classes', Folder::getRelativePath(GENESIS_ROOT . '/src/classes'));
    }

    /**
     * Relative paths with "../" between two files.
     */
    public function testGetRelativePathDotDot(): void
    {
        self::assertSame('', Folder::getRelativePathDotDot('/a/b/c.txt', '/a/b/c.txt'));
        self::assertSame('c.txt', Folder::getRelativePathDotDot('/a/b/c.txt', '/a/b/d.txt'));
        self::assertSame('../x/c.txt', Folder::getRelativePathDotDot('/a/x/c.txt', '/a/b/d.txt'));
        self::assertSame('../../c.txt', Folder::getRelativePathDotDot('\\c.txt', '/a/b/d.txt'));
        self::assertSame('sub/c.txt', Folder::getRelativePathDotDot('a/sub/c.txt', 'a/d.txt'));
        // A first segment with a colon is not taken for a scheme or drive.
        self::assertSame('./a:b', Folder::getRelativePathDotDot('a:b', 'file'));
        self::assertSame('./a:b/c', Folder::getRelativePathDotDot('a:b/c', 'file'));
        self::assertSame('a/b:c', Folder::getRelativePathDotDot('a/b:c', 'file'));
        self::assertSame('./', Folder::getRelativePathDotDot('', 'file'));
    }

    /**
     * shift() returns the first folder and leaves the rest in the path, until the path is null
     * (shifting a null path threw a TypeError in trim()).
     */
    public function testShift(): void
    {
        $path = '/a/b/c/';
        self::assertSame('a', Folder::shift($path));
        self::assertSame('b/c', $path);
        self::assertSame('b', Folder::shift($path));
        self::assertSame('c', $path);
        self::assertSame('c', Folder::shift($path));
        self::assertNull($path);
        self::assertNull(Folder::shift($path));
    }

    public function testAllNeedsAPath(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Path doesn't exist.");

        Folder::all(false);
    }

    /**
     * Recursive listing of files and folders (hidden files left out), by level and type.
     */
    public function testAllListsRecursively(): void
    {
        self::assertSame(['a', 'a/b', 'a/b/four.yaml', 'a/three.txt', 'c', 'one.txt', 'two.yaml'], $this->sorted(Folder::all($this->dir)));
        self::assertSame(['a', 'c', 'one.txt', 'two.yaml'], $this->sorted(Folder::all($this->dir, ['levels' => 0])));
        self::assertSame(['a', 'a/b', 'a/three.txt', 'c', 'one.txt', 'two.yaml'], $this->sorted(Folder::all($this->dir, ['levels' => 1])));
        self::assertSame(['a/b/four.yaml', 'a/three.txt', 'one.txt', 'two.yaml'], $this->sorted(Folder::all($this->dir, ['folders' => false])));
        self::assertSame(['a', 'a/b', 'c'], $this->sorted(Folder::all($this->dir, ['files' => false])));
        self::assertSame(['a/b/four.yaml', 'two.yaml'], $this->sorted(Folder::all($this->dir, ['compare' => 'Filename', 'pattern' => '/\.yaml$/'])));
    }

    /**
     * Non-recursive listing of one folder.
     */
    public function testAllListsOneFolder(): void
    {
        self::assertSame(['a', 'c', 'one.txt', 'two.yaml'], $this->sorted(Folder::all($this->dir, ['recursive' => false])));
        self::assertSame(['one.txt', 'two.yaml'], $this->sorted(Folder::all($this->dir, ['recursive' => false, 'folders' => false, 'value' => 'Filename'])));
    }

    /**
     * Keys and values with regular expression and callable filters.
     */
    public function testAllWithKeysAndFilters(): void
    {
        $list = Folder::all($this->dir, [
            'folders' => false,
            'key' => 'SubPathname',
            'value' => 'Filename',
            'filters' => ['key' => '/\.(txt|yaml)$/', 'pre-key' => 'file:', 'value' => '/\..*$/'],
        ]);
        ksort($list);
        self::assertSame(['file:a/b/four' => 'four', 'file:a/three' => 'three', 'file:one' => 'one', 'file:two' => 'two'], $list);

        $list = Folder::all($this->dir, [
            'recursive' => false,
            'files' => false,
            'key' => 'Filename',
            'filters' => [
                'key' => static fn (string $key): string => strtoupper($key),
                'value' => static fn (\SplFileInfo $file): bool => $file->isDir(),
            ],
        ]);
        ksort($list);
        self::assertSame(['A' => true, 'C' => true], $list);
    }

    /**
     * Copying a folder (with an ignore pattern, into a target that partly exists).
     */
    public function testCopy(): void
    {
        $target = $this->site . '/copy/target/';
        mkdir($this->site . '/copy/target/a', 0777, true);

        Folder::copy($this->dir . '/', $target, '#three#');

        self::assertSame(['a', 'a/b', 'a/b/four.yaml', 'c', 'one.txt', 'two.yaml'], $this->sorted(Folder::all($target)));
        self::assertSame('4', file_get_contents($target . 'a/b/four.yaml'));
        self::assertFileExists($this->dir . '/a/three.txt');
    }

    public function testCopyOfAMissingFolderFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot copy non-existing folder.');

        Folder::copy($this->dir . '/missing', $this->site . '/copy');
    }

    /**
     * A file in place of a folder of the copy: the copy fails with the PHP error.
     */
    public function testCopyFailureIsReported(): void
    {
        mkdir($this->site . '/copy');
        file_put_contents($this->site . '/copy/a', 'file in the way');

        try {
            Folder::copy($this->dir, $this->site . '/copy');
            self::fail('The copy did not fail.');
        } catch (\RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
        }
    }

    /**
     * Moving a folder (creating the parent of the target).
     */
    public function testMove(): void
    {
        Folder::move($this->dir . '/a', $this->site . '/moved/deeper/a');

        self::assertDirectoryDoesNotExist($this->dir . '/a');
        self::assertSame('4', file_get_contents($this->site . '/moved/deeper/a/b/four.yaml'));
    }

    public function testMoveOfAMissingFolderFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot move non-existing folder.');

        Folder::move($this->dir . '/missing', $this->site . '/moved');
    }

    /**
     * A folder cannot replace a folder that is not empty.
     */
    public function testMoveFailureIsReported(): void
    {
        try {
            Folder::move($this->dir . '/a', $this->dir);
            self::fail('The move did not fail.');
        } catch (\RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        self::assertDirectoryExists($this->dir . '/a');
    }

    /**
     * Moving a file: renamed in the same file system, copied and removed across stream wrappers.
     */
    public function testMoveFile(): void
    {
        Folder::moveFile($this->dir . '/one.txt', $this->site . '/moved/one.txt');
        self::assertFileDoesNotExist($this->dir . '/one.txt');
        self::assertSame('1', file_get_contents($this->site . '/moved/one.txt'));

        // rename() does not work across wrapper types: the file is copied, then removed.
        Folder::moveFile($this->site . '/moved/one.txt', 'genesis-cache://moved/one.txt');
        self::assertFileDoesNotExist($this->site . '/moved/one.txt');
        self::assertSame('1', file_get_contents($this->site . '/cache/moved/one.txt'));
    }

    public function testMoveFileOfAMissingFileFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot move non-existing file.');

        Folder::moveFile($this->dir . '/missing.txt', $this->site . '/moved.txt');
    }

    /**
     * A file cannot replace a folder.
     */
    public function testMoveFileFailureIsReported(): void
    {
        try {
            Folder::moveFile($this->dir . '/one.txt', $this->dir . '/a');
            self::fail('The move did not fail.');
        } catch (\RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        self::assertFileExists($this->dir . '/one.txt');
    }

    /**
     * Deleting a folder or only its contents; an empty path does nothing.
     */
    public function testDelete(): void
    {
        Folder::delete('');
        self::assertDirectoryExists($this->dir);

        Folder::delete($this->dir . '/a', false);
        self::assertDirectoryExists($this->dir . '/a');
        self::assertSame([], Folder::all($this->dir . '/a'));

        Folder::delete($this->dir);
        self::assertDirectoryDoesNotExist($this->dir);
    }

    /**
     * A symbolic link to a folder is removed, not the folder it points to.
     */
    public function testDeleteRemovesSymbolicLinksOnly(): void
    {
        $link = $this->site . '/link';
        if (!@symlink($this->dir . '/a', $link)) {
            self::markTestSkipped('Symbolic links are not available (Windows without the privilege).');
        }

        Folder::delete($link);

        self::assertFalse(is_link($link));
        self::assertFileExists($this->dir . '/a/three.txt');
    }

    public function testDeleteOfAMissingFolderFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot delete non-existing folder.');

        Folder::delete($this->dir . '/missing');
    }

    /**
     * create() makes nested folders, accepts existing ones and fails below a file.
     */
    public function testCreate(): void
    {
        Folder::create($this->dir . '/new/nested');
        self::assertDirectoryExists($this->dir . '/new/nested');
        Folder::create($this->dir . '/new/nested');
        self::assertDirectoryExists($this->dir . '/new/nested');

        try {
            Folder::create($this->dir . '/one.txt/sub');
            self::fail('A folder was created below a file.');
        } catch (\RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
        }
    }

    /**
     * @param array<int|string,mixed> $list
     * @return array<int,mixed>
     */
    private function sorted(array $list): array
    {
        sort($list);

        return $list;
    }
}
