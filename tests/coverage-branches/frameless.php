<?php

declare(strict_types=1);

// Analysis only: how many of the branches Xdebug reports are the fallback that PHP 8.4+ compiles
// for unqualified calls of frameless functions in namespaced code (JMP_FRAMELESS: the namespaced
// function, e.g. Genesis\Component\Url\implode(), is called only if it exists; it never does).
// The fallback block starts at the opcode after JMP_FRAMELESS.
//
// usage: php frameless.php <merged .raw.ser from merge.php>

$merged = unserialize(file_get_contents($argv[1]));

$totals = ['branches' => 0, 'hit' => 0, 'fallback' => 0, 'fallback_hit' => 0];
$perFile = [];
foreach ($merged as $file => $fileData) {
    // Opcodes before optimisation (the same numbering Xdebug sees without opcache).
    $dump = shell_exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=1 -d opcache.opt_debug_level=0x10000 -d display_errors=0 ' . escapeshellarg($file) . ' 2>&1');
    $fallbacks = [];
    $current = null;
    foreach (preg_split('/\R/', (string) $dump) as $line) {
        if (preg_match('/^(\S.*):$/', $line, $m) && !str_starts_with($line, 'LIVE RANGES')) {
            $name = $m[1];
            if (preg_match('/^\{closure:.*:(\d+)\}$/', $name, $c)) {
                $current = 'closure@' . $c[1];
            } else {
                $current = str_replace('::', '->', $name);
            }
            $fallbacks[$current] ??= [];
        } elseif ($current !== null && preg_match('/^(\d{4,}) JMP_FRAMELESS /', $line, $m)) {
            $fallbacks[$current][] = (int) $m[1] + 1;
        }
    }

    foreach ($fileData['functions'] as $fn => $fnData) {
        // Counted like php-code-coverage: methods and functions, not closures or the file body.
        if ($fn === '{main}' || str_starts_with($fn, '{closure')) {
            continue;
        }
        $key = preg_replace('/\{trait-method:.*\}$/', '', $fn);
        $ops = $fallbacks[$key] ?? [];
        if (!isset($fallbacks[$key]) && str_contains($key, '->')) {
            // Trait methods are compiled under the trait's name.
            $method = substr($key, strpos($key, '->'));
            foreach ($fallbacks as $k => $v) {
                if (str_ends_with($k, $method)) {
                    $ops = $v;
                    break;
                }
            }
        }
        foreach ($fnData['branches'] as $opStart => $branch) {
            $totals['branches']++;
            $totals['hit'] += $branch['hit'] ? 1 : 0;
            if (in_array($opStart, $ops, true)) {
                $totals['fallback']++;
                $totals['fallback_hit'] += $branch['hit'] ? 1 : 0;
                $perFile[$file] = ($perFile[$file] ?? 0) + 1;
            }
        }
    }
}

arsort($perFile);
printf("Branches (methods and functions): %d hit of %d = %.2f%%\n", $totals['hit'], $totals['branches'], 100 * $totals['hit'] / $totals['branches']);
printf("JMP_FRAMELESS fallback branches: %d (hit: %d)\n", $totals['fallback'], $totals['fallback_hit']);
$hit = $totals['hit'] - $totals['fallback_hit'];
$all = $totals['branches'] - $totals['fallback'];
printf("Without them: %d hit of %d = %.2f%%\n", $hit, $all, 100 * $hit / $all);
echo "Most in:\n";
foreach (array_slice($perFile, 0, 15, true) as $file => $n) {
    echo "  {$n}\t" . basename(dirname($file)) . '/' . basename($file) . "\n";
}
