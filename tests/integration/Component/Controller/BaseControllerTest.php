<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Controller;

use Genesis\Component\Controller\BaseController;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * REST routing of the administration controllers: actions a controller does not
 * implement answer 404 (GET, HEAD) or 405 (other methods).
 */
final class BaseControllerTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, list<string>, int, string}>
     */
    public static function unimplementedActions(): iterable
    {
        yield 'index' => ['GET', [], 404, 'Page Not Found'];
        yield 'head of index' => ['HEAD', [], 404, 'Page Not Found'];
        yield 'display' => ['GET', ['3'], 404, 'Page Not Found'];
        yield 'create' => ['GET', ['create'], 404, 'Page Not Found'];
        yield 'edit' => ['GET', ['3', 'edit'], 404, 'Page Not Found'];
        yield 'store' => ['POST', [], 405, 'Invalid Action'];
        yield 'replace' => ['PUT', ['3'], 405, 'Invalid Action'];
        yield 'update' => ['PATCH', ['3'], 405, 'Invalid Action'];
        yield 'destroy' => ['DELETE', ['3'], 405, 'Invalid Action'];
        yield 'unknown method' => ['OPTIONS', [], 405, 'Invalid Action'];
        yield 'unknown path' => ['GET', ['3', 'edit', 'more'], 404, 'Page Not Found'];
        yield 'routed to a missing method' => ['GET', ['3', 'missing'], 404, 'Page Not Found'];
    }

    /**
     * @dataProvider unimplementedActions
     * @param list<string> $path
     */
    public function testUnimplementedActions(string $method, array $path, int $code, string $message): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode($code);
        $this->expectExceptionMessage($message);

        $this->controller()->execute($method, $path, []);
    }

    public function testForbidden(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(403);

        $this->controller()->forbidden();
    }

    public function testMissingResources(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Resource Not Found');

        $this->controller()->execute('GET', ['3', 'load'], []);
    }

    private function controller(): BaseController
    {
        return new class($this->genesis) extends BaseController {
            protected array $httpVerbs = [
                'GET' => ['/' => 'index', '/create' => 'create', '/*' => 'display', '/*/edit' => 'edit', '/*/missing' => 'missingAction', '/*/load' => 'load'],
                'POST' => ['/' => 'store'],
                'PUT' => ['/*' => 'replace'],
                'PATCH' => ['/*' => 'update'],
                'DELETE' => ['/*' => 'destroy'],
            ];

            public function load(string $id): mixed
            {
                return $this->loadResource($id);
            }
        };
    }
}
