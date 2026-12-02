<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Security;

use Genesis\Framework\Platform;
use Genesis\Framework\Request;
use Genesis\Framework\Services\ErrorServiceProvider;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Whoops\Handler\JsonResponseHandler;
use Whoops\Handler\PrettyPageHandler;
use Whoops\Run;

/**
 * Detailed (Whoops) error pages only for logged-in administrators, with request and environment
 * data hidden (ported from the Gantry 5.6.5-5.6.7 security fixes, upstream c26316d36, 5e8d37f4d
 * and 5f4d04c4c). Before, any visitor of a site in development mode (production off) got a debug
 * page with the server environment (database credentials, salts) on any error, including
 * anonymous particle AJAX requests.
 */
final class ErrorPageSecurityTest extends IntegrationTestCase
{
    /** @var array<string,mixed> */
    private array $backup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->backup = ['server' => $_SERVER, 'cookie' => $_COOKIE, 'post' => $_POST, 'env' => $_ENV];
    }

    protected function tearDown(): void
    {
        if (isset($this->genesis['errors']) && $this->genesis['errors'] instanceof Run) {
            $this->genesis['errors']->unregister();
        }

        $_SERVER = $this->backup['server'];
        $_COOKIE = $this->backup['cookie'];
        $_POST = $this->backup['post'];
        $_ENV = $this->backup['env'];
        putenv('GENESIS_TEST_DB_PASSWORD');

        parent::tearDown();
    }

    /**
     * Replaces the platform with one whose current user is (or is not) an administrator.
     */
    private function administrator(bool $administrator): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c, $administrator) extends Platform {
            public function __construct($container, private bool $administrator)
            {
                parent::__construct($container);
            }

            public function canViewErrorDetails(): bool
            {
                return $this->administrator;
            }
        };
    }

    public function testPlatformsShowNoDetailsByDefault(): void
    {
        self::assertFalse((new Platform($this->genesis))->canViewErrorDetails());
        self::assertFalse(ErrorServiceProvider::allowed($this->genesis));
    }

    public function testVisitorsNeverGetTheDetailedErrorHandler(): void
    {
        $this->administrator(false);

        // Defense in depth: the provider itself refuses.
        $this->genesis->register(new ErrorServiceProvider());
        self::assertFalse(isset($this->genesis['errors']));
    }

    public function testThemeDoesNotRegisterTheErrorPageForVisitorsInDevelopmentMode(): void
    {
        $this->administrator(false);
        // Development mode, debugging on: was enough to show the page to everyone.
        self::assertFalse((bool) $this->genesis['global']->get('production'));
        self::assertTrue($this->genesis->debug());

        $this->bootTheme();
        $this->genesis['theme'];

        self::assertFalse(isset($this->genesis['errors']), 'Visitors must not get the Whoops error page.');
    }

    public function testThemeRegistersTheErrorPageForAdministratorsInDebugMode(): void
    {
        $this->administrator(true);

        $this->bootTheme();
        $this->genesis['theme'];

        self::assertTrue(isset($this->genesis['errors']));
        self::assertInstanceOf(Run::class, $this->genesis['errors']);
    }

    /**
     * A platform that cannot answer (not booted, failing user lookup) shows no details.
     */
    public function testNoDetailsWhenThePlatformFails(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static function (): never {
            throw new \RuntimeException('Platform not available');
        };

        self::assertFalse(ErrorServiceProvider::allowed($this->genesis));
    }

    /**
     * HTML requests get only the error page; AJAX requests (X-Requested-With) also the JSON
     * handler.
     */
    public function testJsonHandlerOnlyForJsonAndAjaxRequests(): void
    {
        $this->administrator(true);
        $_SERVER['HTTP_ACCEPT'] = 'text/html';
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);

        $this->genesis->register(new ErrorServiceProvider());
        $handlers = array_map('get_class', $this->genesis['errors']->getHandlers());
        self::assertSame([PrettyPageHandler::class], $handlers);
        $this->genesis['errors']->unregister();

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        unset($this->genesis['request'], $this->genesis['errors']);
        $this->genesis['request'] = new Request();

        $this->genesis->register(new ErrorServiceProvider());
        $handlers = array_map('get_class', $this->genesis['errors']->getHandlers());
        self::assertSame([PrettyPageHandler::class, JsonResponseHandler::class], $handlers);
    }

    /**
     * Superglobals that hosts replaced with objects (phpBB) are not read; session keys are hidden.
     */
    public function testGuardedSuperglobalsAreSkipped(): void
    {
        $session = $_SESSION ?? null;
        $files = $_FILES;
        $server = $_SERVER;

        try {
            $_SESSION = ['user_token' => 'secret'];
            // Request inputs hold references to the superglobals (typed arrays): break them first.
            unset($_SERVER, $_COOKIE, $_POST, $_ENV, $_FILES);
            $_SERVER = new \ArrayObject(['DB_PASSWORD' => 'secret']);
            $_COOKIE = new \ArrayObject(['session' => 'secret']);
            $_POST = new \ArrayObject(['pwd' => 'secret']);
            $_ENV = new \ArrayObject(['APP_KEY' => 'secret']);
            $_FILES = new \ArrayObject(['upload' => []]);

            $page = new PrettyPageHandler();
            ErrorServiceProvider::hideSensitiveData($page);
        } finally {
            $_SERVER = $server;
            $_FILES = $files;
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
        }

        $hidden = (new \ReflectionProperty(PrettyPageHandler::class, 'blacklist'))->getValue($page);
        self::assertSame(['user_token'], $hidden['_SESSION']);
        self::assertSame([], $hidden['_COOKIE']);
        self::assertSame([], $hidden['_POST']);
        self::assertSame([], $hidden['_FILES']);
        self::assertNotContains('DB_PASSWORD', $hidden['_SERVER']);
    }

    public function testErrorPageHidesSecretsAndPaths(): void
    {
        $this->administrator(true);

        $_SERVER['DB_PASSWORD'] = 'hunter2';
        $_SERVER['AUTH_SALT'] = 'salt';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_COOKIE['wordpress_logged_in_123'] = 'session';
        $_POST['pwd'] = 'password';
        $_ENV['APP_KEY'] = 'key';
        putenv('GENESIS_TEST_DB_PASSWORD=secret');

        $this->genesis->register(new ErrorServiceProvider('json'));

        /** @var Run $errors */
        $errors = $this->genesis['errors'];
        $page = null;
        $json = null;
        foreach ($errors->getHandlers() as $handler) {
            if ($handler instanceof PrettyPageHandler) {
                $page = $handler;
            } elseif ($handler instanceof JsonResponseHandler) {
                $json = $handler;
            }
        }

        self::assertInstanceOf(PrettyPageHandler::class, $page);
        self::assertInstanceOf(JsonResponseHandler::class, $json);

        // JSON errors carry no stack trace.
        self::assertFalse($json->addTraceToOutput());

        // No editor links (absolute file paths as URLs).
        self::assertFalse($page->getEditorHref(__FILE__, 1));

        $hidden = (new \ReflectionProperty(PrettyPageHandler::class, 'blacklist'))->getValue($page);

        foreach (['DB_PASSWORD', 'AUTH_SALT', 'GENESIS_TEST_DB_PASSWORD'] as $key) {
            self::assertContains($key, $hidden['_SERVER'], "\$_SERVER['{$key}'] must be hidden");
        }
        self::assertContains('wordpress_logged_in_123', $hidden['_COOKIE']);
        self::assertContains('pwd', $hidden['_POST']);
        self::assertContains('APP_KEY', $hidden['_ENV']);
        self::assertContains('GENESIS_TEST_DB_PASSWORD', $hidden['_ENV']);

        // Harmless request details stay visible.
        self::assertNotContains('HTTP_ACCEPT', $hidden['_SERVER']);
        self::assertNotContains('REQUEST_METHOD', $hidden['_SERVER']);
    }
}
