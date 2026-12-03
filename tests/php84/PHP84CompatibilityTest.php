<?php

namespace Genesis\Tests\PHP84;

use Genesis\Tests\SourceCode;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/SourceCode.php';

/**
 * PHP 8.4: what it deprecates, checked in the source of every platform.
 *
 * Runs on every PHP version, so code that only breaks on 8.4 is also caught
 * by 8.3 runs. Compile-time deprecations are additionally caught per version
 * by tests/php83/PhpSyntaxTest when the suite runs on PHP 8.4 (bin/test).
 */
final class PHP84CompatibilityTest extends TestCase
{
    public function testMaintainedCodeHasNoImplicitlyNullableParameters(): void
    {
        $root = dirname(__DIR__, 2);
        $pattern = '/\\bfunction\\s*(?:[A-Za-z_][A-Za-z0-9_]*\\s*)?\\(\\s*(?!\\?|mixed\\b)[A-Za-z_\\\\][A-Za-z0-9_\\\\]*\\s+\\$[A-Za-z_][A-Za-z0-9_]*\\s*=\\s*null\\b/';

        foreach (SourceCode::files() as $path) {
            $source = file_get_contents($root . '/' . $path);
            self::assertIsString($source);
            self::assertDoesNotMatchRegularExpression($pattern, $source, $path);
        }
    }

    public function testNoDeprecatedConstants(): void
    {
        // E_STRICT, MT_RAND_PHP and the SUNFUNCS_RET_* constants are deprecated.
        self::assertSame([], SourceCode::constants(['E_STRICT', 'MT_RAND_PHP', 'SUNFUNCS_RET_']));
    }

    public function testNoDeprecatedFunctions(): void
    {
        $calls = SourceCode::functionCalls(['lcg_value', 'mysqli_ping', 'mysqli_kill', 'mysqli_refresh', 'odbc_result_all']);

        self::assertSame([], array_map(static fn (array $call): string => "{$call['file']}:{$call['line']} {$call['function']}()", $calls));
    }

    public function testTriggerErrorDoesNotUseUserError(): void
    {
        // trigger_error() with E_USER_ERROR is deprecated: throw an exception or exit instead.
        $found = [];
        foreach (SourceCode::tokens(['E_USER_ERROR']) as $file => $tokens) {
            foreach ($tokens as $i => $token) {
                if (is_array($token) && $token[0] === T_STRING && strtolower($token[1]) === 'trigger_error') {
                    $call = '';
                    for ($j = $i + 1; $j < $i + 60 && isset($tokens[$j]) && $tokens[$j] !== ';'; $j++) {
                        $call .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                    }
                    if (str_contains($call, 'E_USER_ERROR')) {
                        $found[] = "{$file}:{$token[2]}";
                    }
                }
            }
        }

        self::assertSame([], $found);
    }

    /**
     * In a namespace, PHP 8.4+ compiles an unqualified call of a frameless function (in_array(),
     * implode(), ...) with a fallback to a namespaced function of that name: a run-time check per
     * call and a branch no code can reach. src/ calls them fully qualified (\in_array()); fix with
     * `php tests/coverage-branches/qualify-frameless.php`.
     */
    public function testSharedCodeCallsFramelessFunctionsFullyQualified(): void
    {
        $found = [];
        foreach (SourceCode::tokens() as $file => $tokens) {
            if (!str_starts_with($file, 'src/')) {
                continue;
            }
            foreach (SourceCode::unqualifiedFramelessCalls($tokens) as $index) {
                $found[] = "{$file}:{$tokens[$index][2]} {$tokens[$index][1]}()";
            }
        }

        self::assertSame([], $found);
    }

    public function testCsvFunctionsPassTheEscapeArgument(): void
    {
        // Relying on the default $escape argument is deprecated.
        $positions = ['str_getcsv' => 4, 'fgetcsv' => 5, 'fputcsv' => 5, 'splfileobject::fgetcsv' => 3];
        $found = [];
        foreach (SourceCode::functionCalls(['str_getcsv', 'fgetcsv', 'fputcsv']) as $call) {
            if ($call['arguments'] < $positions[$call['function']]) {
                $found[] = "{$call['file']}:{$call['line']} {$call['function']}() without \$escape";
            }
        }

        self::assertSame([], $found);
    }
}
