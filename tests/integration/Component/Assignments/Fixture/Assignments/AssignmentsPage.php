<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Assignments\Fixture\Assignments;

use Genesis\Component\Assignments\AssignmentsInterface;

/**
 * A platform assignment type found by its name: AbstractAssignments::$className with the
 * platform "Tests\Integration\Component\Assignments\Fixture" and the type "page".
 */
final class AssignmentsPage implements AssignmentsInterface
{
    public function getRules(): array
    {
        return ['mainmenu' => ['about' => 2]];
    }

    public function listRules(?string $configuration): array
    {
        return [['label' => 'Main Menu', 'items' => [['name' => 'about', 'label' => "About ({$configuration})"]]]];
    }
}
