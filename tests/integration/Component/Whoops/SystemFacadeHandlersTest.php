<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Whoops;

use Genesis\Component\Whoops\SystemFacade;
use PHPUnit\Framework\TestCase;

/**
 * The error page handler only handles errors of the given paths (Genesis and the
 * theme), other errors go to the handlers of the CMS.
 */
final class SystemFacadeHandlersTest extends TestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $calls = [];

    public function testWithoutPatternsEveryErrorIsHandled(): void
    {
        $facade = new SystemFacade();
        $this->registerErrorHandler($facade);

        self::assertTrue($facade->handleError(E_USER_WARNING, 'Anywhere', '/cms/file.php', 3));
        self::assertSame([['error', [E_USER_WARNING, 'Anywhere', '/cms/file.php', 3]]], $this->calls);
    }

    public function testOnlyErrorsOfTheRegisteredPathsAreHandled(): void
    {
        $facade = new SystemFacade(['#/genesis/#', '#/theme/#']);
        $this->registerErrorHandler($facade);

        self::assertTrue($facade->handleError(E_USER_WARNING, 'Theme error', '/site/theme/file.php', 7));
        // Other paths, no file, or an error level that is not reported: the next handler.
        self::assertFalse($facade->handleError(E_USER_WARNING, 'CMS error', '/cms/file.php', 1));
        self::assertFalse($facade->handleError(E_USER_WARNING, 'No file'));

        $reporting = error_reporting(E_ALL & ~E_USER_NOTICE);
        try {
            self::assertFalse($facade->handleError(E_USER_NOTICE, 'Silenced', '/site/genesis/file.php', 2));
        } finally {
            error_reporting($reporting);
        }

        self::assertSame([['error', [E_USER_WARNING, 'Theme error', '/site/theme/file.php', 7]]], $this->calls);
    }

    public function testExceptionsOfOtherPathsGoToThePlatformHandler(): void
    {
        $platform = function (\Throwable $e): void {
            $this->calls[] = ['platform', $e->getMessage()];
        };

        set_exception_handler($platform);
        try {
            $facade = new SystemFacade(['#/nothing/#', '#/genesis/#']);
            self::assertSame($platform, $facade->setExceptionHandler($this->whoopsHandler()));
            restore_exception_handler();

            $facade->handleException($this->exceptionFrom('/site/genesis/file.php', 'Genesis'));
            $facade->handleException($this->exceptionFrom('/cms/file.php', 'CMS'));

            // Without patterns Whoops is the only handler: the facade forwards to the previous handler.
            $facade = new SystemFacade();
            $facade->setExceptionHandler($this->whoopsHandler());
            restore_exception_handler();
            $facade->handleException($this->exceptionFrom('/site/genesis/file.php', 'Unscoped'));
        } finally {
            restore_exception_handler();
        }

        self::assertSame([['whoops', 'Genesis'], ['platform', 'CMS'], ['platform', 'Unscoped']], $this->calls);
    }

    public function testWithoutAPlatformHandlerOtherExceptionsAreIgnored(): void
    {
        set_exception_handler(null);
        try {
            $facade = new SystemFacade(['#/genesis/#']);
            self::assertNull($facade->setExceptionHandler($this->whoopsHandler()));
            restore_exception_handler();

            $facade->handleException($this->exceptionFrom('/cms/file.php', 'CMS'));
            $facade->handleException($this->exceptionFrom('', 'No file'));
        } finally {
            restore_exception_handler();
        }

        self::assertSame([], $this->calls);
    }

    /**
     * register_shutdown_function() cannot be undone: in its own process.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testShutdownHandlerRunsOnlyAfterAnError(): void
    {
        $facade = new SystemFacade();
        $calls = 0;
        $facade->registerShutdownFunction(static function () use (&$calls): void {
            $calls++;
        });

        error_clear_last();
        $facade->handleShutdown();
        self::assertSame(0, $calls);

        @trigger_error('Fatal enough', E_USER_WARNING);
        $facade->handleShutdown();
        self::assertSame(1, $calls);

        error_clear_last();
    }

    private function registerErrorHandler(SystemFacade $facade): void
    {
        $facade->setErrorHandler(function (int $level, string $message, ?string $file = null, ?int $line = null): bool {
            $this->calls[] = ['error', [$level, $message, $file, $line]];

            return true;
        });
        // Only the handler of the facade is tested: remove it from PHP again.
        restore_error_handler();
    }

    private function whoopsHandler(): \Closure
    {
        return function (\Throwable $e): void {
            $this->calls[] = ['whoops', $e->getMessage()];
        };
    }

    private function exceptionFrom(string $file, string $message): \RuntimeException
    {
        $exception = new \RuntimeException($message);
        (new \ReflectionProperty(\Exception::class, 'file'))->setValue($exception, $file);

        return $exception;
    }
}
