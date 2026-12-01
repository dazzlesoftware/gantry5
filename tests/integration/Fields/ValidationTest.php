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
        'type_Input_Checkbox' => [['1', [], true], ['', [], true], ['yes', [], false], ['yes', ['value' => 'yes'], true]],
        'type_Input_Radio' => [['a', ['options' => ['a' => 'A']], true], ['z', ['options' => ['a' => 'A']], false]],
        'type_Toggle_Toggle' => [['1', ['options' => [0 => 'Off', 1 => 'On']], true], ['5', ['options' => [0 => 'Off', 1 => 'On']], false]],
        'type_Input_File' => [[['name' => 'a.pdf'], [], true]],
        'type_Select_Select' => [['b', ['options' => ['a' => 'A', 'b' => 'B']], true], ['x', ['options' => ['a' => 'A', 'b' => 'B']], false]],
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
        'type_Input_Datetime' => [['2026-12-01 10:30', [], true], ['yesterday', [], true], ['not a date', [], false], [12345, [], false]],
        'type_Input_DatetimeLocal' => [['2026-12-01T10:30', [], true], ['nope', [], false]],
        'type_Input_Date' => [['2026-12-01', [], true], ['2026-13-01', [], false], ['01/12/2026', [], false]],
        'type_Input_Time' => [['10:30', [], true], ['23:59', [], true], ['25:00', [], false]],
        'type_Input_Month' => [['2026-12', [], true], ['2026-13', [], false]],
        'type_Input_Week' => [['2026-W48', [], true], ['2026-48', [], false], [['2026-W48'], [], false]],
        'type_Input_Yaml' => [["a: 1\nb: [1, 2]", [], true], ["a: [1, 2", [], false]],
        'type_Novalidate' => [[['anything'], [], true]],
        'type_Bool' => [[true, [], true], ['1', [], true], ['0', [], true], ['yes', [], false]],
        'typeArray' => [[['a'], [], true], ['a', [], false], [['a', 'b', 'c'], ['multiple' => true, 'validate' => ['max' => 2]], false]],
    ];

    /**
     * [rule => list of [value, params, valid?]] for the validate.<rule> rules.
     */
    private const RULES = [
        'validate_Required' => [['', true, false], ['0', true, true], [[], true, false], [['a'], true, true], ['', false, true]],
        'validate_Pattern' => [['abc', '[a-z]+', true], ['abc1', '[a-z]+', false], [123, '\d+', true], [['x'], '.*', false]],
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
        'filter_Input_File' => [['input.file', ['one', 'two'], [], 'one'], ['input.file', ['one', 'two'], ['multiple' => true], ['one', 'two']]],
        'filter_Input_CommaList' => [['input.commalist', 'a, b ,c', [], ['a', 'b', 'c']]],
        'filter_Input_Yaml' => [['input.yaml', "a: 1\n", [], ['a' => 1]], ['input.yaml', 'a: [1', [], null]],
        'filter_Novalidate' => [['novalidate', ['x' => 1], [], ['x' => 1]]],
        'filter_Bool' => [['bool', '1', [], true], ['bool', '0', [], false]],
        'filter_Int' => [['int', '12abc', [], 12]],
        'filter_Float' => [['float', '1.25', [], 1.25]],
        'filterArray' => [['checkboxes.checkboxes', ['a,b', 'c'], ['options' => ['a' => 'A', 'b' => 'B', 'c' => 'C'], 'multiple' => true], [['a', 'b'], ['c']]], ['checkboxes.checkboxes', [''], [], null]],
    ];

    /**
     * Objects cannot be constants: '@object' is an object, '@ArrayObject' an ArrayObject.
     */
    private static function value(mixed $value): mixed
    {
        return match ($value) {
            '@object' => new \stdClass(),
            '@ArrayObject' => new \ArrayObject(),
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

    public function testUnknownTypesAreValidatedAsText(): void
    {
        self::assertSame([], Validation::validate('text', ['type' => 'input.icon', 'name' => 'icon']));
        self::assertNotSame([], Validation::validate(['x'], ['type' => 'input.icon', 'name' => 'icon']));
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
