<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

defined('ABSPATH') or die;

/**
 * The visitor's account for the Pulse account particles (WordPress).
 *
 * Read-only: it only describes the current user and builds WordPress' own sign-in, registration,
 * profile and sign-out URLs (the sign-out URL carries WordPress' nonce). It is exposed to Twig as
 * `pulse_account` by includes/theme.php, with the same methods on every platform.
 */
final class PulseAccount
{
    private function user(): \WP_User
    {
        return wp_get_current_user();
    }

    public function guest(): bool
    {
        return !is_user_logged_in();
    }

    public function name(): string
    {
        return (string) $this->user()->display_name;
    }

    public function username(): string
    {
        return (string) $this->user()->user_login;
    }

    /** The current page, where sign-in returns to (wp-login.php checks the redirect). */
    private function currentUrl(): string
    {
        // The origin of the site's own URL (not the Host header), the path of the request.
        $home = (array) wp_parse_url(home_url());
        $origin = ($home['scheme'] ?? 'http') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
        $uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '/';

        return esc_url_raw($origin . $uri);
    }

    public function loginUrl(): string
    {
        return wp_login_url($this->currentUrl());
    }

    /** Null when Settings > General > Membership ("Anyone can register") is off. */
    public function registerUrl(): ?string
    {
        return get_option('users_can_register') ? wp_registration_url() : null;
    }

    /** The author page of the user when it has posts (WordPress shows none otherwise), else the profile screen. */
    public function profileUrl(): string
    {
        $id = (int) $this->user()->ID;

        return $id && count_user_posts($id) > 0 ? get_author_posts_url($id) : $this->editProfileUrl();
    }

    public function editProfileUrl(): string
    {
        return get_edit_profile_url((int) $this->user()->ID);
    }

    /**
     * Sign-out link with WordPress' nonce; returns to the home page (the current page may need the account).
     * wp_logout_url() returns HTML (`&amp;`, wp_nonce_url()); the particles escape their attributes themselves.
     */
    public function logoutUrl(): string
    {
        return html_entity_decode(wp_logout_url(home_url('/')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
