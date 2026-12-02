<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Router;

use Genesis\Admin\Theme as AdminTheme;
use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\JsonResponse;
use Genesis\Component\Response\Response;
use Genesis\Component\Router\Router;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Whoops\Exception\ErrorException;
use Whoops\Run;

/**
 * The shared administration router: Router::dispatch() as the platform admin routers
 * call it (boot, load the admin, execute the page, turn errors into error pages, send).
 *
 * The router loads once per request (a static flag) and needs GENESIS_ADMIN_PATH, which
 * also makes Genesis::admin() true: every test runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class RouterTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        define('GENESIS_ADMIN_PATH', GENESIS_ROOT . '/tests/integration/Support/admin');
        require_once __DIR__ . '/RouterTestController.php';

        // Set by the platform admin routers in boot() (see RendersAdmin::adminTheme()).
        $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/common']);
        $this->genesis['base_url'] = '/admin/index.php?option=com_genesis';
        $this->genesis['ajax_suffix'] = '&format=json';
        $this->genesis['ajax_nonce'] = 'test-nonce';
        $this->genesis['routes'] = ['1' => '&view=%s&theme=test'];
        $this->genesis['request'] = new AdminRequest('GET');
    }

    protected function tearDown(): void
    {
        if (isset($this->genesis['errors']) && $this->genesis['errors'] instanceof Run) {
            $this->genesis['errors']->unregister();
        }

        parent::tearDown();
    }

    public function testDispatchSendsThePage(): void
    {
        $this->bootTheme();
        $this->siteFile('theme/includes/genesis.php', "<?php\ndefine('GENESIS_TEST_THEME_INCLUDE', 'theme');\n");

        $this->expectOutputString('<p>Router test page</p>');
        self::assertTrue($this->router('routertest')->dispatch());

        // The theme's includes/genesis.php (theme classes, event listeners) is loaded with the admin.
        self::assertSame('theme', \constant('GENESIS_TEST_THEME_INCLUDE'));
        self::assertInstanceOf(AdminTheme::class, $this->genesis['admin.theme']);
        // The platform's admin event listener is subscribed.
        self::assertTrue($this->genesis->fireEvent('admin.global.save')['saved']);
    }

    public function testDispatchSendsTheHeadersOfTheResponse(): void
    {
        $this->bootTheme();

        // Redirect: no body, the status line and the Location header.
        $this->expectOutputString('');
        $router = $this->router('routertest', 'GET', ['redirect']);
        self::assertTrue($router->dispatch());

        self::assertSame('303 See Other', $router->sent->getStatus());
        self::assertSame(['Location' => ['/admin/elsewhere']], $router->sent->getHeaders());
    }

    public function testTheCustomIncludeOfTheThemeComesFirst(): void
    {
        $this->bootTheme();
        $this->siteFile('theme/includes/genesis.php', "<?php\ndefine('GENESIS_TEST_THEME_INCLUDE', 'theme');\n");
        $this->siteFile('theme/custom/includes/genesis.php', "<?php\ndefine('GENESIS_TEST_THEME_INCLUDE', 'custom');\n");

        $router = $this->router('routertest', 'GET', [], 'html', false);
        $router->dispatch();

        self::assertSame('custom', \constant('GENESIS_TEST_THEME_INCLUDE'));
        self::assertSame('<p>Router test page</p>', (string) $router->sent);

        // Loaded once per request.
        self::assertSame($router, $router->load());
    }

    public function testWithoutAThemeTheErrorPageHandlerIsRegisteredForAdministrators(): void
    {
        $this->administrator(true);

        $router = $this->router('routertest', 'GET', [], 'html', false);
        $router->dispatch();

        self::assertInstanceOf(Run::class, $this->genesis['errors']);
        self::assertSame('<p>Router test page</p>', (string) $router->sent);
    }

    public function testWithoutAThemeOtherUsersGetNoErrorDetails(): void
    {
        $this->administrator(false);

        $this->router('routertest', 'GET', [], 'html', false)->dispatch();

        self::assertFalse(isset($this->genesis['errors']));
    }

    public function testInDebugModeErrorsAreThrown(): void
    {
        $this->bootTheme();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Page Not Found');

        $this->router('missing')->dispatch();
    }

    public function testPhpErrorsAreAlwaysThrown(): void
    {
        $this->bootTheme();
        $this->production();

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Undefined variable');

        $this->router('routertest', 'GET', ['php-error'], 'html', false)->dispatch();
    }

    public function testErrorsBecomeAnErrorPage(): void
    {
        $this->bootTheme();
        $this->production();

        $router = $this->router('missing', 'GET', [], 'html', false);
        $router->dispatch();

        self::assertInstanceOf(HtmlResponse::class, $router->sent);
        self::assertSame(404, $router->sent->getStatusCode());
        self::assertStringContainsString('<h1>404 Not Found</h1>', $router->sent->getContent());
        self::assertStringContainsString('Page Not Found', $router->sent->getContent());
    }

    public function testInvalidSecurityTokensAreRefused(): void
    {
        $this->bootTheme();
        $this->production();

        $router = $this->router('routertest', 'POST', [], 'html', false);
        $router->validToken = false;
        $router->dispatch();

        self::assertSame(403, $router->sent->getStatusCode());
        self::assertStringContainsString('Invalid security token; please reload the page and try again.', $router->sent->getContent());
    }

    public function testJsonErrors(): void
    {
        define('GENESIS_DEBUG', false);
        $this->bootTheme();
        $this->production();

        $router = $this->router('routertest', 'GET', ['failure'], 'json', false);
        $router->dispatch();

        self::assertInstanceOf(JsonResponse::class, $router->sent);
        $json = $this->json($router->sent);
        self::assertSame(500, $json['code']);
        self::assertFalse($json['success']);
        self::assertSame([['code' => 500, 'message' => 'Broken page']], $json['exceptions']);
        self::assertStringContainsString('Broken page', $json['html']);
    }

    public function testHtmlPagesAreAlsoSentAsJson(): void
    {
        define('GENESIS_DEBUG', false);
        $this->bootTheme();

        $json = $this->json($this->router('routertest', 'GET', [], 'json')->execute('routertest', 'GET', [], [], 'json'));
        self::assertSame(['code' => 200, 'success' => true, 'html' => '<p>Router test page</p>'], $json);

        $response = $this->router('routertest')->execute('routertest', 'GET', ['gone'], [], 'json');
        self::assertSame(['code' => 200, 'success' => true, 'html' => '<p>gone</p>'], $this->json($response));
    }

    public function testRestrictedAdministratorsGetNoHtmlPagesAsJson(): void
    {
        $this->bootTheme();
        $this->genesis['admin.restricted'] = true;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);

        $this->router('routertest')->execute('routertest', 'GET', [], [], 'json');
    }

    public function testResponsesOfTheControllerAreKept(): void
    {
        $this->bootTheme();

        $response = $this->router('routertest')->execute('routertest', 'GET', ['gone']);
        self::assertInstanceOf(HtmlResponse::class, $response);
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('<p>gone</p>', $response->getContent());
    }

    /**
     * @param list<string> $path
     * @param bool $send send the response as the base router does (headers and output)
     */
    private function router(string $resource, string $method = 'GET', array $path = [], string $format = 'html', bool $send = true): Router
    {
        return new class($this->genesis, $resource, $method, $path, $format, $send) extends Router {
            public bool $validToken = true;
            public ?Response $sent = null;

            public function __construct(\Genesis\Framework\Genesis $container, string $resource, string $method, array $path, string $format, private bool $output)
            {
                parent::__construct($container);
                $this->resource = $resource;
                $this->method = $method;
                $this->path = $path;
                $this->format = $format;
            }

            protected function boot(): mixed
            {
                $this->params = ['ajax' => $this->format === 'json', 'location' => $this->resource, 'method' => $this->method, 'format' => $this->format, 'params' => []];

                return $this;
            }

            protected function checkSecurityToken(): bool
            {
                return $this->validToken;
            }

            protected function send(Response $response): mixed
            {
                $this->sent = $response;

                return $this->output ? parent::send($response) : true;
            }
        };
    }

    private function production(): void
    {
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => new \Genesis\Component\Config\Config(['debug' => false, 'production' => true, 'compile_twig' => true, 'compile_yaml' => true]);
    }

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

    /**
     * @return array<string, mixed> the JSON the browser receives
     */
    private function json(Response $response): array
    {
        self::assertInstanceOf(JsonResponse::class, $response);
        $level = ob_get_level();
        $json = (string) $response;
        while (ob_get_level() < $level) {
            ob_start();
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
