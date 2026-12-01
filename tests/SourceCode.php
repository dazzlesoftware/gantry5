<?php

declare(strict_types=1);

namespace Genesis\Tests;

/**
 * Token-based scanner for the PHP version checks (tests/php84, tests/php85).
 *
 * Works on PHP tokens, not text, so comments, strings and method names never
 * match a function name. Scans the maintained code of every platform; not
 * third-party libraries, build output or git-ignored build copies.
 */
final class SourceCode
{
    /** @var list<string>|null repository-relative paths */
    private static ?array $files = null;

    /**
     * Tokens per file, one file at a time (all files together would not fit in memory).
     *
     * @param list<string> $needles only files containing one of these texts (case-insensitive); tokenizing is the slow part
     * @return \Generator<string, list<array{0:int|string,1:string,2:int}|string>> repository-relative path => tokens
     */
    public static function tokens(array $needles = []): \Generator
    {
        $root = dirname(__DIR__);
        foreach (self::files() as $file) {
            $source = (string) file_get_contents($root . '/' . $file);
            if ($needles !== [] && !array_filter($needles, static fn (string $needle): bool => stripos($source, rtrim($needle, '_')) !== false)) {
                continue;
            }
            yield $file => token_get_all($source);
        }
    }

    /**
     * @return list<string>
     */
    public static function files(): array
    {
        if (self::$files !== null) {
            return self::$files;
        }

        $root = str_replace('\\', '/', dirname(__DIR__));
        self::$files = [];
        foreach (['bin', 'engines', 'platforms', 'src', 'themes'] as $folder) {
            // Do not descend into third-party code, build output or git-ignored build copies.
            $directories = new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $file) use ($root): bool {
                    if (!$file->isDir()) {
                        return $file->getExtension() === 'php';
                    }
                    $path = str_replace('\\', '/', $file->getPathname()) . '/';

                    return !preg_match('#/(vendor|node_modules|dist|compat)/$|^' . preg_quote($root, '#') . '/platforms/[^/]+/[^/]+/src/$#', $path);
                }
            );
            foreach (new \RecursiveIteratorIterator($directories) as $file) {
                if (!$file->isFile() || $file->isLink()) {
                    continue; // e.g. development links to engines/ (scanned in place)
                }
                self::$files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
            }
        }
        sort(self::$files);

        return self::$files;
    }

    /**
     * Calls of global functions, with their argument count.
     *
     * @param list<string> $names lower case function names
     * @return list<array{file: string, line: int, function: string, arguments: int}>
     */
    public static function functionCalls(array $names): array
    {
        $found = [];
        foreach (self::tokens($names) as $file => $tokens) {
            $count = count($tokens);
            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];
                if (!is_array($token) || !in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                    continue;
                }
                $name = strtolower(ltrim($token[1], '\\'));
                if (!in_array($name, $names, true) || self::next($tokens, $i) !== '(') {
                    continue;
                }
                // Not a method, a static call or a declaration.
                $previous = self::previous($tokens, $i);
                if (in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
                    continue;
                }
                $found[] = ['file' => $file, 'line' => $token[2], 'function' => $name, 'arguments' => self::argumentCount($tokens, $i)];
            }
        }

        return $found;
    }

    /**
     * Calls of methods with these names (->name( or ::name().
     *
     * @param list<string> $names lower case method names
     * @return list<string> "file:line method"
     */
    public static function methodCalls(array $names): array
    {
        $found = [];
        foreach (self::tokens($names) as $file => $tokens) {
            foreach ($tokens as $i => $token) {
                if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), $names, true)
                    && in_array(self::previous($tokens, $i), [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)
                    && self::next($tokens, $i) === '(') {
                    $found[] = "{$file}:{$token[2]} {$token[1]}()";
                }
            }
        }

        return $found;
    }

    /**
     * Uses of these constants (global or class constants, e.g. "E_STRICT", "PDO::MYSQL_ATTR_").
     * A name ending in "_" matches every constant with that prefix.
     *
     * @param list<string> $names
     * @return list<string> "file:line name"
     */
    public static function constants(array $names): array
    {
        $found = [];
        $needles = array_map(static fn (string $name): string => str_contains($name, '::') ? substr($name, strpos($name, '::') + 2) : $name, $names);
        foreach (self::tokens($needles) as $file => $tokens) {
            foreach ($tokens as $i => $token) {
                if (!is_array($token) || $token[0] !== T_STRING) {
                    continue;
                }
                $name = $token[1];
                $previous = self::previous($tokens, $i);
                if ($previous === T_DOUBLE_COLON) {
                    $class = self::previousToken($tokens, self::previousIndex($tokens, $i));
                    $name = ltrim(is_array($class) ? $class[1] : '', '\\') . '::' . $name;
                } elseif (in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_CONST, T_FUNCTION], true) || self::next($tokens, $i) === '(') {
                    continue;
                }
                foreach ($names as $wanted) {
                    if ($name === $wanted || (str_ends_with($wanted, '_') && str_starts_with($name, $wanted))) {
                        $found[] = "{$file}:{$token[2]} {$name}";
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Tokens of these types (e.g. casts), with their text.
     *
     * @param callable(array{0:int|string,1:string,2:int}|string): bool $match
     * @param list<string> $needles only scan files containing one of these texts
     * @return list<string> "file:line text"
     */
    public static function find(callable $match, array $needles = []): array
    {
        $found = [];
        foreach (self::tokens($needles) as $file => $tokens) {
            $line = 1;
            foreach ($tokens as $token) {
                if (is_array($token)) {
                    $line = $token[2];
                }
                if ($match($token)) {
                    $found[] = $file . ':' . $line . ' ' . trim(is_array($token) ? $token[1] : $token);
                }
            }
        }

        return $found;
    }

    /**
     * @param list<array{0:int|string,1:string,2:int}|string> $tokens
     */
    private static function argumentCount(array $tokens, int $index): int
    {
        $count = count($tokens);
        $depth = 0;
        $arguments = 0;
        $empty = true;
        for ($i = $index + 1; $i < $count; $i++) {
            $text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
            if (in_array($text, ['(', '[', '{'], true) || (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                if ($depth === 1) {
                    continue;
                }
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;
                if ($depth === 0) {
                    return $empty ? 0 : $arguments + 1;
                }
            } elseif ($text === ',' && $depth === 1) {
                $arguments++;
                continue;
            }
            if ($depth >= 1 && (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) {
                $empty = false;
            }
        }

        return $arguments;
    }

    /**
     * @param list<array{0:int|string,1:string,2:int}|string> $tokens
     */
    private static function next(array $tokens, int $index): string|int|null
    {
        for ($i = $index + 1, $count = count($tokens); $i < $count; $i++) {
            if (!is_array($tokens[$i])) {
                return $tokens[$i];
            }
            if (!in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $tokens[$i][0];
            }
        }

        return null;
    }

    /**
     * @param list<array{0:int|string,1:string,2:int}|string> $tokens
     */
    private static function previous(array $tokens, int $index): string|int|null
    {
        $token = self::previousToken($tokens, $index);

        return is_array($token) ? $token[0] : $token;
    }

    /**
     * @param list<array{0:int|string,1:string,2:int}|string> $tokens
     * @return array{0:int|string,1:string,2:int}|string|null
     */
    private static function previousToken(array $tokens, int $index): array|string|null
    {
        $i = self::previousIndex($tokens, $index);

        return $i === null ? null : $tokens[$i];
    }

    /**
     * @param list<array{0:int|string,1:string,2:int}|string> $tokens
     */
    private static function previousIndex(array $tokens, int $index): ?int
    {
        for ($i = $index - 1; $i >= 0; $i--) {
            if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $i;
            }
        }

        return null;
    }
}
