<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\Config;
use PHPUnit\Framework\TestCase;

/**
 * Configuration objects (global, outline and particle settings): joining values,
 * defaults, flattening for forms and counting.
 */
final class ConfigTest extends TestCase
{
    public function testJoinMergesArrays(): void
    {
        $config = new Config(['page' => ['body' => ['class' => 'a', 'id' => 'x']]]);

        $config->join('page.body', ['class' => 'b', 'layout' => 'full']);
        self::assertSame(['class' => 'b', 'id' => 'x', 'layout' => 'full'], $config->get('page.body'));

        // An object is joined as an array.
        $config->join('page.body', (object) ['id' => 'y']);
        self::assertSame('y', $config->get('page.body.id'));

        // Nothing to join with: the value is set.
        $config->join('page/head', ['meta' => []], '/');
        self::assertSame(['meta' => []], $config->get('page.head'));
    }

    public function testJoinNeedsArrays(): void
    {
        $config = new Config(['styles' => 'string', 'page' => ['a' => 1]]);

        try {
            $config->join('styles', ['a' => 1]);
            self::fail('Joining into a string should fail.');
        } catch (\RuntimeException $e) {
            self::assertSame('Value is not an array at key "styles".', $e->getMessage());
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Value is not an array at key "page".');
        $config->join('page', 'string');
    }

    public function testJoinDefaults(): void
    {
        $config = new Config(['page' => ['class' => 'mine']]);

        $config->joinDefaults('page', (object) ['class' => 'default', 'id' => 'default']);
        self::assertSame(['class' => 'mine', 'id' => 'default'], $config->get('page'));

        $config->joinDefaults('styles', ['preset' => 'one']);
        self::assertSame(['preset' => 'one'], $config->get('styles'));
    }

    public function testGetJoined(): void
    {
        $config = new Config(['page' => ['class' => 'mine', 'id' => 'x'], 'title' => 'Site']);

        self::assertSame(['class' => 'other', 'id' => 'x'], $config->getJoined('page', ['class' => 'other']));
        self::assertSame(['class' => 'mine', 'id' => 'x', 'lang' => 'en'], $config->getJoined('page', (object) ['lang' => 'en']));
        // The configuration itself is not changed.
        self::assertSame(['class' => 'mine', 'id' => 'x'], $config->get('page'));
        self::assertSame(['a' => 1], $config->getJoined('missing', ['a' => 1]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Value is not an array at key "title".');
        $config->getJoined('title', ['a' => 1]);
    }

    public function testMergeAndDefaults(): void
    {
        $config = new Config(['a' => ['b' => 1, 'c' => 2]]);

        // Without blueprint fields the values are replaced, not merged recursively.
        $config->merge(['a' => ['c' => 3], 'd' => 4]);
        self::assertSame(['a' => ['c' => 3], 'd' => 4], $config->toArray());

        $config->setDefaults(['a' => ['b' => 0], 'd' => 0, 'f' => 6]);
        self::assertSame(['a' => ['c' => 3], 'd' => 4, 'f' => 6], $config->toArray());
    }

    public function testDefaultsComeFromTheBlueprint(): void
    {
        $blueprint = new BlueprintSchema();
        $blueprint->embed('', ['form' => ['fields' => ['enabled' => ['type' => 'input.checkbox', 'default' => true]]]]);
        $loads = 0;
        $config = new Config([], static function () use ($blueprint, &$loads) {
            $loads++;

            return $blueprint;
        });

        self::assertSame(0, $loads);
        self::assertSame(['enabled' => true], $config->getDefaults());
        self::assertSame($blueprint, $config->blueprints());
        // Loaded once.
        self::assertSame(1, $loads);

        self::assertInstanceOf(BlueprintSchema::class, (new Config([]))->blueprint());
    }

    public function testFlatten(): void
    {
        $config = new Config(['page' => ['body' => ['class' => 'a', 'attribs' => []], 'id' => 7], 'title' => 'Site']);

        self::assertSame(['page.body.class' => 'a', 'page.body.attribs' => [], 'page.id' => 7, 'title' => 'Site'], $config->flatten());
        self::assertSame(['body/class' => 'a', 'body/attribs' => [], 'id' => 7], $config->flatten('page', '/'));
        // Form field names.
        self::assertSame(['data[body][class]' => 'a', 'data[body][attribs]' => [], 'data[id]' => 7], $config->flatten('page', '][', 'data'));
        self::assertSame(['(body)(class)' => 'a', '(body)(attribs)' => [], '(id)' => 7], $config->flatten('page', ['(', ')']));
        self::assertSame(['title' => 'Site'], $config->flatten('title'));
        self::assertSame([], $config->flatten('missing'));
    }

    public function testCount(): void
    {
        $config = new Config(['page' => ['a' => 1, 'b' => 2], 'title' => 'Site']);

        self::assertCount(2, $config);
        self::assertSame(2, $config->count('page'));
        self::assertSame(2, $config->count('page', '/'));
        self::assertSame(0, $config->count('title'));
        self::assertSame(0, $config->count('missing'));
    }
}
