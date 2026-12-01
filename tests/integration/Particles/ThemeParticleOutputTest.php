<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\TestTheme;
use Symfony\Component\Yaml\Yaml;

/**
 * Output and escaping of every theme particle (themes/<theme>/common/particles).
 *
 * Every free-text field of the particle's blueprint (and of the items of its
 * collections) is filled with a unique marker, then the particle is rendered
 * twice with two payloads around the markers:
 *
 *  A  HTML probe:      <marker><b class="xss-<marker>">x</b><script>xss_<marker>()</script>
 *  B  attribute probe: <marker>' onfocus='xss_<marker>()' " onmouseover="xss_<marker>()" x="
 *
 * Asserted per field (the marker tells which field a finding comes from):
 *
 *  1. Probe B never creates an on* attribute: values printed into attributes are
 *     escaped (no attribute breakout, quoted or unquoted).
 *  2. Probe A creates elements only for fields that accept HTML by design:
 *     HTML field types (HTML_FIELD_TYPES) or fields the template prints with |raw
 *     in element content. Gantry convention: titles and texts may contain <br>,
 *     <span>, icons, and the themes' demo configurations rely on it. These
 *     fields are editable by template managers only. Raw output of plain text
 *     into <script> or <style> (markup inside script/style text) is a bug.
 *  3. No double escaping: "&lt;", "&quot;" or "&amp;" never show as text or
 *     attribute values.
 *  4. Markers appear: every filled field that the template prints where it
 *     always renders (outside {% if %}, or inside {% if %} tests that only check
 *     filled fields; item fields inside the loop over their collection) shows
 *     its marker (printedUnconditionally()). Fields behind other conditions
 *     (layout options, platform checks) are not required to show.
 *  5. Rendering succeeds.
 *  6. Values stay inside their JavaScript or CSS context: the particle is rendered with two more
 *     payloads (fields of HTML_FIELD_TYPES get the plain marker: code by design), filling also the
 *     colour fields (CODE_FIELD_TYPES):
 *
 *     C  JavaScript probe: <marker>';xss_<marker>();//";xss_<marker>();//\
 *     D  CSS probe:        <marker>"');xss-<marker>:1}xss-<marker>{color:red}
 *
 *     xss_<marker> must not appear as code (outside strings and comments) in a <script> or an
 *     on* attribute (a bare value, a quote or a backslash that ends the JS string); xss-<marker>
 *     must not follow a ";", "{" or "}" in a <style> or a style attribute (outside url(...)): the
 *     value ended the declaration or the rule. HTML escaping prevents neither; the templates use
 *     |e('js'), |js_value, |css_value and |css_url (TemplateCodeContextEscapingTest).
 *
 * URL fields: values are attribute-escaped but the scheme is not filtered, so a
 * `javascript:` URL is kept as entered (Document::url() treats unknown schemes as
 * external), like in the engine particles (Output/ParticleOutputTestCase).
 *
 * Fields whose value the template uses as a number or a date (a text marker
 * makes rendering throw) are found by rendering each field alone, then filled
 * with "1" and left out of the checks (left empty when "1" throws too); the test
 * records them (report()), it does not fail on them.
 *
 * @group theme-particles
 */
final class ThemeParticleOutputTest extends IntegrationTestCase
{
    /** Free text field types that are filled with markers. */
    private const TEXT_FIELD_TYPES = [
        'input.text', 'textarea.textarea', 'input.selectize', 'input.icon',
        'input.imagepicker', 'input.videopicker', 'input.filepicker',
        'editor.codemirror', 'editor.tinymce', 'input.editor',
    ];

    /** More field types filled for the JavaScript and CSS probes (C, D): printed into styles. */
    private const CODE_FIELD_TYPES = ['input.colorpicker'];

    /** Field types meant to hold HTML (or code): raw output is by design. */
    private const HTML_FIELD_TYPES = ['textarea.textarea', 'editor.codemirror', 'editor.tinymce', 'input.editor'];

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function themeParticles(): iterable
    {
        // Same data set names as ThemeParticleRenderingTest: bin/test filters one theme per process ('"<theme>/').
        return ThemeParticleRenderingTest::themeParticles();
    }

    /**
     * @dataProvider themeParticles
     */
    public function testTextFieldsAreEscapedOrHtmlByDesign(string $theme, string $particle, string $type): void
    {
        $renderer = $this->bootTheme('default', $theme);

        $template = (string) file_get_contents(GENESIS_ROOT . "/themes/{$theme}/common/particles/{$particle}.html.twig");
        // Partials the particle includes (particles/<particle>/*.html.twig, e.g. one per layout).
        $partials = '';
        foreach (glob(GENESIS_ROOT . "/themes/{$theme}/common/particles/{$particle}/*.twig") ?: [] as $partial) {
            $partials .= PHP_EOL . file_get_contents($partial);
        }
        $blueprintFile = GENESIS_ROOT . "/themes/{$theme}/common/particles/{$particle}.yaml";
        if (!is_file($blueprintFile)) {
            $blueprintFile = GENESIS_ROOT . "/engines/common/genesis-core/particles/{$particle}.yaml";
        }
        $blueprint = Yaml::parseFile($blueprintFile);
        $fields = self::textFields($blueprint['form']['fields'] ?? []);

        // Fields the template uses as numbers or dates: a text value throws.
        $numeric = [];
        try {
            $this->render($renderer, $particle, $type, $this->fill($fields, 'A', []));
        } catch (\Throwable $e) {
            foreach ($fields as $key => $field) {
                try {
                    $this->render($renderer, $particle, $type, $this->fill([$key => $field], 'A', []));
                } catch (\Throwable $e) {
                    $numeric[$key] = $e->getMessage();
                }
            }
        }

        if ($numeric) {
            try {
                $this->render($renderer, $particle, $type, $this->fill($fields, 'A', $numeric));
            } catch (\Throwable $e) {
                // "1" does not work either (e.g. a date format): leave those fields empty.
                foreach ($numeric as $key => $message) {
                    try {
                        $this->render($renderer, $particle, $type, $this->fill([$key => $fields[$key]], 'A', $numeric));
                    } catch (\Throwable $e) {
                        $unset[$key] = true;
                    }
                }
            }
        }
        foreach ($unset ?? [] as $key => $_) {
            unset($fields[$key], $numeric[$key]);
        }

        $problems = [];
        $report = ['numeric' => array_keys($numeric), 'unset' => array_keys($unset ?? []), 'raw' => [], 'code' => [], 'required' => [], 'fields' => count($fields)];
        $outputA = $this->render($renderer, $particle, $type, $this->fill($fields, 'A', $numeric));
        $outputB = $this->render($renderer, $particle, $type, $this->fill($fields, 'B', $numeric));
        $domA = self::dom($outputA);
        $domB = self::dom($outputB);

        foreach ($fields as $key => $field) {
            if (isset($numeric[$key])) {
                continue;
            }
            foreach (self::markers($key, $field) as $marker) {
                $label = "{$field['label']} ({$field['type']}, marker {$marker})";

                // 1. Attribute breakout.
                // An injected handler ("xss_<marker>()"), or the probe's quotes kept as quotes inside an
                // event handler of the template (the value can end the handler's JS string; HTML escaping
                // is undone by the attribute parser, it needs URL or JS escaping there).
                $handlers = $domB->query("//@*[starts-with(name(), 'on') and (. = 'xss_{$marker}()' or contains(., \"{$marker}'\") or contains(., '{$marker}\"'))]");
                if ($handlers && $handlers->length) {
                    $problems[] = "{$label}: breaks out of an attribute (" . $handlers->item(0)->parentNode->nodeName . ' ' . $handlers->item(0)->nodeName . ').';
                }

                // 2. HTML in element content, script or style.
                $html = (bool) in_array($field['type'], self::HTML_FIELD_TYPES, true);
                $raw = self::printedRaw($template . $partials, $field['name']);
                foreach ($domA->query("//script|//style") ?: [] as $code) {
                    if (str_contains($code->textContent, "<b class=\"xss-{$marker}\"") && !$html) {
                        $problems[] = "{$label}: printed raw inside <{$code->nodeName}>.";
                    }
                }
                $elements = $domA->query("//b[@class='xss-{$marker}']");
                if ($elements && $elements->length && !$html && !$raw) {
                    $problems[] = "{$label}: creates markup, but the template does not print it with |raw and it is not an HTML field.";
                }
                if ($elements && $elements->length) {
                    $report['raw'][] = $field['label'] . ($html ? ' (HTML field)' : ' (|raw)');
                }
                foreach ($domA->query("//script[contains(., '{$marker}&lt;')]|//style[contains(., '{$marker}&lt;')]") ?: [] as $code) {
                    $report['code'][] = "{$field['label']} in <{$code->nodeName}>";
                }

                // 3. Double escaping.
                foreach ([$domA, $domB] as $dom) {
                    // Text of <script> and <style> is not decoded: entities there are HTML escaping in a JS or CSS context (recorded, see report()).
                    foreach ($dom->query("//text()[contains(., '{$marker}') and not(parent::script) and not(parent::style)]|//@*[contains(., '{$marker}')]") ?: [] as $node) {
                        if (preg_match('/&(lt|gt|quot|amp|#0?39);/', $node->nodeValue)) {
                            $problems[] = "{$label}: escaped twice (\"" . substr(trim($node->nodeValue), 0, 80) . '").';
                            break 2;
                        }
                    }
                }
            }
        }

        // 6. JavaScript and CSS contexts.
        $codeFields = array_diff_key($fields, $numeric);
        $extra = self::textFields($blueprint['form']['fields'] ?? [], '', self::CODE_FIELD_TYPES);
        foreach (['C', 'D'] as $probe) {
            try {
                $this->render($renderer, $particle, $type, $this->fill($fields + $extra, $probe, $numeric));
            } catch (\Throwable $e) {
                // A colour field used as something else (a number): left out.
                foreach ($extra as $key => $field) {
                    try {
                        $this->render($renderer, $particle, $type, $this->fill([$key => $field], $probe, []));
                    } catch (\Throwable $e) {
                        unset($extra[$key]);
                    }
                }
            }
        }
        $codeFields += $extra;
        $domC = self::dom($this->render($renderer, $particle, $type, $this->fill($fields + $extra, 'C', $numeric)));
        $domD = self::dom($this->render($renderer, $particle, $type, $this->fill($fields + $extra, 'D', $numeric)));
        $scripts = [];
        foreach ($domC->query("//script[not(contains(@type, 'template') or contains(@type, 'html'))]|//@*[starts-with(name(), 'on')]") ?: [] as $node) {
            $scripts[] = [$node instanceof \DOMAttr ? "{$node->nodeName} attribute" : "<{$node->nodeName}>", (string) $node->nodeValue];
        }
        $styles = [];
        foreach ($domD->query('//style|//@style') ?: [] as $node) {
            $styles[] = [$node instanceof \DOMAttr ? "{$node->nodeName} attribute" : "<{$node->nodeName}>", (string) preg_replace('/url\([^)]*\)/i', 'url()', (string) $node->nodeValue)];
        }
        foreach ($codeFields as $key => $field) {
            if (in_array($field['type'], self::HTML_FIELD_TYPES, true)) {
                continue;
            }
            foreach (self::markers($key, $field) as $marker) {
                $label = "{$field['label']} ({$field['type']}, marker {$marker})";
                foreach ($scripts as [$where, $code]) {
                    if (self::inJavaScriptCode($code, "xss_{$marker}")) {
                        $problems[] = "{$label}: leaves its JavaScript string or value in {$where} (|e('js') inside quotes, |js_value otherwise).";
                    }
                }
                foreach ($styles as [$where, $css]) {
                    if (preg_match('/[;{}]\s*xss-' . $marker . '\b/', $css)) {
                        $problems[] = "{$label}: leaves its CSS value in {$where} (|css_value, or |css_url inside url()).";
                    }
                }
            }
        }

        // 4. Markers of fields printed unconditionally.
        foreach ($fields as $key => $field) {
            if (isset($numeric[$key]) || !self::printedUnconditionally($template, $field, array_diff_key($fields, $numeric))) {
                continue;
            }
            $report['required'][] = $field['label'];
            foreach (self::markers($key, $field) as $marker) {
                if (!str_contains($outputA, $marker) || !str_contains($outputB, $marker)) {
                    $problems[] = "{$field['label']} ({$field['type']}, marker {$marker}): printed unconditionally by the template but missing from the output.";
                }
            }
        }

        self::report($theme, $particle, $report);
        self::assertSame([], array_values(array_unique($problems)), "{$theme}/{$particle}:\n" . $outputA);
    }

    /**
     * Writes what the test found but does not fail on (fields used as numbers or dates, fields
     * printed raw by design, fields HTML-escaped inside <script> / <style>) as JSON lines to the
     * file named by the GENESIS_THEME_OUTPUT_REPORT environment variable, when set.
     *
     * @param array<string, mixed> $report
     */
    private static function report(string $theme, string $particle, array $report): void
    {
        $file = getenv('GENESIS_THEME_OUTPUT_REPORT');
        if ($file) {
            file_put_contents($file, json_encode(['particle' => "{$theme}/{$particle}"] + $report) . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * Free text fields of a blueprint, including the fields of collection items.
     *
     * @param array<string, mixed> $definitions
     * @param list<string> $types field types to return
     * @return array<string, array{path: string, name: string, type: string, label: string, collection: ?string, kind: string}>
     */
    private static function textFields(array $definitions, string $prefix = '', array $types = self::TEXT_FIELD_TYPES): array
    {
        $fields = [];
        foreach ($definitions as $name => $field) {
            if (!is_array($field)) {
                continue;
            }
            $name = (string) $name;
            $type = (string) ($field['type'] ?? '');

            if ($type === 'collection.list' && isset($field['fields']) && is_array($field['fields'])) {
                foreach ($field['fields'] as $subName => $sub) {
                    $subType = is_array($sub) ? (string) ($sub['type'] ?? '') : '';
                    if (in_array($subType, $types, true)) {
                        $sub = ltrim((string) $subName, '.');
                        $fields["{$prefix}{$name}[].{$sub}"] = [
                            'path' => $sub, 'name' => self::lastSegment($sub), 'type' => $subType,
                            'label' => "{$prefix}{$name}[].{$sub}", 'collection' => $prefix . $name, 'kind' => 'list',
                        ];
                    }
                }
                continue;
            }
            if ($type === 'collection.keyvalue' && $types === self::TEXT_FIELD_TYPES) {
                $fields["{$prefix}{$name}{}"] = [
                    'path' => $prefix . $name, 'name' => self::lastSegment($name), 'type' => $type,
                    'label' => "{$prefix}{$name}{}", 'collection' => null, 'kind' => 'keyvalue',
                ];
                continue;
            }
            if (isset($field['fields']) && is_array($field['fields'])) {
                // Containers (tabs, sets, fieldsets): _names add nothing to the path.
                $fields += self::textFields($field['fields'], str_starts_with($name, '_') ? $prefix : $prefix . $name . '.', $types);
                continue;
            }
            if (in_array($type, $types, true) && !str_starts_with($name, '_')) {
                $fields[$prefix . $name] = [
                    'path' => $prefix . $name, 'name' => self::lastSegment($name), 'type' => $type,
                    'label' => $prefix . $name, 'collection' => null, 'kind' => 'scalar',
                ];
            }
        }

        return $fields;
    }

    /**
     * Particle attributes with every field filled with its markers wrapped in a probe.
     *
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, string> $numeric fields filled with "1"
     * @return array<string, mixed>
     */
    private function fill(array $fields, string $probe, array $numeric): array
    {
        $attributes = [];
        foreach ($fields as $key => $field) {
            $markers = self::markers($key, $field);
            // The JavaScript and CSS probes leave fields that hold code by design alone.
            $plain = in_array($probe, ['C', 'D'], true) && in_array($field['type'], self::HTML_FIELD_TYPES, true);
            $values = array_map(static fn (string $marker): string => isset($numeric[$key]) ? '1' : ($plain ? $marker : self::probe($marker, $probe)), $markers);

            switch ($field['kind']) {
                case 'list':
                    $items = self::get($attributes, $field['collection']) ?? [];
                    foreach ($values as $i => $value) {
                        $items[$i] ??= [];
                        self::set($items[$i], $field['path'], $value);
                    }
                    self::set($attributes, $field['collection'], $items);
                    break;
                case 'keyvalue':
                    self::set($attributes, $field['path'], [['data-' . $markers[0] => $values[0]]]);
                    break;
                default:
                    self::set($attributes, $field['path'], $values[0]);
            }
        }

        return $attributes;
    }

    /**
     * Unique markers of a field: two collection items, one value otherwise.
     *
     * @param array<string, mixed> $field
     * @return list<string>
     */
    private static function markers(string $key, array $field): array
    {
        $id = 'qx' . substr(md5($key), 0, 6);

        return $field['kind'] === 'list' ? [$id . 'aq', $id . 'bq'] : [$id . 'q'];
    }

    private static function probe(string $marker, string $probe): string
    {
        return match ($probe) {
            'A' => "{$marker}<b class=\"xss-{$marker}\">x</b><script>xss_{$marker}()</script>",
            'B' => "{$marker}' onfocus='xss_{$marker}()' \" onmouseover=\"xss_{$marker}()\" x=\"",
            'C' => "{$marker}';xss_{$marker}();//\";xss_{$marker}();//\\",
            'D' => "{$marker}\"');xss-{$marker}:1}xss-{$marker}{color:red}",
        };
    }

    /**
     * Whether $needle appears in JavaScript code: outside strings, template literals and
     * comments (regular expression literals are not recognised).
     */
    private static function inJavaScriptCode(string $code, string $needle): bool
    {
        $length = strlen($code);
        $quote = null;
        for ($i = 0; $i < $length; $i++) {
            $char = $code[$i];
            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if (substr_compare($code, $needle, $i, strlen($needle)) === 0) {
                return true;
            }
            if ($char === '"' || $char === "'" || $char === '`') {
                $quote = $char;
            } elseif ($char === '/' && ($code[$i + 1] ?? '') === '/') {
                $end = strpos($code, "\n", $i);
                $i = $end === false ? $length : $end;
            } elseif ($char === '/' && ($code[$i + 1] ?? '') === '*') {
                $end = strpos($code, '*/', $i + 2);
                $i = $end === false ? $length : $end + 1;
            }
        }

        return false;
    }

    /**
     * Renders the particle; the HTML plus the inline scripts, styles and HTML it added to the document.
     *
     * @param array<string, mixed> $attributes
     */
    private function render(TestTheme $renderer, string $particle, string $type, array $attributes): string
    {
        $block = $renderer->getContent(
            ['type' => $type, 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes],
            ['content' => '<p>Page content</p>']
        );
        $html = $block->toString();

        self::assertStringNotContainsString('Error</strong> while rendering', $html);
        self::assertStringNotContainsString('{{', $html, 'No unrendered Twig output.');
        self::assertStringNotContainsString('{%', $html, 'No unrendered Twig tags.');

        if ($block instanceof HtmlBlock) {
            $assets = $block->getAssets();
            foreach (['scripts' => 'script', 'styles' => 'style'] as $kind => $tag) {
                foreach ($assets[$kind] ?? [] as $location) {
                    foreach ($location as $asset) {
                        if (isset($asset['content'])) {
                            $html .= "\n<{$tag}>" . $asset['content'] . "</{$tag}>";
                        }
                    }
                }
            }
            foreach ($assets['html'] ?? [] as $location) {
                foreach ($location as $asset) {
                    $html .= "\n" . ($asset['html'] ?? '');
                }
            }
        }

        return $html;
    }

    private static function dom(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($dom);
    }

    /**
     * Whether the template prints the field with |raw ({{ x.name|...|raw }}).
     */
    private static function printedRaw(string $template, string $name): bool
    {
        $name = preg_quote($name, '/');

        return (bool) preg_match('/\{\{(?:(?!\}\}).)*?[.\'"]' . $name . '\b(?:(?!\}\}).)*\|\s*raw\b(?:(?!\}\}).)*\}\}/s', $template);
    }

    /**
     * Whether the template prints the field where it always shows when the fields are filled:
     * outside of any {% if %}, or inside {% if %} tests that only check filled fields for
     * truthiness ({% if particle.title %}, {% if item.link and item.text %}); collection item
     * fields inside the loop over their collection. Then the marker must show in the output.
     *
     * @param array<string, mixed> $field
     * @param array<string, array<string, mixed>> $filled fields filled with markers
     */
    private static function printedUnconditionally(string $template, array $field, array $filled): bool
    {
        $tokens = preg_split('/(\{%-?\s*(?:if|for|endif|endfor|elseif|else|block|endblock|macro|endmacro|set|endset|apply|endapply|with|endwith)\b.*?-?%\}|\{\{.*?\}\})/s', $template, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        // Stack of open tags: [tag, satisfied (the content always renders), loop variable].
        $stack = [];
        foreach ($tokens as $token) {
            if (preg_match('/^\{%-?\s*(if|for|block|macro|set|apply|with)\b(.*?)-?%\}$/s', $token, $m)) {
                // {% set x = ... %} without endset does not open a block.
                if ($m[1] === 'set' && str_contains($m[2], '=')) {
                    continue;
                }
                $loopVar = null;
                $satisfied = in_array($m[1], ['block', 'apply', 'with'], true);
                if ($m[1] === 'for' && $field['collection'] !== null
                    && preg_match('/^\s*(?:\w+\s*,\s*)?(\w+)\s+in\s+particle\.' . preg_quote($field['collection'], '/') . '\s*$/', $m[2], $mm)) {
                    $satisfied = true;
                    $loopVar = $mm[1];
                } elseif ($m[1] === 'if') {
                    $satisfied = self::testsFilledFields($m[2], $filled, self::loopVariable($stack));
                }
                $stack[] = [$m[1], $satisfied, $loopVar];
            } elseif (preg_match('/^\{%-?\s*(else|elseif)\b/', $token)) {
                // The other branches of an {% if %} do not render when its test is true.
                if ($stack) {
                    $stack[count($stack) - 1][1] = false;
                }
            } elseif (preg_match('/^\{%-?\s*end(if|for|block|macro|set|apply|with)\b/', $token)) {
                array_pop($stack);
            } elseif (str_starts_with($token, '{{')) {
                foreach ($stack as [, $satisfied]) {
                    if (!$satisfied) {
                        continue 2;
                    }
                }
                $owner = $field['collection'] === null ? 'particle' : self::loopVariable($stack);
                if ($owner === null) {
                    continue;
                }
                // Plain output of the value (filters allowed; no default() that could hide it, no ternary).
                if (preg_match('/^\{\{-?\s*' . preg_quote($owner . '.' . $field['path'], '/') . '\s*((\|\s*(e|escape|raw|html|trim|upper|lower|capitalize|title)\b(\([^)]*\))?\s*)*)-?\}\}$/', $token)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<array{string, bool, ?string}> $stack
     */
    private static function loopVariable(array $stack): ?string
    {
        foreach (array_reverse($stack) as [$tag, , $loopVar]) {
            if ($loopVar !== null) {
                return $loopVar;
            }
        }

        return null;
    }

    /**
     * Whether an {% if %} test only checks that filled fields are not empty, so it is true.
     *
     * @param array<string, array<string, mixed>> $filled
     */
    private static function testsFilledFields(string $test, array $filled, ?string $loopVar): bool
    {
        $terms = preg_split('/\s+and\s+/', trim($test)) ?: [];
        foreach ($terms as $term) {
            if (!preg_match('/^\(?\s*(\w+)\.([\w.]+)(\s+is\s+(not\s+empty|defined))?\s*\)?$/', trim($term), $m)) {
                return false;
            }
            $found = false;
            foreach ($filled as $field) {
                if ($m[1] === 'particle' && $field['collection'] === null && $field['path'] === $m[2]) {
                    $found = true;
                } elseif ($loopVar !== null && $m[1] === $loopVar && $field['collection'] !== null && $field['path'] === $m[2]) {
                    $found = true;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return $terms !== [];
    }

    private static function lastSegment(string $path): string
    {
        $parts = explode('.', $path);

        return (string) end($parts);
    }

    /**
     * @param array<string, mixed> $array
     */
    private static function set(array &$array, string $path, mixed $value): void
    {
        $node = &$array;
        foreach (explode('.', $path) as $part) {
            if (!isset($node[$part]) || !is_array($node[$part])) {
                $node[$part] = [];
            }
            $node = &$node[$part];
        }
        $node = $value;
    }

    /**
     * @param array<string, mixed> $array
     */
    private static function get(array $array, string $path): mixed
    {
        foreach (explode('.', $path) as $part) {
            if (!is_array($array) || !array_key_exists($part, $array)) {
                return null;
            }
            $array = $array[$part];
        }

        return $array;
    }
}
