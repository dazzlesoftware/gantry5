<?php

declare(strict_types=1);

// Merges the raw Xdebug dumps written by tests/coverage-branches/prepend.php (any number of
// processes) and reports line + branch coverage of src/classes with php-code-coverage
// (the copy inside tests/phpunit.phar). Files no test loaded are added with zero hits.
//
// usage: XDEBUG_MODE=coverage php -d memory_limit=-1 merge.php <raw dir> <out prefix>
//   <out prefix>.tsv        per file: branches executed/executable, lines executed/executable
//   <out prefix>.gaps.txt   per function: unhit branches (start line .. end line)
//   <out prefix>.txt        php-code-coverage text report

use PHPUnitPHAR\SebastianBergmann\CodeCoverage\CodeCoverage;
use PHPUnitPHAR\SebastianBergmann\CodeCoverage\Driver\Selector;
use PHPUnitPHAR\SebastianBergmann\CodeCoverage\Filter;
use PHPUnitPHAR\SebastianBergmann\CodeCoverage\Node\File;
use PHPUnitPHAR\SebastianBergmann\CodeCoverage\RawCodeCoverageData;
use PHPUnitPHAR\SebastianBergmann\CodeCoverage\Report\Text;

$root = str_replace('/', '\\', dirname(__DIR__, 2));
require $root . '\\tests\\phpunit.phar';

[$rawDir, $outPrefix] = [$argv[1], $argv[2]];

$merged = [];
foreach (glob($rawDir . '/*.ser') as $dump) {
    $data = unserialize(file_get_contents($dump));
    if (!is_array($data)) {
        fwrite(STDERR, "Unreadable dump: {$dump}\n");
        continue;
    }
    foreach ($data as $file => $fileData) {
        $file = str_replace('/', '\\', $file);
        if (!isset($merged[$file])) {
            $merged[$file] = $fileData;
            continue;
        }
        $m = &$merged[$file];
        foreach ($fileData['lines'] as $line => $flag) {
            $m['lines'][$line] = max($m['lines'][$line] ?? $flag, $flag);
        }
        foreach ($fileData['functions'] as $fn => $fnData) {
            if (!isset($m['functions'][$fn])) {
                $m['functions'][$fn] = $fnData;
                continue;
            }
            // The opcode numbers (branch ids) of the same function can differ between processes
            // (constants known at compile time or not): match branches and paths by position.
            if (count($fnData['branches']) !== count($m['functions'][$fn]['branches']) || count($fnData['paths']) !== count($m['functions'][$fn]['paths'])) {
                fwrite(STDERR, sprintf("Different branch structure: %s %s %d/%d %d/%d\n", $file, $fn, count($fnData['branches']), count($m['functions'][$fn]['branches']), count($fnData['paths']), count($m['functions'][$fn]['paths'])));
                continue;
            }
            $ids = array_keys($m['functions'][$fn]['branches']);
            foreach (array_values($fnData['branches']) as $pos => $branch) {
                $mb = &$m['functions'][$fn]['branches'][$ids[$pos]];
                $mb['hit'] = (int) ($mb['hit'] || $branch['hit']);
                $outKeys = array_keys($mb['out_hit']);
                foreach (array_values($branch['out_hit']) as $k => $hit) {
                    if (isset($outKeys[$k])) {
                        $mb['out_hit'][$outKeys[$k]] = (int) ($mb['out_hit'][$outKeys[$k]] || $hit);
                    }
                }
                unset($mb);
            }
            $pathIds = array_keys($m['functions'][$fn]['paths']);
            foreach (array_values($fnData['paths']) as $pos => $path) {
                $mp = &$m['functions'][$fn]['paths'][$pathIds[$pos]];
                $mp['hit'] = (int) (($mp['hit'] ?? 0) || $path['hit']);
                unset($mp);
            }
        }
        unset($m);
    }
}

// Files no test loaded: compile them in a child process and zero every hit.
$all = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '\\src\\classes', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'php') {
        $all[] = str_replace('/', '\\', $f->getPathname());
    }
}
foreach ($all as $file) {
    if (isset($merged[$file]) || getenv('COV_SKIP_UNLOADED')) {
        continue;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'cov');
    $cmd = escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 ' . escapeshellarg(__DIR__ . '/unloaded.php') . ' ' . escapeshellarg($file) . ' ' . escapeshellarg($tmp);
    shell_exec($cmd);
    $data = @unserialize((string) file_get_contents($tmp));
    @unlink($tmp);
    if (!is_array($data) || !isset($data[$file])) {
        fwrite(STDERR, "Could not compile unloaded file {$file}\n");
        continue;
    }
    $fileData = $data[$file];
    foreach ($fileData['lines'] as $line => $flag) {
        $fileData['lines'][$line] = $flag === 1 ? -1 : $flag;
    }
    foreach ($fileData['functions'] as $fn => &$fnData) {
        foreach ($fnData['branches'] as &$b) {
            $b['hit'] = 0;
            $b['out_hit'] = array_map(static fn () => 0, $b['out_hit']);
        }
        unset($b);
        foreach ($fnData['paths'] as &$p) {
            $p['hit'] = 0;
        }
        unset($p);
    }
    unset($fnData);
    fwrite(STDERR, "Not loaded by any test: {$file}\n");
    $merged[$file] = $fileData;
}

// Gaps from the raw data (what Xdebug reports, before php-code-coverage's filters).
$gaps = '';
foreach ($merged as $file => $fileData) {
    foreach ($fileData['functions'] as $fn => $fnData) {
        $miss = [];
        foreach ($fnData['branches'] as $b) {
            if (!$b['hit']) {
                $miss[] = $b['line_start'] . ($b['line_end'] !== $b['line_start'] ? '-' . $b['line_end'] : '');
            }
        }
        if ($miss) {
            $gaps .= sprintf("%d/%d\t%s\t%s\t%s\n", count($miss), count($fnData['branches']), substr($file, strlen($root) + 1), $fn, implode(',', $miss));
        }
    }
}
file_put_contents($outPrefix . '.gaps.txt', $gaps);
file_put_contents($outPrefix . '.raw.ser', serialize($merged));

$filter = new Filter();
$filter->includeFiles($all);
$coverage = new CodeCoverage((new Selector())->forLineAndPathCoverage($filter), $filter);
$coverage->append(RawCodeCoverageData::fromXdebugWithPathCoverage($merged), 'merged');

$report = $coverage->getReport();
$tsv = "file\tbranches_hit\tbranches\tlines_hit\tlines\n";
foreach ($report as $node) {
    if ($node instanceof File) {
        $tsv .= implode("\t", [
            substr($node->pathAsString(), strlen($root) + 1),
            $node->numberOfExecutedBranches(), $node->numberOfExecutableBranches(),
            $node->numberOfExecutedLines(), $node->numberOfExecutableLines(),
        ]) . "\n";
    }
}
file_put_contents($outPrefix . '.tsv', $tsv);
file_put_contents($outPrefix . '.txt', (new Text(50, 90, false, false))->process($coverage, false));
printf(
    "Branches %d/%d = %.2f%%  Paths %d/%d  Lines %d/%d = %.2f%%\n",
    $report->numberOfExecutedBranches(), $report->numberOfExecutableBranches(),
    100 * $report->numberOfExecutedBranches() / max(1, $report->numberOfExecutableBranches()),
    $report->numberOfExecutedPaths(), $report->numberOfExecutablePaths(),
    $report->numberOfExecutedLines(), $report->numberOfExecutableLines(),
    100 * $report->numberOfExecutedLines() / max(1, $report->numberOfExecutableLines())
);
