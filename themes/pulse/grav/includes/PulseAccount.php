<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Theme;

use Grav\Common\Grav;
use Grav\Common\Uri;

/**
 * The visitor's account for the Pulse account particles (Grav, with the Login plugin).
 *
 * Read-only: it only describes the current user and builds the routes of the Login plugin (sign-in,
 * registration when the plugin allows it, profile) and its sign-out task with the plugin's nonce.
 * includes/theme.php exposes it to Twig as `pulse_account` only when the Login plugin is enabled;
 * without it the particles show the links entered in their settings.
 */
final class PulseAccount
{
    public static function available(): bool
    {
        return (bool) Grav::instance()['config']->get('plugins.login.enabled', false);
    }

    private function user(): ?object
    {
        $grav = Grav::instance();

        return isset($grav['user']) ? $grav['user'] : null;
    }

    public function guest(): bool
    {
        $user = $this->user();

        return !$user || !$user->authenticated;
    }

    public function name(): string
    {
        $user = $this->user();

        return $user ? (string) ($user->fullname ?: $user->username) : '';
    }

    public function username(): string
    {
        $user = $this->user();

        return $user ? (string) $user->username : '';
    }

    private function route(string $key, string $default): string
    {
        $grav = Grav::instance();

        return rtrim((string) $grav['base_url_relative'], '/') . '/' . ltrim((string) $grav['config']->get("plugins.login.{$key}", $default), '/');
    }

    public function loginUrl(): string
    {
        return $this->route('route', '/login');
    }

    /** Null when the Login plugin's user registration is off. */
    public function registerUrl(): ?string
    {
        return Grav::instance()['config']->get('plugins.login.user_registration.enabled', false)
            ? $this->route('route_register', '/register')
            : null;
    }

    public function profileUrl(): string
    {
        return $this->route('route_profile', '/user_profile');
    }

    public function editProfileUrl(): string
    {
        return $this->profileUrl();
    }

    /** The Login plugin's logout task, with its nonce (as its own login-status template builds it). */
    public function logoutUrl(): string
    {
        $separator = (string) Grav::instance()['config']->get('system.param_sep', ':');

        return Uri::addNonce($this->loginUrl() . '/task' . $separator . 'login.logout', 'logout-form', 'logout-nonce');
    }
}
