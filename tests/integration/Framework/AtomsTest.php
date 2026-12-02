<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Framework\Atoms;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Atoms of an outline (Genesis\Framework\Atoms) outside of the administration.
 */
final class AtomsTest extends IntegrationTestCase
{
    /**
     * Without the administration's blueprints there is no inheritance form; atoms without
     * an id get a generated "<type>-<number>" id.
     */
    public function testNoInheritanceFormOutsideTheAdministration(): void
    {
        $this->bootTheme();
        $atoms = new Atoms([['type' => 'analytics', 'title' => 'Analytics', 'attributes' => ['enabled' => '1']]], 'test');

        self::assertNull($atoms->getInheritanceBlueprint('analytics'));
        self::assertNull($atoms->getInheritanceBlueprint('analytics', 'analytics-1', true));

        $id = $atoms->update()->type('analytics')[0]['id'] ?? '';
        self::assertMatchesRegularExpression('/^analytics-\d{4}$/', $id);
        self::assertSame('Analytics', $atoms->id($id)['title'], 'The generated id is registered.');
    }
}
