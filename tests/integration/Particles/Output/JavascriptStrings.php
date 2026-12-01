<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Reads single-quoted JavaScript string literals out of inline scripts, so tests can
 * compare the value a script receives with the configured value (Twig's |e('js')
 * escapes most characters as \uXXXX / \xXX).
 */
trait JavascriptStrings
{
    /**
     * The decoded string literal that follows $prefix (e.g. "gtag('config', ") in $script.
     */
    protected static function jsString(string $script, string $prefix): string
    {
        $start = strpos($script, $prefix . "'");
        self::assertNotFalse($start, "No string literal after {$prefix} in:\n{$script}");

        $value = '';
        $length = strlen($script);
        for ($i = $start + strlen($prefix) + 1; $i < $length; $i++) {
            $char = $script[$i];
            if ($char === "'") {
                return $value;
            }
            self::assertNotSame("\n", $char, 'Unterminated JavaScript string.');
            if ($char !== '\\') {
                $value .= $char;
                continue;
            }
            $next = $script[++$i];
            if ($next === 'u') {
                $value .= mb_chr((int) hexdec(substr($script, $i + 1, 4)), 'UTF-8');
                $i += 4;
            } elseif ($next === 'x') {
                $value .= chr((int) hexdec(substr($script, $i + 1, 2)));
                $i += 2;
            } else {
                $value .= ['n' => "\n", 'r' => "\r", 't' => "\t"][$next] ?? $next;
            }
        }

        self::fail('Unterminated JavaScript string.');
    }
}
