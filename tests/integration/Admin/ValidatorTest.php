<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Validator;
use Genesis\Component\Config\BlueprintSchema;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Server-side validation of the administration saves (Admin\Validator): required fields that
 * fall back to inherited values, collection lists checked as lists with their items, the scope of the form of
 * one collection item, and the error message.
 */
final class ValidatorTest extends IntegrationTestCase
{
    private function schema(): BlueprintSchema
    {
        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => [
            'name' => ['type' => 'input.text', 'label' => 'Name', 'validate' => ['required' => true]],
            'size' => ['type' => 'input.number', 'label' => 'Size', 'max' => 10],
            'items' => ['type' => 'collection.list', 'array' => true, 'label' => 'Items', 'fields' => [
                '.title' => ['type' => 'input.text', 'label' => 'Item title', 'validate' => ['required' => true]],
            ]],
            'group' => ['type' => 'container.set', 'fields' => [
                'group.links' => ['type' => 'collection.list', 'array' => true, 'label' => 'Links', 'fields' => [
                    '.url' => ['type' => 'input.text', 'label' => 'URL'],
                ]],
            ]],
        ]]]);

        return $schema->init();
    }

    private static function error(callable $validate): ?\RuntimeException
    {
        try {
            $validate();
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());

            return $e;
        }

        return null;
    }

    public function testRequiredFieldsFallBackToTheInheritedValue(): void
    {
        $schema = $this->schema();

        self::assertNull(self::error(static fn () => Validator::validate($schema, ['size' => 2], ['name' => 'Inherited'])), 'The inherited name is used.');

        $e = self::error(static fn () => Validator::validate($schema, ['size' => 2], ['size' => 1], 'particle "Test"'));
        self::assertNotNull($e, 'No name to fall back to.');
        self::assertStringStartsWith('Invalid settings for particle "Test": ', $e->getMessage());
    }

    public function testCollectionsAreCheckedAsLists(): void
    {
        $schema = $this->schema();

        // The items posted back by the form of the whole particle are validated too (an item without title).
        self::assertNull(self::error(static fn () => Validator::validate($schema, ['name' => 'x', 'items' => [['title' => 'Valid', 'legacy' => 'kept']], 'group' => ['links' => [['url' => 'a']]]])));
        $e = self::error(static fn () => Validator::validate($schema, ['name' => 'x', 'items' => [['title' => 'Valid'], ['title' => '']], 'group' => ['links' => [['url' => 'a']]]]));
        self::assertNotNull($e, 'The saved item without title.');
        self::assertStringContainsString('Item title', $e->getMessage());

        // A list inside a set, posted as something else.
        $e = self::error(static fn () => Validator::validate($schema, ['name' => 'x', 'group' => ['links' => 'not a list']]));
        self::assertNotNull($e);
        self::assertStringContainsString('Links', $e->getMessage());

        // A posted value that is not a list.
        $e = self::error(static fn () => Validator::validate($schema, ['name' => 'x', 'items' => 'not a list']));
        self::assertNotNull($e);
        self::assertStringStartsWith('Invalid settings: ', $e->getMessage(), 'Without context.');
    }

    public function testTheFormOfOneItemOnlyChecksItsFields(): void
    {
        $schema = $this->schema();

        // The name of the particle is missing, but it is not in the form of the item.
        self::assertNull(self::error(static fn () => Validator::validate($schema, ['items' => [['title' => 'Valid']]], [], '', 'items')));

        $e = self::error(static fn () => Validator::validate($schema, ['size' => 50, 'items' => [['title' => '']]], [], 'the item', 'items'));
        self::assertNotNull($e, 'The item without title.');
        self::assertStringContainsString('Item title', $e->getMessage());
        self::assertStringNotContainsString('Size', $e->getMessage(), 'Only the fields of the item are reported.');

        self::assertNull(self::error(static fn () => Validator::validate($schema, ['size' => 50], [], '', 'items')), 'Errors outside the scope are ignored.');
    }
}
