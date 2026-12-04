<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;

/**
 * The visitor's account for the Pulse account particles (Joomla only).
 *
 * Read-only: it only describes the current user and builds com_users URLs with Joomla's own
 * router, tokens and registration setting. It is exposed to Twig as `pulse_account` by
 * includes/theme.php; other platforms simply do not define it and the particles fall back to
 * their guest output.
 */
final class PulseAccount
{
    private ?object $user = null;

    private function user(): object
    {
        if ($this->user === null) {
            $this->user = Factory::getApplication()->getIdentity() ?? new User();
        }

        return $this->user;
    }

    public function guest(): bool
    {
        return (bool) ($this->user()->guest ?? true) || !(int) ($this->user()->id ?? 0);
    }

    public function name(): string
    {
        return (string) ($this->user()->name ?? '');
    }

    public function username(): string
    {
        return (string) ($this->user()->username ?? '');
    }

    /** Return URL for sign-in and sign-out: the current page (base64, as com_users expects). */
    private function returnParam(): string
    {
        return base64_encode(Uri::getInstance()->toString());
    }

    public function loginUrl(): string
    {
        return Route::_('index.php?option=com_users&view=login&return=' . urlencode($this->returnParam()), false);
    }

    /** Null when Users > Options > Allow User Registration is off. */
    public function registerUrl(): ?string
    {
        if (!(int) ComponentHelper::getParams('com_users')->get('allowUserRegistration', 0)) {
            return null;
        }

        return Route::_('index.php?option=com_users&view=registration', false);
    }

    public function resetUrl(): string
    {
        return Route::_('index.php?option=com_users&view=reset', false);
    }

    public function remindUrl(): string
    {
        return Route::_('index.php?option=com_users&view=remind', false);
    }

    public function profileUrl(): string
    {
        return Route::_('index.php?option=com_users&view=profile', false);
    }

    public function editProfileUrl(): string
    {
        return Route::_('index.php?option=com_users&view=profile&layout=edit', false);
    }

    /**
     * Sign-out link: com_users checks the form token of the request. Returns to the home page: the
     * current page may need the account (a profile, for example) and would only show the login form.
     */
    public function logoutUrl(): string
    {
        return Route::_('index.php?option=com_users&task=user.logout&' . Session::getFormToken() . '=1&return=' . urlencode(base64_encode(Uri::root())), false);
    }
}
