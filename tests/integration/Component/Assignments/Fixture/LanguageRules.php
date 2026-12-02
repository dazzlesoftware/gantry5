<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Assignments\Fixture;

use Genesis\Component\Assignments\AssignmentsInterface;

/**
 * An assignment type given by its class name (AbstractAssignments::types() class => type).
 */
final class LanguageRules implements AssignmentsInterface
{
    public function getRules(): array
    {
        return ['languages' => ['en-GB' => 1]];
    }

    public function listRules(?string $configuration): array
    {
        return [['label' => 'Languages', 'items' => [['name' => 'en-GB', 'label' => 'English']]]];
    }
}
