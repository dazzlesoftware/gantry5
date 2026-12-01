<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Whoops;

use Genesis\Component\Whoops\SystemFacade;
use PHPUnit\Framework\TestCase;

/**
 * http_response_code() returns true when no code was set before (CLI, early
 * errors); the error page handler then failed with a TypeError of its own
 * and hid the original error.
 */
final class SystemFacadeTest extends TestCase
{
    public function testResponseCodeIsAlwaysAnInteger(): void
    {
        $facade = new SystemFacade();

        self::assertSame(500, $facade->setHttpResponseCode(500));
        self::assertSame(404, $facade->setHttpResponseCode('404'));
    }
}
