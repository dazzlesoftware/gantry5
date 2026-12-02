<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Collection;

use Genesis\Component\Collection\Collection;
use PHPUnit\Framework\TestCase;

final class CollectionTest extends TestCase
{
    public function testArrayAccessAndIteration(): void
    {
        $collection = new Collection();
        $collection->add('a')->add('b');
        $collection[] = 'c';
        $collection['key'] = 'd';

        self::assertCount(4, $collection);
        self::assertSame([0 => 'a', 1 => 'b', 2 => 'c', 'key' => 'd'], $collection->toArray());
        self::assertSame($collection->toArray(), iterator_to_array($collection));
        self::assertTrue(isset($collection['key']));
        self::assertSame('d', $collection['key']);
        self::assertNull($collection['missing']);

        unset($collection['key'], $collection[0]);
        self::assertFalse(isset($collection['key']));
        self::assertSame([1 => 'b', 2 => 'c'], $collection->toArray());
    }

    public function testCopyIsIndependent(): void
    {
        $collection = (new Collection())->add('a');
        $copy = $collection->copy();
        $copy->add('b');

        self::assertSame(['a'], $collection->toArray());
        self::assertSame(['a', 'b'], $copy->toArray());
    }

    public function testVarExportRoundTrip(): void
    {
        // Compiled files store collections with var_export(); subclasses need constructor arguments.
        $subclass = new class('required') extends Collection {
            public function __construct(public string $required)
            {
            }
        };
        $subclass->add(['x' => 1]);

        $restored = $subclass::__set_state(['items' => $subclass->toArray()]);

        self::assertInstanceOf($subclass::class, $restored);
        self::assertSame([['x' => 1]], $restored->toArray());
        self::assertSame([['x' => 1]], Collection::__set_state(['items' => [['x' => 1]]])->toArray());
    }
}
