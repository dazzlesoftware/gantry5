<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\BlueprintForm;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Blueprint forms (Genesis\Component\Config\BlueprintForm): loading from the blueprint
 * streams, imports and extends, dynamic properties (data-*@ from PHP callables,
 * config-*@ from the configuration), the schema (defaults, merging, validation,
 * filtering) and resolving nested field paths.
 */
final class BlueprintFormTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->siteFile('theme/blueprints/test/form.yaml', Yaml::dump([
            'name' => 'Test Form',
            'form' => ['fields' => [
                'title' => ['type' => 'input.text', 'label' => 'Title', 'default' => 'Hello', 'validate' => ['required' => true]],
                'count' => ['type' => 'input.number', 'default' => 3, 'validate' => ['type' => 'int', 'min' => 1, 'max' => 10]],
                'mode' => ['type' => 'select.select', 'default' => 'a', 'options' => ['a' => 'A'], 'data-options@' => BlueprintFormTestData::class . '::modes'],
                'combined' => ['type' => 'select.select', 'data-options@' => ['array_combine', ['x', 'y'], ['X', 'Y']]],
                'nothing' => ['type' => 'select.select', 'options' => ['keep' => 'Keep'], 'data-options@' => BlueprintFormTestData::class . '::missing'],
                'cls' => ['type' => 'input.text', 'default' => 'fallback', 'config-default@' => 'page.body.attribs.class'],
                'unset_cfg' => ['type' => 'input.text', 'default' => 'fallback', 'config-default@' => 'page.does.not.exist'],
                'box' => ['type' => 'container.set', 'fields' => [
                    'box.inner' => ['type' => 'input.text', 'default' => 'in box'],
                ]],
                'items' => ['type' => 'collection.list', 'array' => true, 'fields' => [
                    '.name' => ['type' => 'input.text'],
                ]],
            ]],
        ], 8));
        $this->siteFile('theme/blueprints/test/child.yaml', Yaml::dump([
            'extends@' => 'test/form',
            'name' => 'Child',
            'form' => ['fields' => ['extra' => ['type' => 'input.text', 'default' => 'x']]],
        ], 8));
        $this->siteFile('theme/blueprints/test/importing.yaml', Yaml::dump([
            'name' => 'Importing',
            // As particles import the content source settings (blueprints/content/source.yaml).
            'form' => ['fields' => ['own' => ['type' => 'input.text'], '_imported' => ['import@' => ['type' => 'test/form', 'context' => 'genesis-blueprints://']]]],
        ], 8));
        $this->siteFile('theme/config/default/page/body.yaml', "attribs:\n  class: from-config\n");
        $this->bootTheme();
    }

    public function testLoadsFromTheBlueprintStreams(): void
    {
        $form = BlueprintForm::instance('test/form');
        self::assertSame('Test Form', $form->get('name'));
        self::assertSame(['title', 'count', 'mode', 'combined', 'nothing', 'cls', 'unset_cfg', 'box', 'items'], array_keys($form->fields()));
        self::assertSame('title', $form->get('form/fields/title/name'), 'Fields know their name.');

        // With an extension, a context, a stream URL or a file path.
        self::assertSame('Test Form', BlueprintForm::instance('test/form.yaml')->get('name'));
        self::assertSame('Test Form', BlueprintForm::instance('form', 'genesis-blueprints://test')->get('name'), 'Context without trailing slash.');
        self::assertSame('Test Form', BlueprintForm::instance('form', 'genesis-blueprints://test/')->get('name'));
        self::assertSame('Test Form', BlueprintForm::instance('genesis-blueprints://test/form.yaml')->get('name'));

        // The engine blueprints (particles) and the administration blueprints.
        self::assertSame('Copyright', BlueprintForm::instance('particles/copyright')->get('name'));
        self::assertSame('Google Analytics', BlueprintForm::instance('analytics', 'genesis-particles://')->get('name'));

        // Missing blueprints are empty.
        self::assertSame([], BlueprintForm::instance('test/missing')->toArray());
    }

    public function testExtendsAndImports(): void
    {
        $child = BlueprintForm::instance('test/child');
        self::assertSame('Child', $child->get('name'));
        self::assertSame(['title', 'count', 'mode', 'combined', 'nothing', 'cls', 'unset_cfg', 'box', 'items', 'extra'], array_keys($child->fields()));

        $importing = BlueprintForm::instance('test/importing');
        self::assertSame(['own', '_imported'], array_keys($importing->fields()));
        self::assertSame(['title', 'count', 'mode', 'combined', 'nothing', 'cls', 'unset_cfg', 'box', 'items'], array_keys($importing->get('form/fields/_imported/fields')), 'The fields of the imported form.');
        self::assertSame(['a' => 'A', 'b' => 'B', 'c' => 'C <c>'], $importing->get('form/fields/_imported/fields/mode/options'), 'Imported fields are initialised.');
        self::assertSame('Hello', $importing->getDefaults()['title'], 'Imported fields have their defaults.');

        // Overrides replace a blueprint by name.
        $alternative = $this->siteFile('theme/blueprints/test/alternative.yaml', Yaml::dump(['form' => ['fields' => ['alt' => ['type' => 'input.text']]]], 5));
        $form = new BlueprintForm('test/importing');
        $form->setOverrides(['test/form' => $alternative]);
        self::assertSame(['alt'], array_keys($form->load()->init()->get('form/fields/_imported/fields')));
    }

    public function testDynamicProperties(): void
    {
        $form = BlueprintForm::instance('test/form');

        self::assertSame(['a' => 'A', 'b' => 'B', 'c' => 'C <c>'], $form->get('form/fields/mode/options'), 'data-options@ (Class::method) is added to the options.');
        self::assertSame(['x' => 'X', 'y' => 'Y'], $form->get('form/fields/combined/options'), 'A PHP function with parameters.');
        self::assertSame(['keep' => 'Keep'], $form->get('form/fields/nothing/options'), 'A missing method changes nothing.');
        self::assertSame('from-config', $form->get('form/fields/cls/default'), 'config-default@ reads the outline configuration.');
        self::assertSame('fallback', $form->get('form/fields/unset_cfg/default'), 'Missing configuration keeps the default.');
    }

    /**
     * data-*@ with a plain function name (no "::"): "Undefined array key 1" made the form fail.
     */
    public function testDynamicDataFromAPlainFunction(): void
    {
        $this->siteFile('theme/blueprints/test/function.yaml', Yaml::dump([
            'form' => ['fields' => [
                'php' => ['type' => 'input.text', 'data-default@' => 'phpversion'],
                'missing' => ['type' => 'input.text', 'default' => 'kept', 'data-default@' => 'genesis_no_such_function'],
            ]],
        ], 8));

        $form = BlueprintForm::instance('test/function');
        self::assertSame(PHP_VERSION, $form->get('form/fields/php/default'));
        self::assertSame('kept', $form->get('form/fields/missing/default'));
    }

    public function testSchema(): void
    {
        $form = BlueprintForm::instance('test/form');

        $defaults = $form->getDefaults();
        self::assertSame('Hello', $defaults['title']);
        self::assertSame(3, $defaults['count']);
        self::assertSame('from-config', $defaults['cls']);
        self::assertSame('in box', $defaults['box']['inner'], 'Fields inside containers.');
        self::assertSame($form->schema(), $form->schema(), 'Built once.');

        self::assertSame(['title' => 'New', 'count' => 3, 'items' => [['name' => 'b']]], $form->mergeData(['title' => 'Old', 'count' => 3, 'items' => [['name' => 'a']]], ['title' => 'New', 'items' => [['name' => 'b']]]));
        self::assertSame(['unknown' => 1], $form->extra(['title' => 'x', 'unknown' => 1]), 'Data without a field.');
        self::assertSame(['count' => 5], $form->filter(['count' => '5']), 'Filtered to the field type.');

        $form->validate(['title' => 'Set', 'count' => 5]);
        try {
            $form->validate(['title' => '', 'count' => 5]);
            self::fail('The title is required.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Title', $e->getMessage());
        }
    }

    public function testResolvesFieldPaths(): void
    {
        $form = BlueprintForm::instance('test/form');

        // A nested value of an array field: the field, the path to it and the rest.
        [$field, $parts, $rest] = $form->resolve(['items', '0', 'name']);
        self::assertSame('collection.list', $field['type']);
        self::assertSame(['items'], $parts);
        self::assertSame('0/name', $rest);
        self::assertSame('0.name', $form->resolve(['items', '0', 'name'], '.')[2]);

        [$field, $parts, $rest] = $form->resolve(['items']);
        self::assertSame('collection.list', $field['type']);
        self::assertSame(['items'], $parts);
        self::assertNull($rest);

        // Fields that are not arrays, fields inside containers and unknown fields resolve to nothing.
        self::assertSame([null, null, null], $form->resolve(['title']));
        self::assertSame([null, null, null], $form->resolve(['box', 'inner']));
        self::assertSame([null, null, null], $form->resolve(['nope', 'x']));
    }

    /**
     * Field paths through dotted field names and containers (tabs, nested containers and
     * fields with child fields but no type).
     */
    public function testResolvesFieldPathsThroughContainers(): void
    {
        $this->siteFile('theme/blueprints/test/nested.yaml', Yaml::dump([
            'form' => ['fields' => [
                'plain' => ['type' => 'input.text'],
                'settings.list' => ['type' => 'collection.list', 'array' => true, 'fields' => ['.title' => ['type' => 'input.text']]],
                'outer' => ['type' => 'container.tabs', 'fields' => [
                    'note' => ['type' => 'separator.note'],
                    'tab' => ['type' => 'container.tab', 'fields' => [
                        'deep' => ['type' => 'collection.list', 'array' => true, 'fields' => ['.name' => ['type' => 'input.text']]],
                    ]],
                ]],
                'implicit' => ['fields' => [
                    'hidden' => ['type' => 'collection.list', 'array' => true, 'fields' => ['.x' => ['type' => 'input.text']]],
                ]],
                'labelled' => ['type' => 'input.text', 'config-label@' => 'page.body.attribs.class', 'config-placeholder@' => 'page.does.not.exist'],
            ]],
        ], 10));
        $form = BlueprintForm::instance('test/nested');

        [$field, $parts, $rest] = $form->resolve(['settings', 'list', '3', 'title']);
        self::assertSame('collection.list', $field['type']);
        self::assertSame(['settings', 'list'], $parts, 'A dotted field name.');
        self::assertSame('3/title', $rest);

        [$field, $parts, $rest] = $form->resolve(['deep', '1', 'name'], '.');
        self::assertSame('collection.list', $field['type']);
        self::assertSame(['deep'], $parts, 'Found inside nested containers.');
        self::assertSame('1.name', $rest);

        [$field, $parts] = $form->resolve(['hidden']);
        self::assertSame('collection.list', $field['type'], 'Fields with child fields and no type are containers.');
        self::assertSame(['hidden'], $parts);

        self::assertSame([null, null, null], $form->resolve(['settings', 'nope']));
        self::assertSame([null, null, null], $form->resolve(['plain']));
        self::assertSame([null, null, null], $form->resolve(['']), 'An empty field name.');

        // config-*@ without a value of its own: set from the configuration, or left out.
        self::assertSame('from-config', $form->get('form/fields/labelled/label'));
        self::assertArrayNotHasKey('placeholder', $form->get('form/fields/labelled'));

        // A list of blueprint files (no stream lookup).
        $files = new BlueprintForm([$this->site . '/theme/blueprints/test/nested.yaml']);
        self::assertSame(['plain', 'settings.list', 'outer', 'implicit', 'labelled'], array_keys($files->load()->init()->fields()));
    }
}

/**
 * Options for data-options@ in the test blueprint.
 */
final class BlueprintFormTestData
{
    /**
     * @return array<string, string>
     */
    public static function modes(): array
    {
        return ['b' => 'B', 'c' => 'C <c>'];
    }
}
