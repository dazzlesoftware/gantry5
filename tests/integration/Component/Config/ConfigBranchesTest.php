<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\Config;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Configuration objects (Genesis\Component\Config\Config): joining and merging values with
 * the blueprints (a lazily loaded schema or the default one), defaults, flattening with
 * string and bracket separators and counting.
 */
final class ConfigBranchesTest extends IntegrationTestCase
{
    /**
     * join(): new values are set, arrays are merged, anything else is refused.
     */
    public function testJoin(): void
    {
        $config = new Config(['a' => ['x' => 1, 'y' => 2], 's' => 'text']);

        self::assertSame(['x' => 1, 'y' => 3, 'z' => 4], $config->join('a', ['y' => 3, 'z' => 4])->get('a'));
        self::assertSame(['x' => 1, 'y' => 3, 'z' => 5], $config->join('a', (object) ['z' => 5])->get('a'), 'Objects are joined as arrays.');
        self::assertSame(['n' => 1], $config->join('b/c', ['n' => 1], '/')->get('b.c'), 'A new value is set.');

        foreach ([['s', ['v' => 1]], ['a', 'scalar']] as [$key, $value]) {
            try {
                $config->join($key, $value);
                self::fail("Joining {$key} must fail.");
            } catch (\RuntimeException $e) {
                self::assertSame(sprintf('Value is not an array at key "%s".', $key), $e->getMessage());
            }
        }
    }

    /**
     * joinDefaults(): existing values win over the given defaults.
     */
    public function testJoinDefaults(): void
    {
        $config = new Config(['a' => ['x' => 1]]);

        self::assertSame(['x' => 1, 'y' => 2], $config->joinDefaults('a', ['x' => 0, 'y' => 2])->get('a'));
        self::assertSame(['k' => 'v'], $config->joinDefaults('new', (object) ['k' => 'v'])->get('new'), 'Objects become arrays.');
    }

    /**
     * getJoined(): the stored value joined with the given one, without changing the configuration.
     */
    public function testGetJoined(): void
    {
        $config = new Config(['a' => ['x' => 1], 's' => 'text']);

        self::assertSame(['x' => 2, 'y' => 3], $config->getJoined('a', ['x' => 2, 'y' => 3]));
        self::assertSame(['x' => 1], $config->get('a'), 'Unchanged.');
        self::assertSame(['q' => 1], $config->getJoined('missing', (object) ['q' => 1]), 'No stored value: the given one.');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Value is not an array at key "s".');
        $config->getJoined('s', ['v' => 1]);
    }

    /**
     * merge() and setDefaults(); the defaults of the blueprints.
     */
    public function testMergeAndDefaults(): void
    {
        $config = new Config(['a' => 1, 'b' => ['c' => 2]]);

        // Without blueprint fields, values (lists too) are replaced.
        self::assertSame(['a' => 5, 'b' => ['d' => 3]], $config->merge(['a' => 5, 'b' => ['d' => 3]])->toArray());
        self::assertSame(['a' => 5, 'e' => 6, 'b' => ['d' => 3]], $config->setDefaults(['a' => 0, 'e' => 6])->toArray(), 'Set values win over defaults.');

        $schema = new BlueprintSchema();
        $schema->embed('', ['form' => ['fields' => ['title' => ['type' => 'input.text', 'default' => 'Hello']]]]);
        $schema->init();
        $loads = 0;
        $config = new Config([], static function () use ($schema, &$loads): BlueprintSchema {
            $loads++;

            return $schema;
        });

        self::assertSame(['title' => 'Hello'], $config->getDefaults());
        self::assertSame($schema, $config->blueprints(), 'Deprecated alias of blueprint().');
        self::assertSame($schema, $config->blueprint());
        self::assertSame(1, $loads, 'The blueprints are loaded once, when first used.');

        self::assertInstanceOf(BlueprintSchema::class, (new Config([]))->blueprint(), 'Without blueprints: an empty schema.');
        self::assertSame([], (new Config([]))->getDefaults());
    }

    /**
     * flatten(): nested values as a flat list with the separator, a bracket notation or a prefix.
     */
    public function testFlatten(): void
    {
        $config = new Config(['a' => ['b' => ['c' => 1], 'empty' => []], 'd' => 2]);

        self::assertSame(['a.b.c' => 1, 'a.empty' => [], 'd' => 2], $config->flatten());
        self::assertSame(['b/c' => 1, 'empty' => []], $config->flatten('a', '/'));
        self::assertSame(['p[b][c]' => 1, 'p[empty]' => []], $config->flatten('a', '][', 'p'), 'Brackets: "][" becomes [ ... ].');
        self::assertSame(['(b)(c)' => 1, '(empty)' => []], $config->flatten('a', ['(', ')']));
        self::assertSame(['d' => 2], $config->flatten('d'), 'A single value.');
        self::assertSame([], $config->flatten('missing'));
    }

    /**
     * count(): the number of items at a path (0 when it is not a list).
     */
    public function testCount(): void
    {
        $config = new Config(['a' => ['x' => 1, 'y' => 2], 's' => 'text']);

        self::assertSame(2, $config->count());
        self::assertSame(2, $config->count('a'));
        self::assertSame(2, $config->count('a', '/'));
        self::assertSame(0, $config->count('s'));
        self::assertSame(0, $config->count('missing'));
    }
}
