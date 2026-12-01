<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Component\Response\JsonResponse;
use Genesis\Component\Response\Response;

/**
 * Sends administration requests through the shared admin router, the way the platform
 * routers do (src/platforms/joomla/classes/Genesis/Admin/Router.php::boot()): the view
 * ("configurations/default/layout") is split into the resource and the path, the request
 * becomes $container['request'] and the router parameters are ajax, location, method,
 * format and params. For IntegrationTestCase subclasses using RendersAdmin, after bootTheme().
 */
trait DrivesAdmin
{
    protected ?TestAdminRouter $router = null;

    /**
     * Starts a new administration request (on a CMS, one request per PHP process): a fresh
     * container on the same temporary site, so the outline configuration is loaded again
     * (it is locked once read) and the changes of the previous request are read from disk.
     */
    protected function nextRequest(string $outline = 'default', ?string $theme = null): void
    {
        $global = $this->genesis['global'];
        $this->genesis = \Genesis\Framework\Genesis::restart();
        $this->genesis['global'] = static fn () => $global;
        $this->genesis['streams']->register();
        $this->bootTheme($outline, $theme);
        $this->adminTheme();
        $this->router = null;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $get
     */
    protected function adminRequest(string $method, string $view, array $post = [], string $format = 'html', array $get = []): Response
    {
        if (!isset($this->genesis['admin.theme'])) {
            $this->adminTheme();
        }

        $request = new AdminRequest($method, $get, $post);
        unset($this->genesis['request']);
        $this->genesis['request'] = $request;

        $path = array_values(array_filter(explode('/', $view), static fn ($part) => $part !== ''));
        $resource = (string) array_shift($path);
        $method = $request->getMethod();

        $this->router ??= new TestAdminRouter($this->genesis);

        return $this->router->execute($resource, $method, $path, [
            'user' => null,
            'ajax' => $format === 'json',
            'location' => $resource,
            'method' => $method,
            'format' => $format,
            'params' => $request->post->getJsonArray('params'),
        ], $format);
    }

    /**
     * A JSON administration request: the response content as the browser receives it
     * (JsonResponse::__toString() would empty PHPUnit's output buffers).
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    protected function adminJson(string $method, string $view, array $post = [], array $get = []): array
    {
        $response = $this->adminRequest($method, $view, $post, 'json', $get);
        self::assertInstanceOf(JsonResponse::class, $response, "{$method} {$view} returns JSON.");

        return self::jsonContent($response);
    }

    /**
     * @return array<string, mixed> success, code and the response content
     */
    protected static function jsonContent(JsonResponse $response): array
    {
        $read = static fn (string $property) => (new \ReflectionProperty(JsonResponse::class, $property))->getValue($response);

        $json = ['code' => $response->getStatusCode(), 'success' => $read('success')] + ($read('exceptions') ? ['exceptions' => $read('exceptions')] : []) + $read('content');

        // As JSON: objects (layout items, ...) become arrays.
        return json_decode((string) json_encode($json), true);
    }

    /**
     * Asserts that the request fails with the given exception code (the router turns it into the HTTP status).
     *
     * @param array<string, mixed> $post
     */
    protected function assertAdminError(int $code, string $method, string $view, array $post = [], string $format = 'html', ?string $message = null): \Throwable
    {
        try {
            $this->adminRequest($method, $view, $post, $format);
        } catch (\Throwable $e) {
            self::assertSame($code, $e->getCode(), "{$method} {$view}: " . get_class($e) . ': ' . $e->getMessage());
            if ($message !== null) {
                self::assertStringContainsString($message, $e->getMessage());
            }

            return $e;
        }

        self::fail("{$method} {$view} should fail with code {$code}.");
    }
}
