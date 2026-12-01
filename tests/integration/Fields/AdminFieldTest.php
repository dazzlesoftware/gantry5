<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields;

use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * Every administration field type, rendered by the shared admin templates the way
 * the settings pages render it, then "saved": what the administration would post
 * for the rendered form (FormSubmission mirrors the admin save script).
 *
 * The field under test is "f" of particle "test" (`particles.test.f`, posted as
 * `particles[test][f]`). See FieldCatalogue for the expected behaviour per type.
 */
final class AdminFieldTest extends IntegrationTestCase
{
    use RendersAdmin;

    private const PAYLOAD = '"><script>alert(1)</script><img src=x onerror=alert(2)>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
    }

    public static function fieldTypes(): iterable
    {
        foreach (FieldCatalogue::all() as $type => $case) {
            yield $type => [$type, $case + ['kind' => 'value', 'field' => [], 'payload' => true, 'labelled' => true]];
        }
    }

    public static function valueFieldTypes(): iterable
    {
        foreach (self::fieldTypes() as $type => [$name, $case]) {
            if ($case['kind'] !== 'display') {
                yield $type => [$name, $case];
            }
        }
    }

    /**
     * The saved value is shown, and saving the form unchanged keeps it.
     *
     * @dataProvider valueFieldTypes
     */
    public function testSavedValueSurvivesARoundTrip(string $type, array $case): void
    {
        $html = $this->render($type, $case, $case['value'], $case['default'] ?? null);

        self::assertSame($this->expectedPost($case, $case['value']), $this->posted($html), "{$type}: posted value for the saved value");
    }

    /**
     * Without a saved value the field shows (and saves) the default value.
     *
     * @dataProvider valueFieldTypes
     */
    public function testDefaultValueIsUsedWhenNothingIsSaved(string $type, array $case): void
    {
        if (($case['default'] ?? null) === null || $case['default'] === [] || $case['default'] === '') {
            $this->markTestSkipped("{$type}: the field has no default value of its own (it is chosen in the administration).");
        }

        $html = $this->render($type, $case, null, $case['default']);

        $expected = array_key_exists('posted_default', $case) ? $case['posted_default'] : $this->expectedPost($case, $case['default']);
        self::assertSame($expected, $this->posted($html), "{$type}: posted value for the default");
    }

    /**
     * Values are text: markup in a saved value is escaped in the form, and saving the
     * form posts the original text back (not double-escaped, not stripped).
     *
     * @dataProvider valueFieldTypes
     */
    public function testValuesAreEscapedAndKeptIntact(string $type, array $case): void
    {
        if ($case['payload'] === false) {
            // Booleans and choices: the label is the free text of these fields.
            $html = $this->render($type, $case + ['field' => []], $case['value'], null, ['label' => self::PAYLOAD]);
            $this->assertNoInjectedMarkup($html, $type);
            self::assertStringContainsString(htmlspecialchars('<script>', ENT_QUOTES), $html, "{$type}: the label is shown as text");

            return;
        }

        $value = $this->payloadValue($case);
        $html = $this->render($type, $case, $value, null);

        $this->assertNoInjectedMarkup($html, $type);
        self::assertSame($this->expectedPost($case, $value), $this->posted($html), "{$type}: posted value for markup in the saved value");
    }

    /**
     * Label, description (tooltip) and the field's CSS class are rendered from the blueprint.
     *
     * @dataProvider fieldTypes
     */
    public function testLabelAndDescription(string $type, array $case): void
    {
        if (!$case['labelled']) {
            $this->addToAssertionCount(1);

            return;
        }
        $description = 'Explains the "field" & <its> use';
        $html = $this->render($type, $case, $case['value'] ?? null, null, ['label' => 'Field Label', 'description' => $description]);
        $xpath = (new FormSubmission($html))->xpath();

        if ($type === 'container.set') {
            // A group of fields: its label is a heading (field.tag, default h5) above the fields.
            self::assertSame('Field Label', trim((string) $xpath->query('//h5')->item(0)?->textContent), "{$type}: heading");

            return;
        }

        $wrapper = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' settings-param ')]")->item(0);
        self::assertInstanceOf(\DOMElement::class, $wrapper, "{$type}: field wrapper");
        self::assertStringContainsString(str_replace('.', '-', $type), $wrapper->getAttribute('class'), "{$type}: wrapper class names the field type");

        $title = $xpath->query("//*[contains(@class, 'settings-param-title')]")->item(0);
        self::assertNotNull($title, "{$type}: label element");
        self::assertStringContainsString('Field Label', $title->textContent, "{$type}: label text");
        $tip = $xpath->query("//*[contains(@class, 'settings-param-title')]//*[@data-tip]")->item(0);
        self::assertInstanceOf(\DOMElement::class, $tip, "{$type}: description tooltip");
        self::assertSame($description, $tip->getAttribute('data-tip'), "{$type}: the description is one intact attribute");
    }

    /**
     * Labels are translated through the GENESIS_FORM_FIELD_<scope>_<name>_LABEL key.
     *
     * @dataProvider fieldTypes
     */
    public function testLabelIsTranslated(string $type, array $case): void
    {
        if (!$case['labelled']) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->siteFile('admin/translations/en/form.yaml', "GENESIS_FORM_FIELD_PARTICLES_TEST_F_LABEL: 'Translated Label'\n");
        $this->genesis['locator']->addPath('genesis-admin', '', [substr($this->site, strlen(GENESIS_ROOT) + 1) . '/admin'], true);

        $html = $this->render($type, $case, $case['value'] ?? null, null, ['label' => 'Untranslated']);

        self::assertStringContainsString('Translated Label', $html, "{$type}: translated label");
        // Also in aria-label, title and tooltip attributes (screen readers).
        self::assertStringNotContainsString('Untranslated', $html, "{$type}: the blueprint label is replaced");
    }

    /**
     * Required fields are marked in the label and required by the browser (the save
     * script runs the browser's validation): `required: true` (blueprint convention)
     * and `validate.required` both count.
     *
     * @dataProvider valueFieldTypes
     */
    public function testRequiredFields(string $type, array $case): void
    {
        if (isset(self::ALWAYS_REQUIRED[$type])) {
            $xpath = (new FormSubmission($this->render($type, $case, null, null)))->xpath();
            $controls = $xpath->query('//*[@name]');
            self::assertGreaterThan(0, $controls->length);
            self::assertSame($controls->length, $xpath->query('//*[@name][@required]')->length, "{$type}: " . self::ALWAYS_REQUIRED[$type]);

            return;
        }
        if (isset(self::NOT_REQUIRABLE[$type]) || in_array($case['kind'], ['group', 'json'], true) || !$case['labelled']) {
            // Containers and collections: their child fields are required; hidden fields cannot be
            // required by the browser; NOT_REQUIRABLE: why not.
            $this->addToAssertionCount(1);

            return;
        }

        foreach ([['required' => true], ['validate' => ['required' => true]]] as $rule) {
            $html = $this->render($type, $case, null, null, $rule);
            $xpath = (new FormSubmission($html))->xpath();

            self::assertSame(1, $xpath->query("//*[contains(@class, 'settings-param-title')]//*[@class='required']")->length, "{$type}: required marker for " . json_encode($rule));
            self::assertGreaterThan(0, $xpath->query('//*[@name][@required]')->length, "{$type}: required attribute for " . json_encode($rule));
        }

        $html = $this->render($type, $case, null, null);
        self::assertStringNotContainsString('class="required"', $html, "{$type}: optional fields have no marker");
        self::assertSame(0, (new FormSubmission($html))->xpath()->query('//*[@name][@required]')->length, "{$type}: optional fields are not required");
    }

    /**
     * Fields that are always required.
     */
    private const ALWAYS_REQUIRED = [
        'genesis.atoms' => 'inheriting an atom needs the atom to inherit from',
        'genesis.particles' => 'inheriting a particle needs the particle to inherit from',
    ];

    /**
     * Fields whose input is completed by a script (pickers, enhanced selects) or which always
     * have a value: the browser cannot require them. Their templates do not support `required`.
     */
    private const NOT_REQUIRABLE = [
        'input.multicheckbox' => 'value kept in a hidden input by fields/multicheckbox.js',
        'select.date' => 'options always include a value',
        'genesis.outlines' => 'always has the base outline',
        'menu.list' => 'always has "Use Default"',
        'menu.item' => 'always has "Active Item"',
        'content.source' => 'always has Manual Content',
        'content.ordering' => 'always has an ordering',
        'select.selectize' => 'selectize replaces the select',
        'input.selectize' => 'selectize replaces the input',
        'content.items' => 'selectize replaces the input',
        'content.terms' => 'selectize replaces the input',
        'input.block-variations' => 'selectize replaces the input',
        'input.section-variations' => 'selectize replaces the input',
        'input.imagepicker' => 'filled by the file picker',
        'input.filepicker' => 'filled by the file picker',
        'input.videopicker' => 'filled by the file picker',
        'input.icon' => 'filled by the icon picker',
        'input.fonts' => 'filled by the font picker',
        'input.colorpicker' => 'filled by the colour picker',
        'input.color' => 'a colour input always has a value',
        'enable.enable' => 'on/off, always has a value',
        'key.key' => 'defaults to the collection key',
    ];

    /**
     * `show_when` (conditional visibility) gives the controlling field's form name to the admin script.
     *
     * @dataProvider fieldTypes
     */
    public function testShowWhen(string $type, array $case): void
    {
        if (!$case['labelled'] || in_array($type, ['container.set', 'container.tabs'], true)) {
            $this->addToAssertionCount(1);

            return;
        }
        $html = $this->render($type, $case, $case['value'] ?? null, null, ['show_when' => ['field' => 'source', 'value' => 'manual']]);
        $node = (new FormSubmission($html))->xpath()->query('//*[@data-show-when]')->item(0);

        self::assertInstanceOf(\DOMElement::class, $node, "{$type}: data-show-when");
        self::assertSame(['field' => 'particles[test][source]', 'value' => 'manual'], json_decode($node->getAttribute('data-show-when'), true), "{$type}: show_when");
    }

    /**
     * Outline overrides: in an outline, each field has an override toggle. Unchecked,
     * the field inherits (nothing is saved); checked, the value is saved.
     *
     * @dataProvider valueFieldTypes
     */
    public function testOverrideToggleDecidesWhatIsSaved(string $type, array $case): void
    {
        if (in_array($case['kind'], ['group'], true) || !$case['labelled'] || ($case['overridable'] ?? true) === false) {
            // Containers are not overridable themselves; their child fields are.
            $this->addToAssertionCount(1);

            return;
        }

        $inherited = $this->render($type, $case, null, $case['default'] ?? null, [], ['overrideable' => true]);
        $toggle = (new FormSubmission($inherited))->xpath()->query("//input[contains(@class, 'settings-param-toggle')]")->item(0);
        self::assertInstanceOf(\DOMElement::class, $toggle, "{$type}: override toggle");
        self::assertFalse($toggle->hasAttribute('checked'), "{$type}: not overridden without a saved value");
        self::assertSame([], $this->posted($inherited, false), "{$type}: an inherited value is not saved");

        $overridden = $this->render($type, $case, $case['value'], $case['default'] ?? null, [], ['overrideable' => true]);
        $toggle = (new FormSubmission($overridden))->xpath()->query("//input[contains(@class, 'settings-param-toggle')]")->item(0);
        self::assertTrue($toggle->hasAttribute('checked'), "{$type}: overridden when the outline has a value");
        self::assertSame($this->expectedPost($case, $case['value']), $this->posted($overridden), "{$type}: an overridden value is saved");
    }

    /**
     * Accessibility: every visible form control has an accessible name and ids are unique.
     *
     * @dataProvider fieldTypes
     */
    public function testControlsHaveAccessibleNamesAndUniqueIds(string $type, array $case): void
    {
        $html = $this->render($type, $case, $case['value'] ?? null, $case['default'] ?? null);
        $xpath = (new FormSubmission($html))->xpath();

        $unnamed = [];
        foreach ($xpath->query("//input[not(@type='hidden')] | //select | //textarea | //button") as $control) {
            \assert($control instanceof \DOMElement);
            $id = $control->getAttribute('id');
            $named = trim($control->getAttribute('aria-label')) !== ''
                || $control->hasAttribute('aria-labelledby')
                || trim($control->getAttribute('title')) !== ''
                || ($control->tagName === 'button' && trim($control->textContent) !== '')
                || in_array($control->getAttribute('type'), ['submit', 'reset'], true)
                || ($control->getAttribute('type') === 'image' && $control->getAttribute('alt') !== '')
                || ($id !== '' && $xpath->query('//label[@for=' . $this->xpathLiteral($id) . ']')->length > 0)
                || $xpath->query('ancestor::label', $control)->length > 0;
            if (!$named && !$this->insideTemplate($xpath, $control)) {
                $unnamed[] = $control->tagName . '[name=' . $control->getAttribute('name') . ']';
            }
        }
        self::assertSame([], $unnamed, "{$type}: controls without an accessible name");

        $ids = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }
        self::assertSame([], array_keys(array_filter(array_count_values($ids), static fn (int $n): bool => $n > 1)), "{$type}: duplicate ids");
    }

    /**
     * Field types render without a value or default (a new particle, a cleared field).
     *
     * @dataProvider fieldTypes
     */
    public function testRendersWithoutValueOrDefault(string $type, array $case): void
    {
        $html = $this->render($type, $case, null, null);
        $this->assertNoInjectedMarkup($html, $type);
        if ($case['kind'] === 'value') {
            $control = $this->control($html, $case);
            self::assertNotNull($control, "{$type}: the control is rendered");
        }
    }

    // ---------------------------------------------------------------------------------

    private function render(string $type, array $case, mixed $value, mixed $default, array $field = [], array $context = []): string
    {
        $blueprint = ['type' => $type] + $field + ($case['field'] ?? []) + ['label' => 'Test Field'];
        if (array_key_exists('default', $case) && $default !== null) {
            $blueprint['default'] = $default;
        }
        $data = $value === null ? [] : ['particles' => ['test' => ['f' => $value]]];
        $defaults = $default === null ? [] : ['particles' => ['test' => ['f' => $default]]];

        return $this->renderFields(['f' => $blueprint], $data, $defaults, $context);
    }

    /**
     * The value at particles.test.f of what the administration posts (null: nothing).
     */
    private function posted(string $html, bool $onlyField = true): mixed
    {
        $posted = (new FormSubmission($html))->posted();

        return $onlyField ? ($posted['particles']['test']['f'] ?? null) : $posted;
    }

    private function expectedPost(array $case, mixed $value): mixed
    {
        if ($value === ($case['value'] ?? null) && array_key_exists('posted', $case)) {
            return $case['posted'];
        }

        return match ($case['kind']) {
            'boolean' => $value ? '1' : '0',
            'json' => $value === null ? null : $value,
            'jsonstring' => $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE),
            'group' => array_map('strval', $value),
            'checkboxes' => $value,
            default => is_array($value) ? implode(',', $value) : (string) $value,
        };
    }

    private function payloadValue(array $case): mixed
    {
        return match ($case['kind']) {
            'jsonstring' => ['particle' => 'logo', 'title' => self::PAYLOAD],
            'json' => is_array($case['value']) && array_is_list($case['value'])
                ? array_map(static fn (array $item): array => array_map(static fn (): string => self::PAYLOAD, $item), $case['value'])
                : array_map(static fn ($v) => is_array($v) ? $v : self::PAYLOAD, $case['value']),
            'group' => array_map(static fn ($v) => $v === '1' || $v === '0' ? $v : self::PAYLOAD, $case['value']),
            default => self::PAYLOAD,
        };
    }

    private function assertNoInjectedMarkup(string $html, string $type): void
    {
        $xpath = (new FormSubmission($html))->xpath();
        self::assertSame(0, $xpath->query('//script')->length, "{$type}: no script element");
        self::assertSame(0, $xpath->query('//*[@onerror]')->length, "{$type}: no event handler attribute");
    }

    private function control(string $html, array $case): ?\DOMElement
    {
        $xpath = (new FormSubmission($html))->xpath();
        $node = $xpath->query($case['control'] ?? '//*[@name=' . $this->xpathLiteral(FieldCatalogue::NAME) . ']')->item(0);

        return $node instanceof \DOMElement ? $node : null;
    }

    private function insideTemplate(\DOMXPath $xpath, \DOMElement $node): bool
    {
        // Hidden item templates (collections) are cloned by the admin scripts.
        return $xpath->query('ancestor::*[@data-collection-template or @data-keyvalue-template or @style="display: none"]', $node)->length > 0;
    }

    private function xpathLiteral(string $value): string
    {
        return !str_contains($value, "'") ? "'{$value}'" : 'concat(\'' . str_replace("'", "', \"'\", '", $value) . '\')';
    }
}
