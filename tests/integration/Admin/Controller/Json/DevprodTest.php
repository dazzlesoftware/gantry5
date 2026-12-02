<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Component\Event\Event;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The development / production switch of the administration (POST devprod): fires
 * "admin.global.save" with the new mode (the platforms save it) and returns the message.
 */
final class DevprodTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    public function testSwitchingTheModeFiresTheSaveEvent(): void
    {
        $this->bootTheme();
        $saved = [];
        $this->genesis['events']->addListener('admin.global.save', static function (Event $event) use (&$saved): void {
            $saved[] = $event->data;
        });

        $json = $this->adminJson('POST', 'devprod', ['mode' => '1']);
        self::assertSame(['code' => 200, 'success' => true, 'mode' => 1, 'title' => 'Production', 'html' => 'Production mode enabled'], $json);

        $json = $this->adminJson('POST', 'devprod', ['mode' => '0']);
        self::assertSame(['code' => 200, 'success' => true, 'mode' => 0, 'title' => 'Development', 'html' => 'Development mode enabled'], $json);

        self::assertSame([['production' => 1], ['production' => 0]], $saved);
    }
}
