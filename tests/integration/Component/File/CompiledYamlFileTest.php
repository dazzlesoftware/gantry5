<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\File;

use Genesis\Component\File\CompiledYamlFile;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Compiled YAML files (configuration, layouts, outline indexes) are cached as PHP.
 * Regression: the cache was only checked against the file time, which has a one-second
 * resolution, so a file saved twice within a second (renaming an outline rewrites the
 * indexes of the outlines inheriting from it) kept its old contents.
 */
final class CompiledYamlFileTest extends IntegrationTestCase
{
    public function testAFileChangedWithinTheSameSecondIsReadAgain(): void
    {
        $file = $this->siteFile('theme/config/test/index.yaml', "inherit: source\n");
        touch($file, time());
        self::assertSame(['inherit' => 'source'], $this->read($file));

        // Same time, other contents: once with another size, once with the same size.
        foreach (["inherit: renamed_source\n", "inherit: rexamed_source\n"] as $contents) {
            $time = filemtime($file);
            file_put_contents($file, $contents);
            touch($file, $time);
            self::assertSame(['inherit' => trim(substr($contents, 9))], $this->read($file), 'Changed contents are read.');
        }
    }

    public function testUnchangedFilesComeFromTheCache(): void
    {
        $file = $this->siteFile('theme/config/test/index.yaml', "name: cached\n");
        touch($file, time() - 60);
        self::assertSame(['name' => 'cached'], $this->read($file));

        $cached = glob(CompiledYamlFile::$defaultCachePath . '/*.php') ?: [];
        self::assertCount(1, $cached, 'The compiled file was written.');
        $compiled = include $cached[0];
        self::assertArrayNotHasKey('checksum', $compiled, 'Old files are validated by time and size only.');
        self::assertSame(filesize($file), $compiled['size']);
    }

    /**
     * Regression (found by the admin tests on Windows): when the YAML could not be decoded, the
     * cache file stayed open and locked, so its folder could not be removed in the same process.
     */
    public function testAFileThatCannotBeDecodedLeavesNoOpenCacheFile(): void
    {
        $file = $this->siteFile('theme/config/test/index.yaml', "name: [unclosed\n");
        touch($file, time() - 60);

        try {
            $this->read($file);
            self::fail('Invalid YAML fails.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Failed to read index.yaml', $e->getMessage());
        }

        $cached = glob(CompiledYamlFile::$defaultCachePath . '/*.php') ?: [];
        self::assertCount(1, $cached, 'The cache file was opened for writing.');
        $moved = $cached[0] . '.moved';
        self::assertTrue(@rename($cached[0], $moved), 'The cache file is closed (an open file cannot be renamed on Windows).');
        // Another process can lock it: the lock was released.
        $handle = fopen($moved, 'rb+');
        self::assertTrue(flock($handle, LOCK_EX | LOCK_NB), 'The cache file is not locked.');
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    private function read(string $filename): array
    {
        $file = CompiledYamlFile::instance($filename);
        $data = (array) $file->content();
        $file->free();

        return $data;
    }
}
