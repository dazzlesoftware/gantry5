<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Component\Response\Response;
use Genesis\Component\Router\Router;

/**
 * The shared administration router (Genesis\Component\Router\Router::execute()) without a CMS:
 * resolves the controller class from the resource and format, checks the security token
 * for changes and executes the controller, as the platform admin routers do.
 */
final class TestAdminRouter extends Router
{
    /** @var bool Result of the CMS security token check (form token / nonce). */
    public bool $validToken = true;

    protected function boot(): mixed
    {
        return $this;
    }

    protected function checkSecurityToken(): bool
    {
        return $this->validToken;
    }

    public function errorResponse(\Exception $e, bool $json = false): Response
    {
        return $this->getErrorResponse($e, $json);
    }

    protected function send(Response $response): mixed
    {
        return $response;
    }
}
