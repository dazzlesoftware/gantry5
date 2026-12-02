<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Event;

use Genesis\Component\Event\Event;
use PHPUnit\Framework\TestCase;

/**
 * Event: Symfony event with array access to its data.
 */
final class EventBranchesTest extends TestCase
{
    public function testArrayAccess(): void
    {
        $event = new Event(['theme' => 'test']);
        $event[] = 'appended';
        $event['outline'] = 'default';

        self::assertTrue(isset($event['theme']));
        self::assertFalse(isset($event['missing']));
        self::assertSame('default', $event['outline']);
        self::assertNull($event['missing']);
        self::assertSame(['theme' => 'test', 0 => 'appended', 'outline' => 'default'], $event->toArray());

        unset($event['theme'], $event[0]);
        self::assertSame(['outline' => 'default'], $event->toArray());
        self::assertFalse($event->isPropagationStopped());
    }
}
