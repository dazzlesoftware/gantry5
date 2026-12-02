<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Framework\Exception;
use PHPUnit\Framework\TestCase;

/**
 * Framework exceptions carry an HTTP status: known codes as they are, anything else is 500.
 */
final class ExceptionBranchesTest extends TestCase
{
    public function testResponseCodes(): void
    {
        $exception = new Exception('Not here', 404);
        self::assertSame(404, $exception->getResponseCode());
        self::assertSame('404 Not Found', $exception->getResponseStatus());

        $exception = new Exception('Odd', 418);
        self::assertSame(500, $exception->getResponseCode());
        self::assertSame('500 Internal Server Error', $exception->getResponseStatus());

        self::assertSame(500, (new Exception('No code'))->getResponseCode());
    }
}
