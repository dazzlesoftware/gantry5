<?php

declare(strict_types=1);
/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Assignments\AbstractAssignments;

/**
 * Class Assignments
 * @package Genesis\Framework
 */
class Assignments extends AbstractAssignments
{
    /**
     * @return array
     */
    public function types(): array
    {
        // Platforms have their own assignments (src/platforms/<platform>/classes/Genesis/Framework);
        // this fallback has no assignment types and must not call platform functions.
        return [];
    }

    /**
     * Get assignments page
     *
     * @return array
     */
    public function page(): array
    {
        return [];
    }
}
