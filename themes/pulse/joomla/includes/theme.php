<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

class_exists('\\Genesis\\Framework\\Genesis') or die;

use Genesis\Framework\Theme;

require_once __DIR__ . '/PulseAccount.php';

/**
 * Define the template.
 */
class GenesisTheme extends Theme
{
    /**
     * Adds the Joomla account of the visitor (`pulse_account`) for the Pulse account,
     * notification and action button particles.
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

// Initialize theme stream.
/** @var \Genesis\Framework\Platform $platform */
$platform = $genesis['platform'];
$platform->set(
    'streams.genesis-theme.prefixes',
    ['' => [
        "genesis-themes://{$genesis['theme.name']}/custom",
        "genesis-themes://{$genesis['theme.name']}",
        "genesis-themes://{$genesis['theme.name']}/common"
    ]]
);

// Define Genesis services.
$genesis['theme'] = static function ($c)  {
    return new GenesisTheme($c['theme.path'], $c['theme.name']);
};
