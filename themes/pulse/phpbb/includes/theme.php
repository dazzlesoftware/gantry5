<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Theme\Pulse;

use Genesis\Framework\Theme;

class_exists('\Genesis\Framework\Genesis') or die;

require_once __DIR__ . '/PulseAccount.php';

/**
 * Pulse for phpBB: the theme class (loaded by Genesis\phpBB\Runtime::registerTheme()).
 */
class PulseTheme extends Theme
{
    /**
     * Adds the phpBB account of the visitor (`pulse_account`) for the Pulse account, notification and
     * action button particles.
     *
     * @param array $context
     * @return array
     */
    public function getContext(array $context): array
    {
        $context = parent::getContext($context);
        $context['pulse_account'] = new PulseAccount();

        return $context;
    }
}

/** @var \Genesis\Framework\Genesis $genesis */
$genesis['theme'] = static function ($c): Theme {
    return new PulseTheme($c['theme.path'], $c['theme.name']);
};
