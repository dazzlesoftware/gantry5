<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Twig output inside JavaScript and CSS is escaped for JavaScript or CSS.
 *
 * Templates are auto-escaped for HTML. Inside <script>, <style>, style="..." and on*="..."
 * HTML escaping does not stop a value from leaving its JS string or CSS declaration: a
 * backslash, an unquoted number field ("1;alert(1)"), "red;background:url(...)",
 * "}body{...}", and in attributes the browser decodes the entities before running the code.
 *
 * Scanned: every Twig template of the themes (themes/<theme>/...) and the engine particles
 * (engines/<platform>/genesis-core/particles). Each {{ ... }} inside such a context must be:
 *
 *  - script, on*="...": |e('js') (inside a quoted JS string), |js_value (a bare literal:
 *    numbers, booleans, anything else quoted), |int, |float, |e('url'), |json_encode;
 *  - style, style="...": |css_value (colours, lengths, keywords, gradients; anything else is
 *    dropped), |css_url (inside url()), |e('css'), |int, |float, |e('url');
 *  - or a value that is not configurable: the particle id ({{ id }}), loop.*, literals,
 *    arithmetic and comparisons (numbers / booleans).
 *
 * Exceptions (fields that hold code by design, printed |raw) are listed with a reason in
 * fixtures/unescaped-code-context-output.txt. The list may only shrink: the test fails for
 * new findings and for entries that are no longer found.
 */
final class TemplateCodeContextEscapingTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/fixtures/unescaped-code-context-output.txt';

    /** Filters that make a value safe, per context. */
    private const SAFE_FILTERS = [
        'script' => ['js_value', 'int', 'float', 'length', 'abs', 'round', 'number_format', 'json_encode', "e('js')", "escape('js')", "e('url')", "escape('url')"],
        'style' => ['css_value', 'css_url', 'int', 'float', 'length', 'abs', 'round', 'number_format', "e('css')", "escape('css')", "e('url')", "escape('url')"],
    ];

    /** Filters that may follow a safe filter (HTML escaping of an already safe value, |raw). */
    private const TRANSPARENT_FILTERS = ['e', 'escape', "e('html')", "escape('html')", "e('html_attr')", "escape('html_attr')", 'raw'];

    public function testCodeContextOutputIsEscapedForItsContext(): void
    {
        $known = self::fixture();
        $found = self::findings();

        $new = array_values(array_diff(array_keys($found), array_keys($known)));
        $fixed = array_values(array_diff(array_keys($known), array_keys($found)));

        $details = array_map(static fn (string $key): string => $found[$key], $new);
        self::assertSame([], $details, "Twig output inside <script>, <style>, style=\"...\" or on*=\"...\" that is only HTML-escaped.\n"
            . "Use |e('js') inside JS strings, |js_value for bare JS values, |css_value for CSS values, |css_url inside url().\n"
            . 'Fields that hold code by design: ' . self::FIXTURE);
        self::assertSame([], $fixed, 'Fixed or removed: delete these lines from ' . self::FIXTURE);
    }

    public function testTheCheckRecognisesSafeAndUnsafeOutput(): void
    {
        $cases = [
            // [context, expression, safe]
            ['script', "particle.title|e('js')", true],
            ['script', 'particle.speed|default(500)|js_value', true],
            ['script', 'particle.speed|default(500)', false],
            ['script', 'particle.title|e', false],
            ['script', "particle.title|e('js')|raw", true],
            ['script', "particle.a|e('js') ~ particle.b", false],
            ['script', "particle.a|e('js') ~ particle.b|e('js')", true],
            ['script', "(particle.a ~ particle.b)|e('js')", true],
            ['script', "particle.loop ? 'true' : 'false'", true],
            ['script', 'particle.loop ? particle.a : 1', false],
            ['script', 'particle.count + 1', true],
            ['script', 'id', true],
            ['script', 'loop.index', true],
            ['script', 'min_chars', false],
            ['script', "particle.css|css_value", false],
            ['style', "particle.color|default('#fff')|css_value|e('html_attr')", true],
            ['style', "url(particle.image)|css_url|e", true],
            ['style', 'url(particle.image)|e', false],
            ['style', "particle.color|default('#fff')|e('html_attr')", false],
            ['style', "genesis.config.get('styles.breakpoints.large-desktop-container')|default('75rem')|css_value", true],
            ['style', "particle.title|e('js')", false],
            ['style', "'#fff'", true],
            ['style', 'particle.a ?: particle.b|css_value', false],
            ['style', '(particle.a ?: particle.b)|css_value', true],
        ];
        foreach ($cases as [$context, $expression, $safe]) {
            self::assertSame($safe, self::isSafe($expression, $context), "{$context}: {{ {$expression} }}");
        }
        // Attributes: the value is also escaped for the attribute.
        foreach ([
            ['script', "particle.title|e('js')", true],
            ['script', 'particle.speed|js_value', false],
            ['script', "particle.speed|js_value|e('html_attr')", true],
            ['script', "particle.title|e('js')|raw", false],
            ['style', "url(particle.image)|css_url|e('html_attr')", true],
            ['style', 'url(particle.image)|css_url', true],
            ['style', 'url(particle.image)|css_url|raw', false],
        ] as [$context, $expression, $safe]) {
            self::assertSame($safe, self::isSafe($expression, $context, true), "{$context} attribute: {{ {$expression} }}");
        }

        $template = "<div{% if a %}style=\"color: {{ a }}\"{% endif %} onclick=\"go('{{ b }}')\" title=\"{{ c }}\"></div>\n"
            . "<style>.x { color: {{ d|css_value }}; } {# {{ e }} #}</style><script>var f = '{{ f|e('js') }}', g = {{ g }};</script>{{ h }}\n"
            . "{% set init %}x({{ i }}, '{{ j|e('js') }}');{% endset %}{% do genesis.document.addInlineScript(init) %}{% set k %}{{ k }}{% endset %}";
        self::assertSame([
            ['style-attribute', 'a', 1],
            ['on-attribute', 'b', 1],
            ['script', 'g', 2],
            ['script', 'i', 3],
        ], array_map(static fn (array $o): array => [$o['context'], $o['expression'], $o['line']], self::unsafeOutput($template)));
    }

    /**
     * Unsafe outputs of all scanned templates: "path | context | expression" => message.
     *
     * @return array<string, string>
     */
    public static function findings(): array
    {
        // Theme and engine templates (particles, page templates such as the Grav modular ones) and
        // the administration templates of every platform.
        $files = array_merge(self::templates(GENESIS_ROOT . '/themes'), self::templates(GENESIS_ROOT . '/engines'));
        foreach (glob(GENESIS_ROOT . '/platforms/*', GLOB_ONLYDIR) ?: [] as $platform) {
            $files = array_merge($files, self::templates($platform));
        }
        $found = [];
        foreach ($files as $file) {
            $path = substr(str_replace('\\', '/', $file), strlen(str_replace('\\', '/', GENESIS_ROOT)) + 1);
            foreach (self::unsafeOutput((string) file_get_contents($file)) as $output) {
                $key = "{$path} | {$output['context']} | {{ {$output['expression']} }}";
                $found[$key] ??= "{$path}:{$output['line']} ({$output['context']}): {{ {$output['expression']} }}";
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * Known exceptions: "path | context | {{ expression }}" => reason.
     *
     * @return array<string, string>
     */
    private static function fixture(): array
    {
        $known = [];
        foreach (file(self::FIXTURE, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (trim($line) === '' || $line[0] === '#') {
                continue;
            }
            // <path> | <context> | {{ <expression> }} | <reason>
            $parts = explode(' | ', $line, 4);
            self::assertCount(4, $parts, "Fixture line needs a reason: {$line}");
            self::assertNotSame('', trim($parts[3]), "Fixture line needs a reason: {$line}");
            $known[implode(' | ', array_slice($parts, 0, 3))] = $parts[3];
        }

        return $known;
    }

    /**
     * @return list<string>
     */
    private static function templates(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_contains($path, '/vendor/') || str_contains($path, '/node_modules/')) {
                continue;
            }
            if ($file->isFile() && str_ends_with($file->getFilename(), '.twig')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /**
     * Outputs ({{ ... }}) inside script, style, style="..." or on*="..." without escaping for
     * that context.
     *
     * @return list<array{context: string, expression: string, line: int}>
     */
    public static function unsafeOutput(string $template): array
    {
        // Twig comments are not output (blanked, so that offsets and lines stay).
        $source = (string) preg_replace_callback('/\{#.*?#\}/s', static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]), $template);

        $regions = [];
        preg_match_all('#<(script|style)\b[^>]*>(.*?)</\1\s*>#is', $source, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($m as $match) {
            $regions[] = [$match[2][1], $match[2][0], strtolower($match[1][0])];
        }
        // {% set code %}...{% endset %} added to the document with addInlineScript(code) / addInlineStyle(code).
        preg_match_all('#\{%-?\s*set\s+(\w+)\s*-?%\}(.*?)\{%-?\s*endset\s*-?%\}#s', $source, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($m as $match) {
            if (preg_match('#addInline(Script|Style)\(\s*' . $match[1][0] . '\b#', $source, $call)) {
                $regions[] = [$match[2][1], $match[2][0], $call[1] === 'Script' ? 'script' : 'style'];
            }
        }
        // Attribute values; Twig tags inside them may contain quotes.
        preg_match_all('#(?<![\w.:$-])(style|on[a-z]+)\s*=\s*(["\'])((?:\{\{.*?\}\}|\{%.*?%\}|(?!\2).)*?)\2#is', $source, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($m as $match) {
            $regions[] = [$match[3][1], $match[3][0], strtolower($match[1][0]) === 'style' ? 'style-attribute' : 'on-attribute'];
        }

        $unsafe = [];
        foreach ($regions as [$offset, $code, $context]) {
            preg_match_all('/\{\{-?(.*?)-?\}\}/s', $code, $outputs, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
            foreach ($outputs as $output) {
                $expression = trim((string) preg_replace('/\s+/', ' ', $output[1][0]));
                $kind = in_array($context, ['script', 'on-attribute'], true) ? 'script' : 'style';
                if (!self::isSafe($expression, $kind, str_ends_with($context, '-attribute'))) {
                    $unsafe[] = [
                        'context' => $context,
                        'expression' => $expression,
                        'line' => substr_count($source, "\n", 0, $offset + $output[0][1]) + 1,
                    ];
                }
            }
        }
        usort($unsafe, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return $unsafe;
    }

    /**
     * Whether a Twig expression prints a value that is safe in a script or style context
     * (in an attribute: also escaped for the attribute where the safe filter does not do it).
     */
    public static function isSafe(string $expression, string $kind, bool $attribute = false): bool
    {
        $expression = self::unwrap(trim($expression));
        if ($expression === '') {
            return true;
        }

        // Literals and values that are not configurable.
        if (preg_match('/^(-?\d+(\.\d+)?|\'[^\']*\'|"[^"]*"|true|false|null|id|loop\.\w+)$/', $expression)) {
            return true;
        }

        // Ternaries and null coalescing: every value that can be printed is safe.
        $question = self::topLevel($expression, ['??', '?:', '?']);
        if ($question !== null) {
            [$position, $operator] = $question;
            $left = substr($expression, 0, $position);
            $right = substr($expression, $position + strlen($operator));
            if ($operator === '?') {
                $colon = self::topLevel($right, [':']);
                if ($colon === null) {
                    return self::isSafe($right, $kind, $attribute);
                }

                return self::isSafe(substr($right, 0, $colon[0]), $kind, $attribute) && self::isSafe(substr($right, $colon[0] + 1), $kind, $attribute);
            }

            return self::isSafe($left, $kind, $attribute) && self::isSafe($right, $kind, $attribute);
        }

        // Concatenation: every part is safe.
        $parts = self::splitTopLevel($expression, '~');
        if (count($parts) > 1) {
            foreach ($parts as $part) {
                if (!self::isSafe($part, $kind, $attribute)) {
                    return false;
                }
            }

            return true;
        }

        // Arithmetic, comparisons and logic print a number or a boolean (or fail).
        if (self::topLevel($expression, [' and ', ' or ', ' in ', ' is ', '==', '!=', '>=', '<=', '>', '<', '+', '-', '*', '/', '%']) !== null) {
            return true;
        }

        // value|filter|filter...: the last filter that is not plain HTML escaping makes it safe.
        $filters = self::splitTopLevel($expression, '|');
        array_shift($filters);
        $after = [];
        while ($filters && in_array(self::normalizeFilter(end($filters)), self::TRANSPARENT_FILTERS, true)) {
            $after[] = self::normalizeFilter((string) array_pop($filters));
        }
        if (!$filters) {
            return false;
        }

        $last = self::normalizeFilter(end($filters));
        if ($attribute) {
            // Attributes need HTML escaping too: no |raw, and js_value (not escaped again) prints the quotes of strings.
            if (in_array('raw', $after, true) || (str_starts_with($last, 'js_value') && $after === [])) {
                return false;
            }
        }
        foreach (self::SAFE_FILTERS[$kind] as $safe) {
            if ($last === $safe || (!str_contains($safe, '(') && preg_match('/^' . preg_quote($safe, '/') . '(\(.*\))?$/s', $last))) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeFilter(string $filter): string
    {
        $filter = trim($filter);
        // e("js") and e('js') alike; no spaces around the arguments.
        if (preg_match('/^(e|escape)\s*\(\s*["\'](\w+)["\']\s*\)$/', $filter, $m)) {
            return "{$m[1]}('{$m[2]}')";
        }

        return $filter;
    }

    /**
     * Removes parentheses around the whole expression.
     */
    private static function unwrap(string $expression): string
    {
        while (str_starts_with($expression, '(') && str_ends_with($expression, ')') && self::closingParenthesis($expression, 0) === strlen($expression) - 1) {
            $expression = trim(substr($expression, 1, -1));
        }

        return $expression;
    }

    private static function closingParenthesis(string $expression, int $open): ?int
    {
        $depth = 0;
        foreach (self::scan($expression) as $i => $char) {
            if ($i < $open) {
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * Characters of an expression outside of string literals, with their depth of brackets.
     *
     * @return array<int, string> offset => character (string contents left out)
     */
    private static function scan(string $expression): array
    {
        $chars = [];
        $quote = null;
        $length = strlen($expression);
        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];
            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
                continue;
            }
            $chars[$i] = $char;
        }

        return $chars;
    }

    /**
     * First top-level (outside brackets and strings) occurrence of one of the operators.
     *
     * @param list<string> $operators
     * @return array{int, string}|null
     */
    private static function topLevel(string $expression, array $operators): ?array
    {
        $depth = 0;
        $chars = self::scan($expression);
        foreach ($chars as $i => $char) {
            if (in_array($char, ['(', '[', '{'], true)) {
                $depth++;
                continue;
            }
            if (in_array($char, [')', ']', '}'], true)) {
                $depth--;
                continue;
            }
            if ($depth !== 0) {
                continue;
            }
            foreach ($operators as $operator) {
                if (substr($expression, $i, strlen($operator)) === $operator) {
                    // Every character of the operator is code (not inside a string).
                    for ($j = 1; $j < strlen($operator); $j++) {
                        if (!isset($chars[$i + $j])) {
                            continue 2;
                        }
                    }
                    // "-" and "+" right after an operator or "(" are signs, not arithmetic.
                    if (in_array($operator, ['-', '+'], true) && preg_match('/(^|[(\[{,:?|~*\/%+\-=<>])\s*$/', substr($expression, 0, $i))) {
                        continue;
                    }

                    return [$i, $operator];
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function splitTopLevel(string $expression, string $separator): array
    {
        $parts = [];
        while (($found = self::topLevel($expression, [$separator])) !== null) {
            $parts[] = substr($expression, 0, $found[0]);
            $expression = substr($expression, $found[0] + strlen($separator));
        }
        $parts[] = $expression;

        return $parts;
    }
}
