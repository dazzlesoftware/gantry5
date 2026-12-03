<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Grav\Admin2;

use Grav\Common\Grav;
use Grav\Common\User\Interfaces\UserInterface;
use Grav\Framework\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST /api/v1/genesis/handoff (Grav API plugin, registered by the Genesis plugin on onApiRegisterRoutes).
 *
 * Answers the Genesis page of Admin2 with a handoff ticket and the address to post it to
 * ({admin2 route}/genesis/handoff). The API authenticates the caller (Admin2's token) before this runs;
 * the caller must also have the Genesis administration permissions (Access::canUseGenesis()).
 *
 * The API plugin instantiates its controllers as new Controller($grav, $config) and calls the method with the
 * PSR-7 request. This class does not extend the API plugin's AbstractApiController, so the file loads (and is
 * tested) without the API plugin.
 */
class HandoffController
{
    public function __construct(protected Grav $grav, protected mixed $config = null)
    {
    }

    public function handoff(ServerRequestInterface $request): ResponseInterface
    {
        $user = $request->getAttribute('api_user');
        if (!$user instanceof UserInterface) {
            return $this->json(401, ['status' => 401, 'title' => 'Unauthorized', 'detail' => 'Sign in to Admin2 first.']);
        }

        // API keys limited to some scopes never open the Genesis administration.
        $scopes = $request->getAttribute('api_key_scopes');
        if (is_array($scopes) && $scopes !== []) {
            return $this->json(403, ['status' => 403, 'title' => 'Forbidden', 'detail' => 'API keys cannot open the Genesis administration.']);
        }

        $standalone = Standalone::detect($this->grav);
        if (!$standalone) {
            return $this->json(404, ['status' => 404, 'title' => 'Not Found', 'detail' => 'The Genesis administration for Admin2 is not available.']);
        }

        if (!$standalone->allows($user)) {
            return $this->json(403, ['status' => 403, 'title' => 'Forbidden', 'detail' => 'You are not allowed to use the Genesis administration.']);
        }

        $root = \rtrim((string) $this->grav['base_url_relative'], '/');

        return $this->json(200, ['data' => [
            'action' => $root . $standalone->base() . '/handoff',
            'ticket' => Standalone::issueTicket($user),
            'expires_in' => Access::TICKET_LIFETIME,
            'base' => $root . $standalone->base(),
        ]]);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function json(int $status, array $body): ResponseInterface
    {
        return new Response($status, [
            'Content-Type' => $status >= 400 ? 'application/problem+json' : 'application/json',
            'Cache-Control' => 'no-store',
        ], (string) json_encode($body, JSON_UNESCAPED_SLASHES));
    }
}
