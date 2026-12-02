<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Url;

use Genesis\Component\Url\Url;
use PHPUnit\Framework\TestCase;

final class UrlTest extends TestCase
{
    public function testParseKeepsEveryPartDecoded(): void
    {
        self::assertSame(
            [
                'scheme' => 'https',
                'host' => 'example.com',
                'port' => 8080,
                'user' => 'user',
                'pass' => 'secret',
                'path' => '/blog/caf é',
                'query' => 'a=1&b=x y',
                'fragment' => 'top',
            ],
            Url::parse('https://user:secret@example.com:8080/blog/caf é?a=1&b=x y#top')
        );
    }

    public function testParseCanAddTheQueryVariables(): void
    {
        $parts = Url::parse('/page?a=1&b[]=2&b[]=3', true);

        self::assertSame('/page', $parts['path']);
        self::assertSame(['a' => '1', 'b' => ['2', '3']], $parts['vars']);
        self::assertSame([], Url::parse('/page', true)['vars']);
        self::assertSame(['x' => 'y'], Url::parseQuery('x=y'));
    }

    public function testParseRejectsBrokenUrls(): void
    {
        self::assertFalse(Url::parse('http:///example.com'));
    }

    public function testBuild(): void
    {
        $url = 'https://user:secret@example.com:8080/blog/post?a=1#top';
        self::assertSame($url, Url::build(Url::parse($url)));

        // Variables replace the query string.
        self::assertSame('/page?a=1&b=x%20y', Url::build(['path' => '/page', 'query' => 'old=1', 'vars' => ['a' => 1, 'b' => 'x y']]));
        self::assertSame('/page', Url::build(['path' => '/page', 'vars' => []]));

        // A host without a scheme is protocol relative.
        self::assertSame('//cdn.example.com/lib.js', Url::build(['host' => 'cdn.example.com', 'path' => '/lib.js']));
        self::assertSame('ftp://:pw@host', Url::build(['scheme' => 'ftp', 'host' => 'host', 'pass' => 'pw']));
        self::assertSame('', Url::build([]));
    }

    public function testBuildQuery(): void
    {
        self::assertNull(Url::buildQuery([]));
        self::assertSame('a=1&b=%2F', Url::buildQuery(['a' => 1, 'b' => '/']));
    }
}
