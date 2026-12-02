<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\Validation;
use PHPUnit\Framework\TestCase;

/**
 * Server-side validation and filtering of field values (Genesis\Component\Config\Validation,
 * used through BlueprintSchema::validate() / filter()).
 *
 * Every type_*, filter_* and validate_* method of Validation must have cases here
 * (testEveryRuleHasCases), so a new rule cannot be added untested.
 */
final class ValidationTest extends TestCase
{
    /**
     * [rule method => list of [value, field blueprint, valid?]]
     */
    private const VALID = [
        'type_Input_Text' => [
            ['Hello', [], true],
            [42, [], true],
            [['array'], [], false],
            ["two\nlines", [], false],
            ['abc', ['validate' => ['min' => 3, 'max' => 5]], true],
            ['ab', ['validate' => ['min' => 3]], false],
            ['abcdef', ['validate' => ['max' => 5]], false],
            // Length a whole number of steps: 4 and 6 for step 2.
            ['abcd', ['validate' => ['step' => 2]], true],
            ['abcde', ['validate' => ['step' => 2]], false],
            // Only CR and LF are line breaks (an HTML text input strips them; U+2028 can be typed).
            ["two\rlines", [], false],
            ["one\u{2028}line", [], true],
            // Multiline text (textarea rules) and a step of 0 (no step).
            ["two\nlines", ['validate' => ['multiline' => true]], true],
            ['abc', ['validate' => ['step' => 0]], true],
            // Lengths in characters, not bytes (minlength and maxlength count characters).
            ['héllo', ['validate' => ['min' => 5, 'max' => 5]], true],
            ["日本語", ['validate' => ['max' => 3]], true],
            ["日本語", ['validate' => ['min' => 4]], false],
            ["日本語の", ['validate' => ['max' => 3]], false],
            ["日本", ['validate' => ['step' => 2]], true],
        ],
        'type_Textarea_Textarea' => [["two\nlines", [], true], [[], [], false]],
        'type_Input_Password' => [['secret', [], true], [['x'], [], false]],
        'type_Input_Hidden' => [['value', [], true], [['x'], [], false]],
        'type_Input_CommaList' => [['a, b, c', [], true], [['a', 'b'], [], true], ['@object', [], false]],
        'type_Checkboxes_Checkboxes' => [
            [['a', 'b'], ['options' => ['a' => 'A', 'b' => 'B']], true],
            [['a', 'z'], ['options' => ['a' => 'A', 'b' => 'B']], false],
            [['a'], ['options' => ['a' => 'A', 'b' => 'B'], 'validate' => ['min' => 2]], false],
            [['a' => true], ['options' => ['a' => 'A'], 'use' => 'keys'], true],
        ],
        'type_Input_Checkbox' => [['1', [], true], ['', [], true], ['yes', [], false], ['yes', ['value' => 'yes'], true], [true, [], true], [false, [], true], [['1'], [], false]],
        // Stored checkboxes are true or false (layouts, presets); posted ones "1".
        'type_Checkbox' => [[true, [], true], [false, [], true], ['1', [], true], [1, [], true], ['0', [], true], ['yes', [], false], [['1'], [], false]],
        'type_Enable_Enable' => [[true, [], true], [false, [], true], ['1', [], true], ['0', [], true], [1, [], true], [0, [], true], ['2', [], false], ['on', [], false], [['1'], [], false]],
        'type_Input_Radio' => [['a', ['options' => ['a' => 'A']], true], ['z', ['options' => ['a' => 'A']], false]],
        'type_Toggle_Toggle' => [['1', ['options' => [0 => 'Off', 1 => 'On']], true], ['5', ['options' => [0 => 'Off', 1 => 'On']], false]],
        'type_Input_File' => [[['name' => 'a.pdf'], [], true]],
        'type_Select_Select' => [['b', ['options' => ['a' => 'A', 'b' => 'B']], true], ['x', ['options' => ['a' => 'A', 'b' => 'B']], false]],
        'type_Select_Selectize' => [
            ['b', ['options' => ['a' => 'A', 'b' => 'B']], true],
            ['x', ['options' => ['a' => 'A', 'b' => 'B']], false],
            // multiple: a list of options.
            [['a', 'b'], ['options' => ['a' => 'A', 'b' => 'B'], 'multiple' => true], true],
            [['a', 'x'], ['options' => ['a' => 'A', 'b' => 'B'], 'multiple' => true], false],
            [[['a']], ['options' => ['a' => 'A']], false],
            // Options given to selectize (no field options), or created by the editor.
            ['anything', ['selectize' => ['options' => [['value' => 'a']]]], true],
            ['new', ['options' => ['a' => 'A'], 'selectize' => ['create' => true]], true],
        ],
        'type_Collection_List' => [[[['title' => 'First'], ['title' => 'Second']], [], true], [[], [], true], ['First', [], false]],
        'type_Collection_Keyvalue' => [
            [[['author' => 'Ada'], ['year' => 1843]], [], true],
            [[], [], true],
            ['author=Ada', [], false],
            [['author'], [], false],
            [[['author' => ['nested']]], [], false],
        ],
        'type_Input_Number' => [
            ['12', [], true],
            ['1.5', [], true],
            ['abc', [], false],
            ['5', ['validate' => ['min' => 6]], false],
            ['11', ['validate' => ['max' => 10]], false],
            // A whole number of steps above the minimum.
            ['10', ['validate' => ['step' => 5]], true],
            ['11', ['validate' => ['step' => 5]], false],
            ['7', ['validate' => ['min' => 2, 'step' => 5]], true],
            ['0.3', ['validate' => ['step' => 0.1]], true],
        ],
        'type_Input_Range' => [['5', ['validate' => ['min' => 0, 'max' => 10]], true], ['15', ['validate' => ['min' => 0, 'max' => 10]], false]],
        'type_Input_Color' => [['#336699', [], true], ['#fff', [], true], ['#ffff', [], false], ['red', [], false], ['336699', [], false]],
        'type_Input_Email' => [['name@example.com', [], true], ['name@', [], false]],
        'type_Input_Url' => [['https://example.com/a?b=1', [], true], ['not a url', [], false]],
        'type_Input_Datetime' => [
            ['2026-12-01 10:30', [], true], ['yesterday', [], true], ['not a date', [], false], [12345, [], false], ['@DateTime', [], true],
            ['01.12.2026', ['validate' => ['format' => 'd.m.Y']], true], ['2026-12-01', ['validate' => ['format' => 'd.m.Y']], false],
        ],
        'type_Input_DatetimeLocal' => [['2026-12-01T10:30', [], true], ['nope', [], false]],
        'type_Input_Date' => [['2026-12-01', [], true], ['2026-13-01', [], false], ['01/12/2026', [], false]],
        'type_Input_Time' => [['10:30', [], true], ['23:59', [], true], ['25:00', [], false]],
        'type_Input_Month' => [['2026-12', [], true], ['2026-13', [], false]],
        'type_Input_Week' => [['2026-W48', [], true], ['2026-48', [], false], [['2026-W48'], [], false], ['01.12.2026', ['validate' => ['format' => 'd.m.Y']], true]],
        'type_Input_Yaml' => [["a: 1\nb: [1, 2]", [], true], ["a: [1, 2", [], false]],
        'type_Novalidate' => [[['anything'], [], true]],
        'type_Bool' => [[true, [], true], ['1', [], true], ['0', [], true], ['yes', [], false]],
        'typeArray' => [
            [['a'], [], true], ['a', [], false], [['a', 'b', 'c'], ['multiple' => true, 'validate' => ['max' => 2]], false],
            // A whole number of steps above the minimum.
            [['a', 'b', 'c'], ['multiple' => true, 'validate' => ['min' => 1, 'step' => 2]], true],
            [['a', 'b'], ['multiple' => true, 'validate' => ['min' => 1, 'step' => 2]], false],
            [['a', 'b'], ['multiple' => true, 'validate' => ['step' => 2]], true],
        ],
    ];

    /**
     * [rule => list of [value, params, valid?]] for the validate.<rule> rules.
     */
    private const RULES = [
        'validate_Required' => [['', true, false], ['0', true, true], [[], true, false], [['a'], true, true], ['', false, true]],
        'validate_Pattern' => [
            ['abc', '[a-z]+', true], ['abc1', '[a-z]+', false], [123, '\d+', true], [['x'], '.*', false],
            // As the HTML attribute: the whole value matches the whole pattern.
            ['ab', 'a|b', false], ['b', 'a|b', true],
            ['10px', '\d+(\.\d+){0,1}(rem|em|px)', true], ['10', '\d+(\.\d+){0,1}(rem|em|px)', false],
            ['a`b', 'a`b', true],
            // Browsers ignore an invalid pattern.
            ['abc', '[a-', true],
        ],
        'validate_Alpha' => [['abc', true, true], ['ab1', true, false], [12, true, false]],
        'validate_Alnum' => [['ab1', true, true], ['ab-1', true, false], [12, true, true]],
        'validate_Bool' => [[true, true, true], ['0', true, true], ['maybe', true, false]],
        'validate_Digit' => [['123', true, true], ['12.3', true, false], [123, true, true]],
        'validate_Float' => [['1.5', true, true], ['abc', true, false]],
        'validate_Hex' => [['ff00aa', true, true], ['xyz', true, false], [10, true, true]],
        'validate_Int' => [['12', true, true], ['1.5', true, false], ['abc', true, false]],
        'validate_Array' => [[[], true, true], ['@ArrayObject', true, true], ['a', true, false]],
        'validate_Json' => [['{"a":1}', true, true], ['[]', true, true], ['0', true, true], ['false', true, true], ['{a:1}', true, false], [['a'], true, false]],
    ];

    /**
     * [field type or validate.type => list of [value, field blueprint, filtered value]]
     */
    private const FILTERS = [
        'filter_Input_Text' => [['input.text', 42, [], '42'], ['input.text', 'abc', [], 'abc']],
        'filter_Input_Number' => [['input.number', '12', [], 12], ['input.number', '1.5', [], 1.5]],
        'filter_Input_Range' => [['input.range', '7', [], 7]],
        'filter_Input_DateTime' => [['input.datetime', '2026-12-01 10:30', [], '2026-12-01 10:30:00']],
        'filter_Checkboxes_Checkboxes' => [['checkboxes.checkboxes', ['a', 'b'], ['options' => ['a' => 'A', 'b' => 'B']], ['a', 'b']], ['checkboxes.checkboxes', ['a' => '1'], ['options' => ['a' => 'A'], 'use' => 'keys'], ['a' => true]]],
        'filter_Input_File' => [['input.file', ['one', 'two'], [], 'one'], ['input.file', ['one', 'two'], ['multiple' => true], ['one', 'two']], ['input.file', 'one', [], 'one']],
        'filter_Input_CommaList' => [['input.commalist', 'a, b ,c', [], ['a', 'b', 'c']], ['input.commalist', ['a', 'b'], [], ['a', 'b']]],
        'filter_Input_Yaml' => [['input.yaml', "a: 1\n", [], ['a' => 1]], ['input.yaml', 'a: [1', [], null]],
        'filter_Novalidate' => [['novalidate', ['x' => 1], [], ['x' => 1]]],
        'filter_Bool' => [['bool', '1', [], true], ['bool', '0', [], false]],
        'filter_Int' => [['int', '12abc', [], 12]],
        'filter_Float' => [['float', '1.25', [], 1.25]],
        'filterArray' => [
            ['checkboxes.checkboxes', ['a,b', 'c'], ['options' => ['a' => 'A', 'b' => 'B', 'c' => 'C'], 'multiple' => true], [['a', 'b'], ['c']]],
            ['checkboxes.checkboxes', [''], [], null],
            ['checkboxes.checkboxes', [['a', ' b'], 'c'], ['multiple' => true], [['a', 'b'], ['c']]],
        ],
    ];

    /**
     * Objects cannot be constants: '@object' is an object, '@ArrayObject' an ArrayObject, '@DateTime' a date.
     */
    private static function value(mixed $value): mixed
    {
        return match ($value) {
            '@object' => new \stdClass(),
            '@ArrayObject' => new \ArrayObject(),
            '@DateTime' => new \DateTime('2026-12-01'),
            default => $value,
        };
    }

    public function testEveryRuleHasCases(): void
    {
        $methods = array_map(static fn (\ReflectionMethod $m): string => $m->getName(), (new \ReflectionClass(Validation::class))->getMethods(\ReflectionMethod::IS_STATIC));
        $rules = array_values(array_filter($methods, static fn (string $m): bool => (bool) preg_match('/^(type|filter|validate)(_|Array$)/', $m)));

        $covered = array_merge(array_keys(self::VALID), array_keys(self::RULES), array_keys(self::FILTERS));
        self::assertSame([], array_values(array_diff($rules, $covered)), 'Validation rules without test cases.');
        self::assertSame([], array_values(array_diff($covered, $rules)), 'Test cases for rules that do not exist.');
    }

    public static function typeCases(): iterable
    {
        foreach (self::VALID as $method => $cases) {
            foreach ($cases as $i => [$value, $field, $valid]) {
                yield "{$method} #{$i}" => [$method, self::value($value), $field, $valid];
            }
        }
    }

    /**
     * @dataProvider typeCases
     */
    public function testTypeRules(string $method, mixed $value, array $field, bool $valid): void
    {
        $field += ['name' => 'f'];
        // Some rules are protected (only reached through Validation::validate()).
        $rule = new \ReflectionMethod(Validation::class, $method);
        self::assertSame($valid, $rule->invoke(null, $value, $field['validate'] ?? [], $field), "{$method}(" . json_encode($value) . ')');
    }

    public static function ruleCases(): iterable
    {
        foreach (self::RULES as $method => $cases) {
            foreach ($cases as $i => [$value, $params, $valid]) {
                yield "{$method} #{$i}" => [$method, self::value($value), $params, $valid];
            }
        }
    }

    /**
     * @dataProvider ruleCases
     */
    public function testValidationRules(string $method, mixed $value, mixed $params, bool $valid): void
    {
        self::assertSame($valid, Validation::{$method}($value, $params), "{$method}(" . json_encode($value) . ')');
    }

    public static function filterCases(): iterable
    {
        foreach (self::FILTERS as $method => $cases) {
            foreach ($cases as $i => [$type, $value, $field, $filtered]) {
                yield "{$method} #{$i}" => [$method, $type, $value, $field, $filtered];
            }
        }
    }

    /**
     * Validation::filter() picks the filter of the field type (or validate.type).
     *
     * @dataProvider filterCases
     */
    public function testFilters(string $method, string $type, mixed $value, array $field, mixed $filtered): void
    {
        $blueprint = $field + ['name' => 'f'];
        if (in_array($type, ['bool', 'int', 'float', 'novalidate', 'input.commalist', 'input.yaml'], true)) {
            $blueprint += ['type' => 'input.text', 'validate' => ['type' => $type]];
        } else {
            $blueprint += ['type' => $type];
        }

        self::assertSame($filtered, Validation::filter($value, $blueprint), "{$method} for " . json_encode($value));
    }

    /**
     * Regression: Validation::filter() turned the field type "input.number" into the method
     * name "filter_Input.number", which does not exist, so every value was filtered as text
     * (numbers stayed strings, arrays became "Array").
     */
    public function testFilterUsesTheFilterOfTheFieldType(): void
    {
        self::assertSame(12, Validation::filter('12', ['type' => 'input.number', 'name' => 'n']));
        self::assertSame(['a', 'b'], Validation::filter(['a', 'b'], ['type' => 'checkboxes.checkboxes', 'name' => 'n', 'options' => ['a' => 'A', 'b' => 'B']]));
    }

    /**
     * Regression: formatted dates and times were compared with gmdate(), so on a server
     * outside UTC every time ("10:30" became "15:30") and dates near midnight were invalid.
     */
    public function testDatesAndTimesDoNotDependOnTheServerTimeZone(): void
    {
        $zone = date_default_timezone_get();
        try {
            foreach (['America/Toronto', 'Asia/Tokyo', 'Pacific/Kiritimati'] as $timezone) {
                date_default_timezone_set($timezone);
                self::assertTrue(Validation::type_Input_Time('10:30', [], []), "time in {$timezone}");
                self::assertTrue(Validation::type_Input_Date('2026-12-01', [], []), "date in {$timezone}");
                self::assertTrue(Validation::type_Input_Month('2026-12', [], []), "month in {$timezone}");
            }
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testEmptyOptionalValuesAreNotValidatedOrKept(): void
    {
        self::assertSame([], Validation::validate('', ['type' => 'input.email', 'name' => 'email']));
        self::assertSame([], Validation::validate(null, ['type' => 'input.number', 'name' => 'count']));
        self::assertNull(Validation::filter('', ['type' => 'input.number', 'name' => 'count']));
    }

    public function testMessagesNameTheField(): void
    {
        $messages = Validation::validate('abc', ['type' => 'input.number', 'name' => 'count', 'label' => 'Item count']);
        self::assertSame(['count'], array_keys($messages));
        self::assertStringContainsString('Item count', $messages['count'][0]);

        $custom = Validation::validate('abc', ['type' => 'input.number', 'name' => 'count', 'validate' => ['message' => 'Enter a number']]);
        self::assertSame(['count' => ['Enter a number']], $custom);
    }

    public function testRequiredValuesAreValidated(): void
    {
        $field = ['type' => 'input.text', 'name' => 'title', 'label' => 'Title', 'validate' => ['required' => true]];
        self::assertNotSame([], Validation::validate('', $field), 'An empty required value is invalid.');
        self::assertSame([], Validation::validate('Home', $field));
    }

    /**
     * Fields without a type are text; validate.type replaces the field type; file fields
     * without an uploaded file are empty (UPLOAD_ERR_NO_FILE, for one or several files).
     */
    public function testTypelessFieldsAndEmptyUploads(): void
    {
        self::assertSame([], Validation::validate('text', ['name' => 'plain']));
        self::assertSame(['plain' => ['Invalid input in field: "Plain"']], Validation::validate(['x'], ['name' => 'plain']), 'The name when there is no label.');
        self::assertSame('5', Validation::filter(5, ['name' => 'plain']));
        self::assertSame([], Validation::validate('12', ['type' => 'input.text', 'name' => 'n', 'validate' => ['type' => 'input.number']]));
        self::assertNotSame([], Validation::validate('abc', ['type' => 'input.text', 'name' => 'n', 'validate' => ['type' => 'input.number']]));

        $file = ['type' => 'input.file', 'name' => 'upload'];
        foreach ([['error' => UPLOAD_ERR_NO_FILE], ['error' => [UPLOAD_ERR_NO_FILE]]] as $value) {
            self::assertSame([], Validation::validate($value, $file));
            self::assertNull(Validation::filter($value, $file));
        }
        self::assertSame(['error' => UPLOAD_ERR_OK, 'name' => 'a.pdf'], Validation::filter(['error' => UPLOAD_ERR_OK, 'name' => 'a.pdf'], $file + ['multiple' => true]));
        self::assertSame(UPLOAD_ERR_NO_FILE, Validation::filter(['error' => UPLOAD_ERR_NO_FILE], $file + ['validate' => ['required' => true]]), 'Required: kept (and invalid).');
    }

    /**
     * Regression: a single uploaded file (its "error" an integer, not UPLOAD_ERR_NO_FILE) was
     * passed to in_array() as the list of errors: validate() and filter() threw a TypeError.
     */
    public function testUploadedSingleFileIsValidatedAndFiltered(): void
    {
        $file = ['type' => 'input.file', 'name' => 'upload'];
        $upload = ['name' => 'a.pdf', 'error' => UPLOAD_ERR_OK];

        self::assertSame([], Validation::validate($upload, $file));
        self::assertSame('a.pdf', Validation::filter($upload, $file), 'One file: the first value.');
    }

    public function testUnknownTypesAreValidatedAsText(): void
    {
        self::assertSame([], Validation::validate('text', ['type' => 'input.icon', 'name' => 'icon']));
        self::assertNotSame([], Validation::validate(['x'], ['type' => 'input.icon', 'name' => 'icon']));
    }

    /**
     * Text lengths are counted in characters, with or without mbstring.
     */
    public function testTextLengthsAreCountedInCharacters(): void
    {
        $length = new \ReflectionMethod(Validation::class, 'textLength');
        $fallback = new \ReflectionMethod(Validation::class, 'textLengthWithoutMbstring');
        foreach (['' => 0, 'abc' => 3, 'héllo' => 5, '日本語' => 3, "a\u{1F600}b" => 3, "\u{10FFFF}" => 1] as $text => $characters) {
            $text = (string) $text;
            self::assertSame($characters, $length->invoke(null, $text), $text);
            self::assertSame($characters, $fallback->invoke(null, $text), "Without mbstring: {$text}");
        }

        // A field with a maximum length in the blueprint (maxlength), as the browser counts it.
        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => ['name' => ['type' => 'input.text', 'label' => 'Name', 'maxlength' => 4]]]]);
        $schema->validate(['name' => 'Zoë!']);
        $this->expectException(\Genesis\Component\Config\ValidationException::class);
        $schema->validate(['name' => 'Zoë!!']);
    }

    /**
     * Tabs and their panes only lay out the fields (as forms/fields/container/tabs.html.twig
     * renders them): the fields of the panes are fields of the parent of the tabs, a collection
     * item or the form. A set (container.set) keeps its name ("bootstrap5.enabled").
     */
    public function testTheFieldsOfTabsBelongToTheParentOfTheTabs(): void
    {
        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => [
            '_tabs' => ['type' => 'container.tabs', 'fields' => [
                '_tab_feed' => ['label' => 'Feed', 'fields' => [
                    '.feed' => ['type' => 'collection.list', 'label' => 'Feed', 'array' => true, 'fields' => [
                        '.title' => ['type' => 'input.text', 'label' => 'Feed Title', 'pattern' => '[a-z]+'],
                    ]],
                ]],
                '_tab_options' => ['label' => 'Options', 'fields' => [
                    'limit' => ['type' => 'input.number', 'label' => 'Limit', 'max' => 5],
                ]],
            ]],
            'tabs' => ['type' => 'collection.list', 'label' => 'Tabs', 'array' => true, 'fields' => [
                '_tabs' => ['type' => 'container.tabs', 'fields' => [
                    '_tab_items' => ['label' => 'Items', 'fields' => [
                        '.items' => ['type' => 'collection.list', 'label' => 'Items', 'array' => true, 'fields' => [
                            '.image' => ['type' => 'input.text', 'label' => 'Image', 'pattern' => '[a-z]+'],
                        ]],
                    ]],
                    '_tab_articles' => ['label' => 'Articles', 'fields' => [
                        '.article.featured' => ['type' => 'select.select', 'label' => 'Featured', 'options' => ['only' => 'Only']],
                    ]],
                ]],
            ]],
            'bootstrap5' => ['type' => 'container.set', 'fields' => [
                '.enabled' => ['type' => 'input.checkbox', 'label' => 'Framework'],
            ]],
        ]]]);

        $names = array_keys($schema->getState()['items']);
        foreach (['feed', 'feed.*.title', 'limit', 'tabs', 'tabs.*.items', 'tabs.*.items.*.image', 'tabs.*.article.featured', 'bootstrap5.enabled'] as $name) {
            self::assertContains($name, $names);
        }
        foreach ($names as $name) {
            self::assertStringNotContainsString('_tab', (string) $name, 'Tabs and panes are not fields.');
        }

        $schema->validate(['feed' => [['title' => 'ok']], 'limit' => 5, 'tabs' => [['items' => [['image' => 'ok']], 'article' => ['featured' => 'only']]]]);
        foreach ([
            'Feed Title' => ['feed' => [['title' => 'Not Valid']]],
            'Limit' => ['limit' => 6],
            'Image' => ['tabs' => [['items' => [['image' => 'ok'], ['image' => 'Not Valid']]]]],
            'Featured' => ['tabs' => [['article' => ['featured' => 'all']]]],
        ] as $label => $data) {
            try {
                $schema->validate($data);
                self::fail("{$label} is validated.");
            } catch (\Genesis\Component\Config\ValidationException $e) {
                self::assertStringContainsString($label, implode(' ', array_merge(...array_values($e->getMessages()))));
            }
        }
    }

    /**
     * The blueprints give the form constraints as HTML attributes of the field (the browser
     * enforces them): BlueprintSchema turns them into validation rules, as the field templates
     * render them (pattern and lengths on text controls, min/max/step on numbers, required
     * when "on", "true" or 1). Rules in "validate" win.
     */
    public function testBlueprintSchemaValidatesTheHtmlConstraints(): void
    {
        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => [
            'title' => ['type' => 'input.text', 'label' => 'Title', 'required' => true, 'maxlength' => 5],
            'size' => ['type' => 'input.text', 'label' => 'Size', 'pattern' => '\d+(px|em)'],
            'count' => ['type' => 'input.number', 'label' => 'Count', 'min' => 1, 'max' => 10, 'step' => 'any'],
            'ratio' => ['type' => 'input.number', 'label' => 'Ratio', 'min' => 0.1, 'step' => 0.1],
            'note' => ['type' => 'textarea.textarea', 'label' => 'Note', 'minlength' => 2],
            'optional' => ['type' => 'input.text', 'label' => 'Optional', 'required' => 'enabled'],
            'own' => ['type' => 'input.number', 'label' => 'Own', 'min' => 1, 'validate' => ['min' => 5]],
            // A select has no pattern attribute (its template does not render one).
            'pick' => ['type' => 'select.select', 'label' => 'Pick', 'pattern' => '\d+', 'options' => ['a' => 'A']],
            // A list without child fields (e.g. the page atoms, posted as JSON).
            'list' => ['type' => 'input.hidden', 'label' => 'List', 'array' => true],
        ]]]);

        $valid = ['title' => 'Home', 'size' => '10px', 'count' => '2.5', 'ratio' => '0.3', 'note' => 'ok', 'own' => '5', 'pick' => 'a', 'list' => [['id' => 'x']]];
        $schema->validate($valid);
        $this->addToAssertionCount(1);

        $invalid = [
            'title' => ['title' => ''],
            'title ' => ['title' => 'Too long'],
            'size' => ['size' => '10'],
            'count' => ['count' => '0'],
            'count ' => ['count' => '11'],
            'ratio' => ['ratio' => '0.25'],
            'note' => ['note' => 'x'],
            'own' => ['own' => '4'],
            'list' => ['list' => 'not a list'],
        ];
        foreach ($invalid as $field => $values) {
            try {
                $schema->validate($values + $valid);
                self::fail('Invalid data was accepted: ' . json_encode($values));
            } catch (\Genesis\Component\Config\ValidationException $e) {
                self::assertSame([trim($field)], array_keys($e->getMessages()), json_encode($values));
            }
        }

        // Missing required field.
        $data = $valid;
        unset($data['title']);
        try {
            $schema->validate($data);
            self::fail('A missing required field was accepted.');
        } catch (\Genesis\Component\Config\ValidationException $e) {
            self::assertStringContainsString("required field 'Title'", $e->getMessage());
        }

        // "required: enabled" is not required (the templates only accept on/true/1).
        $schema->validate(['optional' => ''] + $valid);
    }

    /**
     * BlueprintSchema applies the rules to nested data: required fields, field rules,
     * strict mode for undefined keys, and filtering.
     */
    public function testBlueprintSchemaValidatesAndFiltersNestedData(): void
    {
        $schema = new BlueprintSchema();
        $schema->embed('particles.test', ['form' => ['fields' => [
            'title' => ['type' => 'input.text', 'label' => 'Title', 'validate' => ['required' => true]],
            'count' => ['type' => 'input.number', 'label' => 'Count', 'validate' => ['min' => 1]],
            'enabled' => ['type' => 'input.checkbox', 'label' => 'Enabled'],
        ]]]);

        $schema->validate(['particles' => ['test' => ['title' => 'Hello', 'count' => '3']]]);
        $this->addToAssertionCount(1);

        foreach ([['count' => '3'], ['title' => 'Hello', 'count' => '0']] as $invalid) {
            try {
                $schema->validate(['particles' => ['test' => $invalid]]);
                self::fail('Invalid data was accepted: ' . json_encode($invalid));
            } catch (\Genesis\Component\Config\ValidationException $e) {
                $this->addToAssertionCount(1);
            }
        }

        self::assertSame(
            ['particles' => ['test' => ['title' => 'Hello', 'count' => 3, 'enabled' => '1']]],
            $schema->filter(['particles' => ['test' => ['title' => 'Hello', 'count' => '3', 'enabled' => '1']]])
        );
    }
}
