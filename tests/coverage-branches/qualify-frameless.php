<?php

declare(strict_types=1);

// Fully qualifies unqualified calls of frameless functions (in_array(...) -> \in_array(...)) in
// namespaced files. PHP 8.4+ compiles such a call as JMP_FRAMELESS + a fallback that calls the
// namespaced function of that name if one exists: a branch no code can reach (none exists) and a
// run-time check per call. Qualified, the call compiles to the frameless call alone.
// tests/php84/PHP84CompatibilityTest checks src/ with the same list.
//
// usage: php tests/coverage-branches/qualify-frameless.php [folder ...]   (default: src)

require_once dirname(__DIR__) . '/SourceCode.php';

use Genesis\Tests\SourceCode;

$root = dirname(__DIR__, 2);
$folders = array_slice($argv, 1) ?: ['src'];
$changed = 0;
foreach ($folders as $folder) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php' || preg_match('#[/\\\\](vendor|node_modules)[/\\\\]#', $file->getPathname())) {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        $calls = SourceCode::unqualifiedFramelessCalls(token_get_all($source));
        if ($calls === []) {
            continue;
        }
        $tokens = token_get_all($source);
        foreach ($calls as $index) {
            $tokens[$index][1] = '\\' . $tokens[$index][1];
        }
        file_put_contents($file->getPathname(), implode('', array_map(static fn ($t): string => is_array($t) ? $t[1] : $t, $tokens)));
        $changed += count($calls);
        echo count($calls), "\t", substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1), "\n";
    }
}
echo "{$changed} calls qualified\n";
