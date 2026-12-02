<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Whoops;

use Genesis\Component\Whoops\SystemFacade;
use PHPUnit\Framework\TestCase;

/**
 * The Whoops system facade of Genesis: with path patterns, only errors and exceptions of the
 * matching files (Genesis and the theme) go to the error page; the others go to the platform.
 */
final class SystemFacadeTest extends TestCase
{
    /**
     * http_response_code() returns true when no code was set before (CLI, early
     * errors); the error page handler then failed with a TypeError of its own
     * and hid the original error.
     */
    public function testResponseCodeIsAlwaysAnInteger(): void
    {
        $facade = new SystemFacade();

        self::assertSame(500, $facade->setHttpResponseCode(500));
        self::assertSame(404, $facade->setHttpResponseCode('404'));
    }

    /**
     * Without patterns every error goes to the Whoops handler.
     */
    public function testErrorsWithoutPatterns(): void
    {
        $calls = [];
        $facade = $this->errorFacade([], $calls);

        self::assertTrue($facade->handleError(E_WARNING, 'warning', '/any/file.php', 10));
        self::assertSame([[E_WARNING, 'warning', '/any/file.php', 10]], $calls);
    }

    /**
     * With patterns only errors of matching files (and reported levels) go to the handler.
     */
    public function testErrorsWithPatterns(): void
    {
        $calls = [];
        $facade = $this->errorFacade(['#/genesis/#', '#/theme/#'], $calls);

        self::assertTrue($facade->handleError(E_WARNING, 'theme', '/site/theme/file.php', 1));
        self::assertFalse($facade->handleError(E_WARNING, 'other', '/site/other/file.php', 2));
        self::assertFalse($facade->handleError(E_WARNING, 'no file', null, null));

        $level = error_reporting(E_ALL & ~E_NOTICE);
        try {
            self::assertFalse($facade->handleError(E_NOTICE, 'not reported', '/site/genesis/file.php', 3));
        } finally {
            error_reporting($level);
        }

        self::assertSame([[E_WARNING, 'theme', '/site/theme/file.php', 1]], $calls);
    }

    /**
     * setErrorHandler() installs the facade itself as the PHP error handler.
     */
    public function testSetErrorHandler(): void
    {
        $calls = [];
        $facade = new SystemFacade('#' . preg_quote(basename(__FILE__), '#') . '#');
        $previous = $facade->setErrorHandler(static function (...$args) use (&$calls): bool {
            $calls[] = $args[1];

            return true;
        });

        try {
            trigger_error('handled by the facade', E_USER_WARNING);
        } finally {
            restore_error_handler();
        }

        self::assertSame(['handled by the facade'], $calls);
        self::assertIsCallable($previous);
    }

    /**
     * Exceptions of matching files go to Whoops, the others to the platform handler.
     */
    public function testExceptions(): void
    {
        $whoops = [];
        $platform = [];

        set_exception_handler(static function (\Throwable $e) use (&$platform): void {
            $platform[] = $e->getMessage();
        });
        $facade = new SystemFacade(['#nomatch#', '#' . preg_quote(basename(__FILE__), '#') . '#']);
        $previous = $facade->setExceptionHandler(static function (\Throwable $e) use (&$whoops): void {
            $whoops[] = $e->getMessage();
        });
        restore_exception_handler();
        restore_exception_handler();

        self::assertIsCallable($previous);

        $facade->handleException(new \RuntimeException('from this file'));
        self::assertSame(['from this file'], $whoops);

        $other = new SystemFacade('#/nowhere/#');
        $other->setExceptionHandler(static function (\Throwable $e) use (&$whoops): void {
            $whoops[] = $e->getMessage();
        });
        restore_exception_handler();

        // No platform handler: nothing happens.
        $other->handleException(new \RuntimeException('elsewhere'));
        self::assertSame(['from this file'], $whoops);

        (new \ReflectionProperty(SystemFacade::class, 'platformExceptionHandler'))->setValue($other, $previous);
        $other->handleException(new \RuntimeException('to the platform'));
        self::assertSame(['to the platform'], $platform);

        // Without patterns everything goes to the platform handler.
        $none = new SystemFacade();
        (new \ReflectionProperty(SystemFacade::class, 'whoopsExceptionHandler'))->setValue($none, static fn () => null);
        (new \ReflectionProperty(SystemFacade::class, 'platformExceptionHandler'))->setValue($none, $previous);
        $none->handleException(new \RuntimeException('no patterns'));
        self::assertSame(['to the platform', 'no patterns'], $platform);
    }

    /**
     * Shutdown: the Whoops handler runs for fatal errors, not without an error or for core
     * warnings and errors.
     */
    public function testShutdown(): void
    {
        $facade = new class extends SystemFacade {
            /** @var array<string,mixed>|null */
            public ?array $error = null;

            public function getLastError(): ?array
            {
                return $this->error;
            }
        };
        $calls = 0;
        (new \ReflectionProperty(SystemFacade::class, 'whoopsShutdownHandler'))->setValue($facade, static function () use (&$calls): void {
            $calls++;
        });

        $facade->handleShutdown();
        self::assertSame(0, $calls);

        $facade->error = ['type' => E_CORE_WARNING, 'message' => 'core'];
        $facade->handleShutdown();
        self::assertSame(0, $calls);

        $facade->error = ['type' => E_ERROR, 'message' => 'fatal'];
        $facade->handleShutdown();
        self::assertSame(1, $calls);
    }

    /**
     * @param string[] $patterns
     * @param array<int,array<int,mixed>> $calls
     */
    private function errorFacade(array $patterns, array &$calls): SystemFacade
    {
        $facade = new SystemFacade($patterns);
        (new \ReflectionProperty(SystemFacade::class, 'whoopsErrorHandler'))->setValue($facade, static function (...$args) use (&$calls): bool {
            $calls[] = $args;

            return true;
        });

        return $facade;
    }
}
