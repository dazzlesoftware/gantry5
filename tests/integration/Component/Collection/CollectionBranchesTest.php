<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Collection;

use Genesis\Component\Collection\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Collection: array access, adding, counting, iterating, copying and restoring from
 * var_export() (compiled files), also for subclasses with constructor arguments.
 */
final class CollectionBranchesTest extends TestCase
{
    public function testArrayAccess(): void
    {
        $collection = new Collection();
        $collection[] = 'first';
        $collection['key'] = 'value';
        $collection->add('second');

        self::assertSame([0 => 'first', 'key' => 'value', 1 => 'second'], $collection->toArray());
        self::assertTrue(isset($collection['key']));
        self::assertFalse(isset($collection['missing']));
        self::assertSame('value', $collection['key']);
        self::assertNull($collection['missing']);
        self::assertCount(3, $collection);

        unset($collection['key']);
        self::assertSame(['first', 'second'], iterator_to_array($collection->getIterator()));
    }

    /**
     * A copy is independent of the original.
     */
    public function testCopy(): void
    {
        $collection = (new Collection())->add('a');
        $copy = $collection->copy();
        $copy->add('b');

        self::assertCount(1, $collection);
        self::assertCount(2, $copy);
    }

    /**
     * var_export() output restores the items without calling the constructor.
     */
    public function testSetState(): void
    {
        $collection = new class('unused') extends Collection {
            public function __construct(string $required)
            {
            }
        };
        $collection->add('a')->add(['b' => 'c']);

        $restored = $collection::__set_state(['items' => ['a', ['b' => 'c']]]);
        self::assertInstanceOf(get_class($collection), $restored);
        self::assertSame(['a', ['b' => 'c']], $restored->toArray());

        $plain = eval('return ' . var_export((new Collection())->add(1), true) . ';');
        self::assertInstanceOf(Collection::class, $plain);
        self::assertSame([1], $plain->toArray());
    }
}
