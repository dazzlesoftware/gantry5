<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\System;

use Genesis\Component\System\Messages;
use PHPUnit\Framework\TestCase;

final class MessagesTest extends TestCase
{
    public function testMessages(): void
    {
        $messages = (new Messages())->add('Saved', 'success')->add('Check the layout');

        self::assertSame(
            [['type' => 'success', 'message' => 'Saved'], ['type' => 'warning', 'message' => 'Check the layout']],
            $messages->get()
        );
        self::assertSame([], $messages->clean()->get());
    }
}
