<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Event;

use Genesis\Component\Event\Event;
use PHPUnit\Framework\TestCase;

final class EventTest extends TestCase
{
    public function testItemsAsArray(): void
    {
        $event = new Event(['theme' => 'test']);
        $event[] = 'first';
        $event['outline'] = 'default';

        self::assertTrue(isset($event['theme']));
        self::assertSame('test', $event['theme']);
        self::assertNull($event['missing']);
        self::assertSame(['theme' => 'test', 0 => 'first', 'outline' => 'default'], $event->toArray());

        unset($event['theme']);
        self::assertFalse(isset($event['theme']));
        self::assertSame([0 => 'first', 'outline' => 'default'], $event->toArray());
    }

    public function testListenersCanStopTheEvent(): void
    {
        $event = new Event();
        self::assertFalse($event->isPropagationStopped());

        $event->stopPropagation();
        self::assertTrue($event->isPropagationStopped());
    }
}
