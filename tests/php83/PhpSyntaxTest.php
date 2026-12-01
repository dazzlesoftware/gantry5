<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Compiles every PHP file of every platform (shared code, Joomla, WordPress,
 * Grav, phpBB, engines, themes, build tools) with the running PHP version.
 *
 * Catches syntax errors and compile-time deprecations (e.g. implicitly
 * nullable parameters, deprecated casts) per PHP version, including the
 * platform code that cannot run without its CMS. Run the suite on each
 * supported version: bin/test.
 */
final class PhpSyntaxTest extends TestCase
{
    public function testEveryPhpFileCompiles(): void
    {
        $root = dirname(__DIR__, 2);
        $files = $this->phpFiles($root);
        self::assertGreaterThan(1000, count($files), 'The PHP sources were found.');

        $problems = [];
        $checked = 0;
        foreach ($this->batches($files) as $batch) {
            [$output, $exitCode] = $this->lint($batch);

            $passed = substr_count($output, 'No syntax errors detected in ');
            $checked += $passed;
            foreach (preg_split('/\R/', $output) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '' && !str_starts_with($line, 'No syntax errors detected in ') && !str_starts_with($line, 'Errors parsing ')) {
                    $problems[] = str_replace([$root . DIRECTORY_SEPARATOR, $root . '/'], '', $line);
                }
            }
            if ($exitCode !== 0 && $passed === count($batch)) {
                $problems[] = "php -l exited with {$exitCode} for a batch starting with {$batch[0]}";
            }
        }

        self::assertSame([], $problems, 'PHP ' . PHP_VERSION . ' reports problems compiling these files.');
        self::assertSame(count($files), $checked, 'Every file was compiled (none were silently skipped).');
    }

    /**
     * Batches stay well below the Windows process command-line limit (32 767).
     *
     * @param list<string> $files
     * @return list<list<string>>
     */
    private function batches(array $files): array
    {
        $batches = [[]];
        $length = 0;
        foreach ($files as $file) {
            if ($length + strlen($file) > 20000 && $batches[array_key_last($batches)] !== []) {
                $batches[] = [];
                $length = 0;
            }
            $batches[array_key_last($batches)][] = $file;
            $length += strlen($file) + 3;
        }

        return $batches;
    }

    /**
     * Runs php -l without a shell (an argument list), so no command-line length
     * limit of cmd.exe or quoting issue applies.
     *
     * @param list<string> $files
     * @return array{string, int}
     */
    private function lint(array $files): array
    {
        $command = array_merge([PHP_BINARY, '-n', '-d', 'error_reporting=-1', '-d', 'display_errors=1', '-l'], $files);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        self::assertIsResource($process, 'php -l could not be started.');

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [$output, proc_close($process)];
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $root): array
    {
        $files = [];
        foreach (['src', 'platforms', 'engines', 'themes', 'bin', 'tests'] as $folder) {
            // Pruned while walking: temporary test sites (tests/.sites, compiled templates of running
            // tests) appear and disappear while other test runs are going.
            $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $file): bool => !$file->isDir() || !in_array($file->getFilename(), ['.sites', 'node_modules', '.git'], true)
            ));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                // Third-party code, build output and git-ignored build copies are not ours to lint.
                if ($file->getExtension() !== 'php' || preg_match('#/(vendor|node_modules|dist)/|/platforms/[^/]+/[^/]+/src/|\.phar$#', $path)) {
                    continue;
                }
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
