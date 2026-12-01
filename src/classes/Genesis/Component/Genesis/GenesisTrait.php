<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Genesis;

use Genesis\Framework\Genesis;

/**
 * Trait GenesisTrait
 * @package Genesis\Component\Genesis
 */
trait GenesisTrait
{
    /**
     * Get global Genesis instance.
     *
     * Not cached here: Genesis::restart() replaces the instance (the theme installer and the
     * Joomla system plugin restart Genesis to switch themes), and a cached copy kept serving
     * the previous theme's container. Genesis::instance() is a static property read.
     *
     * @return Genesis
     */
    public static function Genesis(): Genesis
    {
        return Genesis::instance();
    }
}
