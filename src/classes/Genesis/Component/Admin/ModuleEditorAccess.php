<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Admin;

/**
 * Allow-list for restricted admin access: users who may only manage modules (Joomla com_modules)
 * open the Genesis admin from the particle module editor, which needs a few JSON views only.
 * Everything else (configurations, layouts, menus, themes, HTML pages returned as JSON) is refused.
 *
 * Ported from the Gantry 5.6.6 security fixes.
 *
 * @package Genesis\Component\Admin
 */
class ModuleEditorAccess
{
    /** @var string[] First path segment of the views the particle module editor uses. */
    protected static array $views = ['particle', 'fontpicker', 'icons', 'filepicker'];

    /**
     * Whether a restricted (module manager) request may reach the admin router.
     *
     * @param string $view   Requested admin path (Joomla "view" parameter).
     * @param string $format Response format: only "json".
     * @param string $method HTTP method the admin router uses (Request::getMethod(): METHOD field and
     *                       X-HTTP-METHOD-OVERRIDE header included).
     * @return bool
     */
    public static function isAllowed(string $view, string $format, string $method): bool
    {
        if (\strtolower($format) !== 'json') {
            return false;
        }

        if (\str_contains($view, '\\') || \str_contains($view, "\0")) {
            return false;
        }

        $segments = preg_split('#/#', $view, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($segments) || !$segments) {
            return false;
        }

        foreach ($segments as $segment) {
            if (\str_contains($segment, '..') || \str_contains(rawurldecode($segment), '..')) {
                return false;
            }
        }

        $method = \strtoupper($method);
        $first = $segments[0];

        if (!\in_array($first, static::$views, true)) {
            return false;
        }

        if ($first === 'particle') {
            if ($method === 'GET') {
                return true;
            }

            // particle/<type> (render) and particle/<type>/validate.
            $count = count($segments);

            return $method === 'POST' && ($count === 2 || ($count === 3 && $segments[2] === 'validate'));
        }

        // fontpicker, icons, filepicker: no DELETE, PUT or PATCH (the controllers check their own permissions).
        return $method === 'GET' || $method === 'POST';
    }
}
