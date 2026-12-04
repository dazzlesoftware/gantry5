<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Grav\Admin2;

use Grav\Common\Config\Config;
use Grav\Common\Filesystem\Folder;
use Grav\Common\Grav;
use Grav\Common\Security;
use Grav\Common\Uri;
use Grav\Common\User\Interfaces\UserInterface;
use Grav\Common\Utils;

/**
 * The Genesis administration on Grav 2 with Admin2: a standalone page at {admin2 route}/genesis.
 *
 * Who may use it (Access::canUseGenesis()):
 *  - a Genesis administration session, opened by a handoff ticket from Admin2 (see below), or
 *  - the user signed in to the site (Login plugin) when that user has the administration permissions.
 *
 * Handoff: the Genesis page in Admin2 (admin-next/pages/genesis.js) asks the API for a ticket
 * (POST /api/v1/genesis/handoff, authenticated by Admin2's token, see HandoffController), then posts the ticket
 * to {admin2 route}/genesis/handoff. The ticket is signed with the site's secret, names the account, is valid for
 * 60 seconds and can be used once. The session it opens holds only the account name (the session's site user is
 * not changed, so signing in to Genesis does not sign in to the site); every request reads the account again and
 * checks its state and permissions, like the API's own session authenticator.
 */
class Standalone
{
    /** Session key of the Genesis administration session. */
    public const SESSION_KEY = 'genesis_admin2';

    protected Grav $grav;
    /** Route of Admin2, '/admin'. */
    protected string $adminRoute;
    /** Route of the Genesis administration, '/admin/genesis'. */
    protected string $base;
    protected ?UserInterface $user = null;
    protected bool $resolved = false;

    public function __construct(Grav $grav, string $adminRoute)
    {
        $this->grav = $grav;
        $this->adminRoute = $adminRoute;
        $this->base = \rtrim($adminRoute, '/') . '/genesis';
    }

    /**
     * The standalone administration for this request, when Admin2 runs and the classic Admin does not.
     */
    public static function detect(Grav $grav): ?self
    {
        /** @var Config $config */
        $config = $grav['config'];
        if (!$config->get('plugins.admin2.enabled') || $config->get('plugins.admin.enabled')) {
            return null;
        }

        $route = Access::normalizeRoute($config->get('plugins.admin2.route'));

        return $route ? new self($grav, $route) : null;
    }

    /** Route of the Genesis administration ('/admin/genesis'). */
    public function base(): string
    {
        return $this->base;
    }

    /** Route of Admin2 ('/admin'). */
    public function adminRoute(): string
    {
        return $this->adminRoute;
    }

    /** Route of the Genesis page inside Admin2, which opens the administration. */
    public function admin2PageRoute(): string
    {
        return $this->adminRoute . '/plugin/genesis';
    }

    /** Route of the Genesis plugin settings inside Admin2. */
    public function settingsRoute(): string
    {
        return $this->adminRoute . '/plugins/genesis';
    }

    /**
     * The route of the current request inside the Genesis administration ('' for its root,
     * 'configurations/default/layout', ...), or null when the request is elsewhere.
     */
    public function currentSubRoute(): ?string
    {
        /** @var Uri $uri */
        $uri = $this->grav['uri'];

        return Access::subRoute((string) $uri->route(), $this->base);
    }

    /**
     * The user of the Genesis administration in this request, null when nobody may use it.
     * The account is marked authenticated and authorized for this request only (not saved in the session).
     */
    public function user(): ?UserInterface
    {
        if ($this->resolved) {
            return $this->user;
        }
        $this->resolved = true;

        $session = $this->sessionData();
        if ($session !== null) {
            $user = $this->loadAccount((string) $session['username']);
            $account = $this->describe($user);
            if ($user && Access::sessionIsValid($session, $account, time(), $this->timeout()) && $this->allows($user)) {
                $session['last'] = time();
                $this->grav['session']->{self::SESSION_KEY} = $session;

                return $this->user = $user;
            }

            $this->signOut();
        }

        // Signed in to the site (Login plugin) with the administration permissions.
        $user = $this->grav['user'] ?? null;
        if ($user instanceof UserInterface && $user->authenticated && $this->allows($user)) {
            return $this->user = $user;
        }

        return null;
    }

    /**
     * Admin2's appearance for the user: 'light', 'dark' or 'system' (the operating system's). See Access::colorMode().
     *
     * Read on the server, from the preferences Admin2 saves through the API plugin, so the page is rendered in the
     * right mode (no flash of the other one). Without the API plugin's resolver (or when it fails), Admin2's own
     * default: the operating system's.
     */
    public function colorMode(): string
    {
        $resolverClass = '\Grav\Plugin\Api\Services\PreferencesResolver';
        $user = $this->user();
        if ($user === null || !\class_exists($resolverClass)) {
            return Access::colorMode(null, null);
        }

        try {
            /** @var object $resolver */
            $resolver = new $resolverClass($this->grav);
            $site = method_exists($resolver, 'sitePreferences') ? $resolver->sitePreferences() : [];
            $own = method_exists($resolver, 'userPreferences') ? $resolver->userPreferences($user) : [];
        } catch (\Throwable $e) {
            return Access::colorMode(null, null);
        }

        return Access::colorMode(
            is_array($site) ? ($site['colorMode'] ?? null) : null,
            is_array($own) ? ($own['colorMode'] ?? null) : null
        );
    }

    /** True when the user may use the Genesis administration. */
    public function allows(UserInterface $user): bool
    {
        return Access::canUseGenesis(static fn (string $permission) => $user->authorize($permission));
    }

    /**
     * Opens a Genesis administration session from a handoff ticket. Returns false for an invalid,
     * expired or already used ticket, or when the account may not use the administration.
     */
    public function signIn(string $ticket): bool
    {
        $payload = Access::readTicket($ticket, static::secret(), time());
        if ($payload === null || !$this->useNonce($payload['n'], $payload['e'])) {
            return false;
        }

        $user = $this->loadAccount($payload['u']);
        $account = $this->describe($user);
        if (!$user || !$account['exists'] || !$account['enabled'] || $account['created'] !== $payload['c'] || !$this->allows($user)) {
            return false;
        }

        $session = $this->grav['session'];
        // New session id: the session gains privileges (session fixation).
        if ($session->isStarted()) {
            $session->regenerateId();
        }
        $now = time();
        $session->{self::SESSION_KEY} = [
            'username' => $user->username,
            'created' => $account['created'],
            'started' => $now,
            'last' => $now,
        ];
        $this->resolved = true;
        $this->user = $user;

        return true;
    }

    /** Ends the Genesis administration session (not the site session). */
    public function signOut(): void
    {
        $session = $this->grav['session'];
        if (isset($session->{self::SESSION_KEY})) {
            unset($session->{self::SESSION_KEY});
        }
        $this->user = null;
    }

    /**
     * A signed, single-use ticket for the account (HandoffController).
     */
    public static function issueTicket(UserInterface $user): string
    {
        $created = (int) $user->get('created', 0);

        return Access::signTicket([
            'u' => (string) $user->username,
            'c' => $created,
            'n' => bin2hex(random_bytes(16)),
            'e' => time() + Access::TICKET_LIFETIME,
        ], static::secret());
    }

    /**
     * Site secret for the tickets: derived from Grav's nonce key (user/config/security-private.php),
     * never the key itself.
     */
    public static function secret(): string
    {
        return hash_hmac('sha256', 'genesis-admin2-handoff', Security::getNonceKey());
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function sessionData(): ?array
    {
        $session = $this->grav['session'] ?? null;
        if (!$session || !isset($session->{self::SESSION_KEY})) {
            return null;
        }
        $data = $session->{self::SESSION_KEY};

        return is_array($data) && !empty($data['username']) ? $data : null;
    }

    protected function timeout(): int
    {
        /** @var Config $config */
        $config = $this->grav['config'];

        return (int) $config->get('plugins.genesis.admin2.session_timeout', Access::SESSION_TIMEOUT);
    }

    protected function loadAccount(string $username): ?UserInterface
    {
        if ($username === '' || !\preg_match('/^[\w.@+-]+$/u', $username)) {
            return null;
        }

        try {
            $user = $this->grav['accounts']->load($username);
        } catch (\Throwable $e) {
            return null;
        }
        if (!$user instanceof UserInterface || !$user->exists()) {
            return null;
        }

        // This request only: authorize() requires a signed in (and 2FA authorized) user.
        $user->authenticated = true;
        $user->authorized = true;

        return $user;
    }

    /**
     * @return array{exists: bool, enabled: bool, created: int, valid_after: int}
     */
    protected function describe(?UserInterface $user): array
    {
        return [
            'exists' => $user !== null && $user->exists(),
            'enabled' => $user !== null && $user->get('state', 'enabled') === 'enabled',
            'created' => $user ? (int) $user->get('created', 0) : 0,
            'valid_after' => $user ? (int) $user->get('api_tokens_valid_after', 0) : 0,
        ];
    }

    /**
     * Marks the ticket nonce used. False when it was used before.
     */
    protected function useNonce(string $nonce, int $expires): bool
    {
        $folder = $this->grav['locator']->findResource('cache://genesis/admin2-tickets', true, true);
        if (!is_string($folder) || $folder === '') {
            return false;
        }
        if (!is_dir($folder)) {
            Folder::create($folder);
        }

        // Forget tickets that expired long ago.
        foreach (glob($folder . '/*.used') ?: [] as $file) {
            if (@filemtime($file) < time() - 10 * Access::TICKET_LIFETIME) {
                @unlink($file);
            }
        }

        $file = $folder . '/' . $nonce . '.used';
        $handle = @fopen($file, 'x');
        if ($handle === false) {
            return false;
        }
        fwrite($handle, (string) $expires);
        fclose($handle);

        return true;
    }

    /**
     * Route to go to after the handoff ($return when it points inside the administration), relative to the
     * site root like every route given to Grav::redirect().
     */
    public function returnTo(?string $return): string
    {
        $target = Access::safeReturn($return, $this->base);

        // The Genesis administration expects its nonce; add a fresh one.
        $nonce = Utils::getNonce('genesis-admin');
        $target = \preg_replace('/([?&])nonce=[^&#]*&?/', '$1', $target) ?? $target;
        $target = \rtrim($target, '?&');

        return $target . (\str_contains($target, '?') ? '&' : '?') . 'nonce=' . $nonce;
    }
}
