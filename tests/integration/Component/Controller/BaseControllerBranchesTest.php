<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Controller;

use Genesis\Component\Controller\BaseController;
use Genesis\Component\Controller\JsonController;
use Genesis\Component\Response\JsonResponse;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * RESTful controllers: HTTP verb and path to action (index, create, display, edit, store,
 * replace, update, destroy, wildcards), undefined actions (404 for reading, 405 for changes).
 */
final class BaseControllerBranchesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->genesis['request'] = new AdminRequest('GET');
    }

    /**
     * A controller that reports the action and its arguments.
     */
    private function controller(): BaseController
    {
        return new class($this->genesis) extends BaseController {
            protected array $httpVerbs = [
                'GET' => [
                    '/'         => 'index',
                    '/create'   => 'create',
                    '/*'        => 'display',
                    '/*/edit'   => 'edit',
                    '/*/**'     => 'files',
                ],
                'POST' => [
                    '/'  => 'store',
                ],
                'PUT' => [
                    '/*' => 'replace',
                ],
                'PATCH' => [
                    '/*' => 'update',
                ],
                'DELETE' => [
                    '/*' => 'destroy',
                ],
                'OPTIONS' => [
                    '/*' => 'missingMethod',
                ],
            ];

            public function index(): mixed
            {
                return ['index', $this->params];
            }

            public function display(mixed $id): mixed
            {
                return ['display', $id];
            }

            public function edit(mixed $id): mixed
            {
                return ['edit', $id];
            }

            public function files(string ...$path): array
            {
                return ['files', $path];
            }

            public function store(): mixed
            {
                return ['store'];
            }

            public function load(mixed $id): mixed
            {
                return $this->loadResource($id);
            }
        };
    }

    /**
     * Paths and verbs select the action; variables are passed as arguments.
     */
    public function testActions(): void
    {
        $controller = $this->controller();

        self::assertSame(['index', ['a' => 1]], $controller->execute('GET', [], ['a' => 1]));
        self::assertSame(['index', []], $controller->execute('HEAD', [], []));
        self::assertSame(['display', '12'], $controller->execute('GET', ['12'], []));
        self::assertSame(['edit', '12'], $controller->execute('GET', ['12', 'edit'], []));
        self::assertSame(['files', ['12', 'a', 'b.png']], $controller->execute('GET', ['12', 'a', 'b.png'], []));
        self::assertSame(['store'], $controller->execute('POST', [], []));
    }

    /**
     * @return array<string,array{string,string[],int}>
     */
    public static function undefinedActions(): array
    {
        return [
            'not implemented create' => ['GET', ['create'], 404],
            'unknown path' => ['GET', ['12', 'edit', 'more'], 404],
            'not implemented replace' => ['PUT', ['12'], 405],
            'not implemented update' => ['PATCH', ['12'], 405],
            'not implemented destroy' => ['DELETE', ['12'], 405],
            'no root action' => ['PUT', [], 405],
            'unknown verb' => ['TRACE', [], 405],
            'missing method' => ['OPTIONS', ['12'], 405],
            'post with path' => ['POST', ['12'], 405],
        ];
    }

    /**
     * @dataProvider undefinedActions
     * @param string[] $path
     */
    public function testUndefinedActions(string $method, array $path, int $code): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode($code);

        $this->controller()->execute($method, $path, []);
    }

    /**
     * The default actions of the base controller are all undefined.
     */
    public function testDefaultActionsAreUndefined(): void
    {
        $controller = new class($this->genesis) extends BaseController {
        };

        foreach (['index' => [], 'create' => [], 'store' => [], 'display' => [1], 'edit' => [1], 'replace' => [1], 'update' => [1], 'destroy' => [1]] as $action => $arguments) {
            try {
                $controller->{$action}(...$arguments);
                self::fail("{$action}() is defined.");
            } catch (\RuntimeException $e) {
                self::assertSame(404, $e->getCode(), $action);
            }
        }
    }

    public function testForbidden(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(403);

        $this->controller()->forbidden();
    }

    public function testLoadResource(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Resource Not Found');

        $this->controller()->load(1);
    }

    /**
     * JSON controllers wrap other results into JSON responses.
     */
    public function testJsonController(): void
    {
        $controller = new class($this->genesis) extends JsonController {
            public function index(): mixed
            {
                return ['a' => 1];
            }

            public function display(mixed $id): mixed
            {
                return new JsonResponse(['id' => $id]);
            }
        };

        $content = new \ReflectionProperty(JsonResponse::class, 'content');

        $response = $controller->execute('GET', [], []);
        self::assertSame(['a' => 1], $content->getValue($response));

        $response = $controller->execute('GET', ['5'], []);
        self::assertSame(['id' => '5'], $content->getValue($response));
    }
}
