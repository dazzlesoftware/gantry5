<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\ValidationException;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Blueprint schemas (Genesis\Component\Config\BlueprintSchema): the compiled state with the
 * embedded configuration, list items of collections (validated and filtered with the rules
 * of their fields), required fields without a label, and config-*@ properties.
 */
final class BlueprintSchemaTest extends IntegrationTestCase
{
    private function schema(): BlueprintSchema
    {
        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => [
            'name' => ['type' => 'input.text', 'validate' => ['required' => true]],
            'items' => ['type' => 'collection.list', 'array' => true, 'fields' => [
                '.title' => ['type' => 'input.text', 'label' => 'Item title', 'validate' => ['required' => true]],
                '.count' => ['type' => 'input.number', 'label' => 'Count'],
            ]],
        ]]]);
        $schema->embed('page', ['configuration' => ['doctype' => 'html'], 'form' => ['fields' => ['lang' => ['type' => 'input.text', 'default' => 'en']]]]);

        return $schema->init();
    }

    /**
     * The state (compiled blueprints cache) keeps the embedded configuration.
     */
    public function testStateKeepsTheConfiguration(): void
    {
        $schema = $this->schema();
        $state = $schema->getState();
        self::assertSame(['page' => ['doctype' => 'html']], $state['configuration']);
        self::assertSame(['page' => ['doctype' => 'html', 'lang' => 'en']], $schema->getDefaults());

        $restored = BlueprintSchema::restore($state);
        self::assertSame($schema->getDefaults(), $restored->getDefaults());

        unset($state['configuration']);
        self::assertSame(['page' => ['lang' => 'en']], BlueprintSchema::restore($state)->getDefaults(), 'An old cache without configuration.');
    }

    /**
     * Items of a list are validated with the rules of the list fields; a required field
     * without a label is named by its key.
     */
    public function testListItemsAreValidated(): void
    {
        $schema = $this->schema();
        $schema->validate(['name' => 'x', 'items' => [['title' => 'A', 'count' => '2'], ['title' => 'B']], 'unknown' => 'kept']);
        $this->addToAssertionCount(1);

        try {
            $schema->validate(['name' => 'x', 'items' => [['title' => 'A', 'count' => 'many']]]);
            self::fail('An invalid list item was accepted.');
        } catch (ValidationException $e) {
            self::assertSame(['items.*.count'], array_keys($e->getMessages()));
        }

        try {
            $schema->validate(['items' => []]);
            self::fail('A missing required field was accepted.');
        } catch (ValidationException $e) {
            self::assertStringContainsString("Please fill up required field 'name'.", $e->getMessage());
        }
    }

    /**
     * Filtering converts the list items to their field types and drops empty values.
     */
    public function testListItemsAreFiltered(): void
    {
        self::assertSame(
            ['name' => 'x', 'items' => [['title' => 'A', 'count' => 2], ['title' => 'B']], 'extra' => ['a' => 1]],
            $this->schema()->filter(['name' => 'x', 'items' => [['title' => 'A', 'count' => '2'], ['title' => 'B', 'count' => '']], 'empty' => [], 'extra' => ['a' => 1], 'none' => null])
        );
    }

    /**
     * config-*@ reads the outline configuration; without a value the property is kept.
     */
    public function testConfigProperties(): void
    {
        $this->siteFile('theme/config/default/page/body.yaml', "attribs:\n  class: from-config\n");
        $this->bootTheme();

        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => [
            'cls' => ['type' => 'input.text', 'config-default@' => 'page.body.attribs.class'],
            'kept' => ['type' => 'input.text', 'default' => 'mine', 'config-default@' => 'page.does.not.exist'],
            'none' => ['type' => 'input.text', 'config-placeholder@' => 'page.does.not.exist'],
        ]]]);
        $schema->init();

        self::assertSame('from-config', $schema->get('cls')['default']);
        self::assertSame('mine', $schema->get('kept')['default']);
        self::assertArrayNotHasKey('placeholder', $schema->get('none'));
    }
}
