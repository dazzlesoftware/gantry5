<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Theme\Pulse;

use Genesis\phpBB\Runtime;

/**
 * The visitor's account for the Pulse account particles (phpBB).
 *
 * Read-only: it only describes the current user and builds the URLs of phpBB's user control panel
 * (sign-in, registration when the board allows it, profile, profile settings) and its sign-out link
 * with the session id phpBB checks. includes/theme.php exposes it to Twig as `pulse_account`.
 */
final class PulseAccount
{
    /** @return array<string, mixed> */
    private function data(): array
    {
        return (array) (Runtime::service('user')->data ?? []);
    }

    public function guest(): bool
    {
        return empty($this->data()['is_registered']);
    }

    public function name(): string
    {
        return (string) ($this->data()['username'] ?? '');
    }

    public function username(): string
    {
        return $this->name();
    }

    /**
     * A board URL with phpBB's session id when the visitor has no session cookie (append_sid()). Plain `&`
     * separators: the particles escape their attributes, so `&amp;` would be escaped twice (and the sign-out link
     * would lose its sid).
     */
    private function url(string $script, string $params, bool $sid = false): string
    {
        $file = Runtime::webRoot() . '/' . $script . '.' . Runtime::phpExt();

        return $sid
            ? append_sid($file, $params, false, (string) Runtime::service('user')->session_id)
            : append_sid($file, $params, false);
    }

    public function loginUrl(): string
    {
        return $this->url('ucp', 'mode=login');
    }

    /** Null when ACP > User registration settings > Account activation is "Disable registration". */
    public function registerUrl(): ?string
    {
        $config = Runtime::service('config');

        return (int) $config['require_activation'] === USER_ACTIVATION_DISABLE ? null : $this->url('ucp', 'mode=register');
    }

    public function profileUrl(): string
    {
        return $this->url('memberlist', 'mode=viewprofile&u=' . (int) ($this->data()['user_id'] ?? 0));
    }

    public function editProfileUrl(): string
    {
        return $this->url('ucp', 'i=ucp_profile&mode=profile_info');
    }

    /** Sign-out with the session id phpBB checks (as prosilver's own link). */
    public function logoutUrl(): string
    {
        return $this->url('ucp', 'mode=logout', true);
    }
}
