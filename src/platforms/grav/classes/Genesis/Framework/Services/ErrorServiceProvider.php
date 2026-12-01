<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework\Services;

use Grav\Common\Grav;
use Pimple\Container;
use Pimple\ServiceProviderInterface;

/**
 * Class ErrorServiceProvider
 * @package Genesis\Framework\Services
 */
class ErrorServiceProvider implements ServiceProviderInterface
{
    /**
     * Detailed error pages are only allowed for logged-in Grav administrators. Shared code calls
     * this before registering the provider (this class replaces the shared one on Grav).
     *
     * @param Container $container
     * @return bool
     */
    public static function allowed(Container $container): bool
    {
        try {
            return $container['platform']->canViewErrorDetails();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param Container $container
     */
    public function register(Container $container): void
    {
        $grav = Grav::instance();

        $container['errors'] = $grav['errors'];
    }
}
