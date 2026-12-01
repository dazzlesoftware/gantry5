<?php

namespace Genesis\Tests\PHP85;

use Genesis\Tests\SourceCode;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/SourceCode.php';

/**
 * PHP 8.5: what it deprecates, checked in the source of every platform.
 *
 * Runs on every PHP version, so code that only breaks on 8.5 is also caught
 * by 8.3 and 8.4 runs. Compile-time deprecations are additionally caught per
 * version by tests/php83/PhpSyntaxTest when the suite runs on PHP 8.5 (bin/test).
 */
final class PHP85CompatibilityTest extends TestCase
{
    public function testNoNonCanonicalCasts(): void
    {
        // (boolean), (integer), (double) and (binary) are deprecated: use (bool), (int), (float), (string).
        $found = SourceCode::find(static fn ($token): bool => is_array($token)
            && in_array($token[0], [T_BOOL_CAST, T_INT_CAST, T_DOUBLE_CAST, T_STRING_CAST], true)
            && preg_match('/^\(\s*(boolean|integer|double|binary)\s*\)$/i', $token[1]) === 1, ['(boolean', '(integer', '(double', '(binary']);

        self::assertSame([], $found);
    }

    public function testNoBacktickShellOperator(): void
    {
        // The backtick operator is deprecated: use shell_exec().
        self::assertSame([], SourceCode::find(static fn ($token): bool => $token === '`', ['`']));
    }

    public function testNoCaseStatementsTerminatedBySemicolon(): void
    {
        // "case X;" is deprecated: use "case X:".
        $found = [];
        foreach (SourceCode::tokens(['case']) as $file => $tokens) {
            foreach ($tokens as $i => $token) {
                if (!is_array($token) || $token[0] !== T_CASE) {
                    continue;
                }
                // The first ":" or ";" at depth 0 after "case" ends the label (enum cases have no switch).
                $depth = 0;
                for ($j = $i + 1; isset($tokens[$j]); $j++) {
                    $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                    if (in_array($text, ['(', '[', '{'], true)) {
                        $depth++;
                    } elseif (in_array($text, [')', ']', '}'], true)) {
                        $depth--;
                    } elseif ($depth === 0 && ($text === ':' || $text === ';' || $text === '=')) {
                        if ($text === ';' && !$this->isEnumCase($tokens, $i)) {
                            $found[] = "{$file}:{$token[2]}";
                        }
                        break;
                    }
                }
            }
        }

        self::assertSame([], $found);
    }

    public function testNoDeprecatedFunctions(): void
    {
        // No-ops since PHP 8.0 (resources became objects), deprecated in 8.5.
        $calls = SourceCode::functionCalls([
            'curl_close', 'curl_share_close', 'finfo_close', 'imagedestroy', 'xml_parser_free',
            'mhash', 'mhash_count', 'mhash_get_block_size', 'mhash_get_hash_name', 'mhash_keygen_s2k',
        ]);

        self::assertSame([], array_map(static fn (array $call): string => "{$call['file']}:{$call['line']} {$call['function']}()", $calls));
    }

    public function testNoReflectionSetAccessible(): void
    {
        // ReflectionMethod/ReflectionProperty::setAccessible() have no effect since 8.1 and are deprecated.
        self::assertSame([], SourceCode::methodCalls(['setaccessible']));
    }

    public function testNoDeprecatedConstantsOrVariables(): void
    {
        // Driver-specific PDO constants moved to Pdo\Mysql, Pdo\Pgsql, Pdo\Sqlite; RFC7231 formats are deprecated.
        self::assertSame([], SourceCode::constants(['PDO::MYSQL_ATTR_', 'PDO::PGSQL_', 'PDO::SQLITE_', 'DATE_RFC7231', 'DateTimeInterface::RFC7231', 'DateTime::RFC7231']));

        // $http_response_header is deprecated: use http_get_last_response_headers().
        self::assertSame([], SourceCode::find(static fn ($token): bool => is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$http_response_header', ['$http_response_header']));
    }

    public function testContinuousIntegrationCoversSupportedPhpVersions(): void
    {
        $workflow = file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/tests.yaml');
        self::assertIsString($workflow);
        self::assertStringContainsString('php: [ 8.3, 8.4, 8.5 ]', $workflow);
    }

    /**
     * @param list<array{0:int|string,1:string,2:int}|string> $tokens
     */
    private function isEnumCase(array $tokens, int $index): bool
    {
        // Walk back to the enclosing "{" and check whether it belongs to an enum.
        $depth = 0;
        for ($i = $index - 1; $i >= 0; $i--) {
            $text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
            if ($text === '}') {
                $depth++;
            } elseif ($text === '{' || (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                if ($depth === 0) {
                    for ($j = $i - 1; $j >= 0; $j--) {
                        if (is_array($tokens[$j]) && $tokens[$j][0] === T_ENUM) {
                            return true;
                        }
                        if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_SWITCH, T_CLASS, T_FUNCTION, T_INTERFACE, T_TRAIT], true)) {
                            return false;
                        }
                    }

                    return false;
                }
                $depth--;
            }
        }

        return false;
    }
}
