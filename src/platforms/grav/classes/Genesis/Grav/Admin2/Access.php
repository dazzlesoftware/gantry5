<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Grav\Admin2;

/**
 * Rules of the Genesis administration on Grav 2 with Admin2 (no Grav classes needed, so they can be tested alone).
 *
 * Admin2 is a single page application talking to the API plugin with JSON Web Tokens; it cannot host the
 * server rendered Genesis administration. Genesis therefore serves its administration itself, as a standalone
 * page under the Admin2 route ({admin2 route}/genesis, the same address as with the classic Admin on Grav 1.7),
 * and Admin2 links to it (sidebar item + plugin page). The plugin page turns the Admin2 sign-in into a Genesis
 * administration session through a short-lived, single-use, signed ticket (see Standalone).
 *
 * Permissions are the ones of Grav 1.7 (the classic Admin's admin.* actions) plus their Admin2 equivalents.
 * Admin2 accounts have api.* permissions (bin/plugin login new-user --admin-type api), and the API plugin
 * treats api.super as a super user.
 */
final class Access
{
    /** Signing in to the administration (Grav 1.7: admin.login). */
    public const LOGIN = ['admin.login', 'admin.super', 'api.login', 'api.access', 'api.super'];

    /** Using the Genesis administration (Grav 1.7: the Genesis admin menu item and page access). */
    public const GENESIS = ['admin.genesis', 'admin.themes', 'admin.super', 'api.super'];

    /**
     * Admin2 equivalents of the classic Admin permissions that Genesis checks (Platform::authorize()).
     * The API plugin itself saves plugin settings with api.config.write.
     */
    public const EQUIVALENTS = [
        'admin.plugins' => ['api.config.write', 'api.super'],
        'admin.super' => ['api.super'],
        'admin.login' => ['api.login', 'api.access', 'api.super'],
    ];

    /** Seconds a handoff ticket is valid. */
    public const TICKET_LIFETIME = 60;

    /** Default idle timeout of a Genesis administration session (seconds), as the classic Admin's session. */
    public const SESSION_TIMEOUT = 1800;

    /**
     * True when the user may use the Genesis administration.
     *
     * @param callable(string): mixed $authorize The user's authorize() (anything but true is a refusal).
     */
    public static function canUseGenesis(callable $authorize): bool
    {
        return self::any($authorize, self::LOGIN) && self::any($authorize, self::GENESIS);
    }

    /**
     * Checks a classic Admin permission, also accepting its Admin2 equivalents.
     *
     * @param callable(string): mixed $authorize
     */
    public static function authorize(callable $authorize, string $permission): bool
    {
        return self::any($authorize, array_merge([$permission], self::EQUIVALENTS[$permission] ?? []));
    }

    /**
     * @param callable(string): mixed $authorize
     * @param string[] $permissions
     */
    public static function any(callable $authorize, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($authorize($permission) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalised base route: '/admin' for 'admin', '/admin/', '/admin//'; null for an empty or root route.
     */
    public static function normalizeRoute(?string $route): ?string
    {
        $route = \trim((string) $route, " \t\n\r\0\x0B/");

        return $route === '' ? null : '/' . $route;
    }

    /**
     * The part of $route below $base ('' for the base itself), or null when $route is not inside $base.
     * 'configurations/default/layout' for '/admin/genesis/configurations/default/layout' in '/admin/genesis'.
     */
    public static function subRoute(string $route, string $base): ?string
    {
        $route = '/' . \trim($route, '/');
        $base = '/' . \trim($base, '/');
        if ($route === $base) {
            return '';
        }
        if ($base === '/' || !\str_starts_with($route, $base . '/')) {
            return null;
        }

        return \trim(\substr($route, strlen($base)), '/');
    }

    /**
     * A local address inside the Genesis administration to go to after the handoff; $base when $target is
     * anything else (another site, another part of the site, a scheme, backslashes, control characters).
     */
    public static function safeReturn(?string $target, string $base): string
    {
        $target = (string) $target;
        if ($target === '' || \preg_match('/[\x00-\x1F\x7F\\\\]/', $target) || !\str_starts_with($target, '/') || \str_starts_with($target, '//')) {
            return $base;
        }

        $path = (string) strtok($target, '?#');
        if (\str_contains($path, '/../') || \str_ends_with($path, '/..') || \str_contains($path, '/./')) {
            return $base;
        }
        // Grav adds the page extension (.json) to AJAX routes; the handoff only leads to HTML pages.
        $path = \preg_replace('/\.json$/', '', $path) ?? $path;

        return self::subRoute($path, $base) === null ? $base : $target;
    }

    /**
     * Signed handoff ticket: base64url(JSON payload) "." base64url(HMAC-SHA256).
     *
     * @param array{u: string, c: int, n: string, e: int} $payload user name, account creation time, nonce, expiry
     */
    public static function signTicket(array $payload, string $secret): string
    {
        if ($secret === '') {
            throw new \InvalidArgumentException('A secret is required to sign a ticket');
        }

        $data = self::base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));

        return $data . '.' . self::base64UrlEncode(hash_hmac('sha256', $data, $secret, true));
    }

    /**
     * The payload of a valid, unexpired ticket, or null.
     *
     * @return array{u: string, c: int, n: string, e: int}|null
     */
    public static function readTicket(string $ticket, string $secret, int $now): ?array
    {
        if ($secret === '' || strlen($ticket) > 2048 || substr_count($ticket, '.') !== 1) {
            return null;
        }

        [$data, $signature] = explode('.', $ticket);
        $expected = self::base64UrlEncode(hash_hmac('sha256', $data, $secret, true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $json = self::base64UrlDecode($data);
        $payload = $json !== null ? json_decode($json, true) : null;
        if (!is_array($payload)
            || !isset($payload['u'], $payload['c'], $payload['n'], $payload['e'])
            || !is_string($payload['u']) || $payload['u'] === ''
            || !is_int($payload['c']) || !is_int($payload['e'])
            || !is_string($payload['n']) || !\preg_match('/^[a-f0-9]{32}$/', $payload['n'])
        ) {
            return null;
        }

        // Expired, or issued for longer than a ticket may live (clock skew of a few seconds tolerated).
        if ($payload['e'] < $now || $payload['e'] > $now + self::TICKET_LIFETIME + 5) {
            return null;
        }

        return ['u' => $payload['u'], 'c' => $payload['c'], 'n' => $payload['n'], 'e' => $payload['e']];
    }

    /**
     * True while a Genesis administration session is valid.
     *
     * @param array<string, mixed> $session  What Standalone stores: username, created, valid_after, last
     * @param array{exists: bool, enabled: bool, created: int, valid_after: int} $account The account, read now
     */
    public static function sessionIsValid(array $session, array $account, int $now, int $timeout): bool
    {
        if (empty($session['username']) || !$account['exists'] || !$account['enabled']) {
            return false;
        }

        // The account was deleted and its name given to another account since the session started.
        if ($account['created'] > 0 && $account['created'] !== (int) ($session['created'] ?? 0)) {
            return false;
        }

        // The password changed (Grav signs out sessions and tokens issued before api_tokens_valid_after).
        if ($account['valid_after'] > 0 && (int) ($session['started'] ?? 0) < $account['valid_after']) {
            return false;
        }

        return $timeout <= 0 || (int) ($session['last'] ?? 0) + $timeout >= $now;
    }

    /**
     * The colour mode of the Genesis administration: Admin2's appearance setting of the user ('light', 'dark',
     * or 'system' to follow the operating system's).
     *
     * Admin2 keeps the appearance ("colorMode": '' for the operating system's, 'light' or 'dark') with its other
     * preferences on the server, through the API plugin (Grav\Plugin\Api\Services\PreferencesResolver): a site
     * default (user/config/admin-next.yaml, ui.defaults) and the user's override (account file,
     * admin_next.preferences, saved by Admin2 when the user changes it). As Admin2's resolution: the user's value,
     * unless it is missing or null, then the site's, then the operating system's. A value that is none of these
     * (a hand-edited file) counts as missing.
     */
    public static function colorMode(mixed $site, mixed $user): string
    {
        foreach ([$user, $site] as $value) {
            if ($value === 'light' || $value === 'dark') {
                return $value;
            }
            if ($value === '') {
                return 'system';
            }
        }

        return 'system';
    }

    private static function base64UrlEncode(string $value): string
    {
        return \rtrim(\strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        if (!\preg_match('/^[A-Za-z0-9_-]*$/', $value)) {
            return null;
        }
        $decoded = base64_decode(\strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    }
}
