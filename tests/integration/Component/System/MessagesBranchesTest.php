<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\System;

use Genesis\Component\System\Messages;
use PHPUnit\Framework\TestCase;

/**
 * System messages (shown by the platforms): added with a type, listed and cleaned.
 */
final class MessagesBranchesTest extends TestCase
{
    public function testMessages(): void
    {
        $messages = (new Messages())->add('Saved', 'success')->add('Careful');

        self::assertSame([
            ['type' => 'success', 'message' => 'Saved'],
            ['type' => 'warning', 'message' => 'Careful'],
        ], $messages->get());
        self::assertSame([], $messages->clean()->get());
    }
}
