<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Theme;

use Genesis\Framework\Theme;

require_once __DIR__ . '/PulseAccount.php';

class Genesis_Pulse extends Theme
{
    /**
     * Adds the Grav account of the visitor (`pulse_account`) for the Pulse account, notification and
     * action button particles, when the Login plugin is enabled.
     *
     * @param array $context
     * @return array
     */
    public function getContext(array $context): array
    {
        $context = parent::getContext($context);
        if (PulseAccount::available()) {
            $context['pulse_account'] = new PulseAccount();
        }

        return $context;
    }
}
