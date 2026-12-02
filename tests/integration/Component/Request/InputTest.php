<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Request;

use Genesis\Component\Request\Input;
use PHPUnit\Framework\TestCase;

/**
 * Request input: nested values, arrays with JSON encoded parts ("_json"), JSON values.
 */
final class InputTest extends TestCase
{
    public function testGetArray(): void
    {
        $data = [
            'a' => ['b' => 'c', '_json' => '{"d":1,"e":{"f":2}}'],
            'scalar' => 'value',
        ];
        $input = new Input($data);

        self::assertSame(['a' => ['b' => 'c', 'd' => 1, 'e' => ['f' => 2]], 'scalar' => 'value'], $input->getArray());
        self::assertSame(['b' => 'c', 'd' => 1, 'e' => ['f' => 2]], $input->getArray('a'));
        self::assertSame(['value'], $input->getArray('scalar'));
        self::assertSame(['default'], $input->getArray('missing', 'default'));
        self::assertSame([], $input->getArray('missing'));

        // The input works on the given array.
        $data['added'] = 1;
        self::assertSame(1, $input['added']);
    }

    public function testGetJson(): void
    {
        $data = ['json' => '{"a":{"b":1}}', 'list' => '[1,2]', 'nested' => ['json' => '"text"']];
        $input = new Input($data);

        self::assertEquals((object) ['a' => (object) ['b' => 1]], $input->getJson('json'));
        self::assertSame(['a' => ['b' => 1]], $input->getJsonArray('json'));
        self::assertSame([1, 2], $input->getJsonArray('list'));
        self::assertSame('text', $input->getJson('nested/json', null, '/'));
        self::assertSame('default', $input->getJson('missing', 'default'));
        self::assertSame([], $input->getJsonArray('missing'));
    }

    public function testGetJsonOfAnArray(): void
    {
        $data = ['array' => ['a' => 1]];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Input expects a JSON encoded string.');

        (new Input($data))->getJson('array');
    }

    public function testGetJsonOfInvalidJson(): void
    {
        $data = ['json' => '{invalid'];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to decode JSON input.');

        (new Input($data))->getJson('json');
    }
}
