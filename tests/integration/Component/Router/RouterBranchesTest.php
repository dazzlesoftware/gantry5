<?php

declare(strict_types=1);

namespace Genesis\Admin\Controller\Html {

    use Genesis\Component\Controller\BaseController;
    use Whoops\Exception\ErrorException;

    /**
     * Test fixture (RouterTest): an administration controller that returns plain strings, like
     * controllers that do not extend HtmlController.
     */
    final class Routerfixture extends BaseController
    {
        public function index(): string
        {
            return 'index page';
        }

        public function store(): string
        {
            return 'stored';
        }

        public function display(mixed $id): mixed
        {
            if ($id === 'php-error') {
                throw new ErrorException('PHP error', 0, E_WARNING, __FILE__, __LINE__);
            }
            if ($id === 'json') {
                return new \Genesis\Component\Response\JsonResponse(['id' => $id]);
            }
            if ($id === 'missing') {
                throw new \RuntimeException('Missing item', 404);
            }

            return parent::display($id);
        }
    }
}

namespace Genesis\Tests\Integration\Component\Router {

    use Genesis\Component\Config\Config;
    use Genesis\Component\Response\HtmlResponse;
    use Genesis\Component\Response\JsonResponse;
    use Genesis\Component\Response\Response;
    use Genesis\Component\Router\Router;
    use Genesis\Framework\Genesis;
    use Genesis\Tests\Integration\Support\IntegrationTestCase;
    use Genesis\Tests\Integration\Support\RendersAdmin;
    use Genesis\Tests\Integration\Support\TestAdminRouter;
    use Whoops\Exception\ErrorException;

    /**
     * The shared administration router: controller lookup, security token, JSON fallback, error
     * responses, dispatch() (load() once per request, error pages, sending the response).
     *
     * Separate processes: the tests define GENESIS_DEBUG (or GENESIS_ADMIN_PATH, or reset the
     * container instance), which would leak into the other tests of the run.
     * @runTestsInSeparateProcesses
     * @preserveGlobalState disabled
     */
    final class RouterBranchesTest extends IntegrationTestCase
    {
        use RendersAdmin;

        public static function setUpBeforeClass(): void
        {
            // Defined by Genesis::instance() on the platforms (JSON responses with exceptions read it).
            if (!defined('GENESIS_DEBUG')) {
                define('GENESIS_DEBUG', true);
            }
        }

        /**
         * Results of controllers that are not responses become HTML responses.
         */
        public function testExecuteWrapsPlainResults(): void
        {
            $router = new TestAdminRouter($this->genesis);

            $response = $router->execute('routerfixture');
            self::assertInstanceOf(HtmlResponse::class, $response);
            self::assertSame('index page', $response->getContent());

            self::assertSame('stored', $router->execute('routerfixture', 'POST')->getContent());
        }

        /**
         * Changes need a valid security token; GET and HEAD requests do not.
         */
        public function testExecuteChecksTheSecurityToken(): void
        {
            $router = new TestAdminRouter($this->genesis);
            $router->validToken = false;

            self::assertSame('index page', $router->execute('routerfixture', 'HEAD')->getContent());

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionCode(403);
            $router->execute('routerfixture', 'POST');
        }

        /**
         * Pages without a JSON controller are returned as JSON (HTML in "html").
         */
        public function testExecuteFallsBackToHtmlForJson(): void
        {
            $router = new TestAdminRouter($this->genesis);

            $response = $router->execute('routerfixture', 'GET', [], [], 'json');
            self::assertInstanceOf(JsonResponse::class, $response);
            $content = (new \ReflectionProperty(JsonResponse::class, 'content'))->getValue($response);
            self::assertSame(['html' => 'index page'], $content);

            // HTML controllers that answer with JSON.
            $json = $router->execute('routerfixture', 'GET', ['json'], [], 'json');
            self::assertSame(['id' => 'json'], (new \ReflectionProperty(JsonResponse::class, 'content'))->getValue($json));
        }

        /**
         * Restricted administration access: no HTML pages as JSON.
         */
        public function testExecuteHasNoJsonFallbackForRestrictedAccess(): void
        {
            $this->genesis['admin.restricted'] = true;
            $router = new TestAdminRouter($this->genesis);

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionCode(404);
            $router->execute('routerfixture', 'GET', [], [], 'json');
        }

        public function testExecuteOfAMissingPage(): void
        {
            $router = new TestAdminRouter($this->genesis);

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Page Not Found');
            $router->execute('no/such/page');
        }

        /**
         * Error pages: the admin error template with the status, as HTML or inside JSON.
         */
        public function testErrorResponse(): void
        {
            $this->bootTheme();
            $this->adminTheme();
            $router = new TestAdminRouter($this->genesis);

            $response = $router->errorResponse(new \RuntimeException('Nothing here', 404));
            self::assertInstanceOf(HtmlResponse::class, $response);
            self::assertSame(404, $response->getStatusCode());
            self::assertStringContainsString('Nothing here', $response->getContent());

            $response = $router->errorResponse(new \RuntimeException('Nothing here', 404), true);
            self::assertInstanceOf(JsonResponse::class, $response);
            self::assertSame(404, $response->getStatusCode());
            $content = (new \ReflectionProperty(JsonResponse::class, 'content'))->getValue($response);
            self::assertStringContainsString('Nothing here', $content['html']);
        }

        /**
         * load() prepares the administration once per request (PHP process): the theme
         * includes (custom/includes/genesis.php first), the streams and the admin theme.
         * Declared first: the first dispatch() of the process runs it.
         */
        public function testLoadPreparesTheAdministration(): void
        {
            $loaded = (new \ReflectionMethod(Router::class, 'load'))->getStaticVariables()['loaded'] ?? false;
            if ($loaded) {
                self::markTestSkipped('Router::load() already ran in this PHP process (once per request).');
            }

            // A theme folder without a theme object: the router registers the streams and, for
            // administrators, the detailed error handler.
            unset($this->genesis['platform']);
            $this->genesis['platform'] = static fn ($c) => new class($c) extends \Genesis\Framework\Platform {
                public function canViewErrorDetails(): bool
                {
                    return true;
                }
            };
            $this->genesis['theme.path'] = $this->site . '/theme';
            $this->siteFile('theme/includes/genesis.php', "<?php\n\$GLOBALS['genesis_router_test'] = 'includes';\n");

            $router = $this->router('routerfixture');
            try {
                self::assertSame($router, $router->load());
                self::assertInstanceOf(\Whoops\Run::class, $this->genesis['errors']);
            } finally {
                if (isset($this->genesis['errors'])) {
                    $this->genesis['errors']->unregister();
                }
            }

            self::assertSame('includes', $GLOBALS['genesis_router_test']);
            self::assertInstanceOf(\Genesis\Admin\Theme::class, $this->genesis['admin.theme']);
            self::assertContains('genesis-theme', stream_get_wrappers());

            // Once per request.
            $GLOBALS['genesis_router_test'] = null;
            self::assertSame($router, $router->load());
            self::assertNull($GLOBALS['genesis_router_test']);
            unset($GLOBALS['genesis_router_test']);
        }

        /**
         * dispatch() executes the controller and sends the response with its headers.
         */
        public function testDispatchSendsTheResponse(): void
        {
            $router = $this->router('routerfixture');

            $this->expectOutputString('index page');
            self::assertTrue($this->withoutHeaderWarnings(static fn () => $router->dispatch()));
            self::assertSame(200, $router->sent?->getStatusCode());
        }

        /**
         * Outside debug mode errors become error pages with their status.
         */
        public function testDispatchSendsErrorPages(): void
        {
            $this->debug(false);
            $router = $this->router('routerfixture', ['missing']);
            // Set by the platform admin routers (as in RendersAdmin::adminTheme()).
            $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/common']);
            $this->genesis['admin.theme'] = new \Genesis\Admin\Theme(GENESIS_ADMIN_PATH);
            $this->genesis['base_url'] = '/admin/index.php?option=com_genesis';
            $this->genesis['ajax_suffix'] = '&format=json';
            $this->genesis['ajax_nonce'] = 'test-nonce';
            $this->genesis['routes'] = ['1' => '&view=%s&theme=test'];

            ob_start();
            $result = $this->withoutHeaderWarnings(static fn () => $router->dispatch());
            $output = (string) ob_get_clean();

            self::assertTrue($result);
            self::assertStringContainsString('Missing item', $output);
            self::assertSame(404, $router->sent?->getStatusCode());
        }

        /**
         * In debug mode errors are thrown (to the error handler).
         */
        public function testDispatchThrowsErrorsInDebugMode(): void
        {
            $router = $this->router('routerfixture', ['missing']);

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Missing item');
            $router->dispatch();
        }

        /**
         * PHP errors (Whoops ErrorException) are always thrown.
         */
        public function testDispatchThrowsPhpErrors(): void
        {
            $this->debug(false);
            $router = $this->router('routerfixture', ['php-error']);

            $this->expectException(ErrorException::class);
            $router->dispatch();
        }

        /**
         * PHPUnit has written to the console before the test: header() cannot send anything
         * and warns ("headers already sent"); other errors are not affected.
         */
        private function withoutHeaderWarnings(callable $callback): mixed
        {
            set_error_handler(static fn (int $level, string $message): bool => str_contains($message, 'headers already sent'), E_WARNING);
            try {
                return $callback();
            } finally {
                restore_error_handler();
            }
        }

        private function debug(bool $debug): void
        {
            $global = $this->genesis['global']->toArray();
            unset($this->genesis['global']);
            $this->genesis['global'] = new Config(['debug' => $debug] + $global);
        }

        /**
         * A router like the platform routers: sends the response with the HTTP headers.
         *
         * @param string[] $path
         */
        private function router(string $resource, array $path = []): Router
        {
            if (!defined('GENESIS_ADMIN_PATH')) {
                define('GENESIS_ADMIN_PATH', GENESIS_ROOT . '/tests/integration/Support/admin');
            }

            return new class($this->genesis, $resource, $path) extends Router {
                public ?Response $sent = null;

                public function __construct(Genesis $container, string $resource, array $path)
                {
                    parent::__construct($container);
                    $this->resource = $resource;
                    $this->path = $path;
                }

                protected function boot(): mixed
                {
                    return $this;
                }

                protected function checkSecurityToken(): bool
                {
                    return true;
                }

                protected function send(Response $response): mixed
                {
                    $this->sent = $response;
                    $response->setHeader('X-Test', '1');

                    return parent::send($response);
                }
            };
        }
    }
}
