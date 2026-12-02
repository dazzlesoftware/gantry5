<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Framework\Exception;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    public function testResponseCode(): void
    {
        $exception = new Exception('Missing', 404);

        self::assertSame(404, $exception->getResponseCode());
        self::assertSame('404 Not Found', $exception->getResponseStatus());
    }

    public function testUnknownCodesAre500(): void
    {
        $exception = new Exception('Broken', 12);

        self::assertSame(500, $exception->getResponseCode());
        self::assertSame('500 Internal Server Error', $exception->getResponseStatus());
    }
}
