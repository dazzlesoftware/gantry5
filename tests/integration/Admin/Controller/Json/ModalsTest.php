<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Admin\Controller\Json\Devprod;
use Genesis\Admin\Events\Event;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * Small JSON endpoints of the administration: the unsaved changes and delete confirmation
 * modals (Json\Unsaved, Json\Confirmdeletion) and the development / production switch
 * (Json\Devprod, POST devprod), which fires admin.global.save for the platform to store.
 */
final class ModalsTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
    }

    public function testTheUnsavedChangesModal(): void
    {
        $json = $this->adminJson('GET', 'unsaved');

        self::assertTrue($json['success']);
        self::assertStringContainsString('data-g-unsaved-save', $json['html']);
        self::assertStringContainsString('data-g-unsaved-discard', $json['html']);
        self::assertStringContainsString('data-g-unsaved-stay', $json['html']);
    }

    public function testTheDeleteConfirmationModal(): void
    {
        $json = $this->adminJson('GET', 'confirmdeletion');
        self::assertStringContainsString('data-g-delete-confirm', $json['html']);
        self::assertStringContainsString('Delete Outline', $json['html'], 'Outlines by default.');

        $json = $this->adminJson('GET', 'confirmdeletion', [], ['page_type' => 'POSITION']);
        self::assertStringContainsString('Delete Position', $json['html']);
        self::assertStringContainsString('Are you sure you want to delete this Position?', $json['html']);
        self::assertStringNotContainsString('Outline', $json['html']);
    }

    /**
     * @return array<string, array{mixed, int, string, string}>
     */
    public static function modes(): array
    {
        return [
            'production' => ['1', 1, 'Production', 'Production mode enabled'],
            'development' => ['0', 0, 'Development', 'Development mode enabled'],
            'missing' => [null, 0, 'Development', 'Development mode enabled'],
        ];
    }

    /**
     * @dataProvider modes
     */
    public function testTheDevelopmentProductionSwitch(?string $mode, int $production, string $title, string $html): void
    {
        $events = [];
        $this->genesis['events']->addListener('admin.global.save', static function (Event $event) use (&$events) {
            $events[] = $event;
        });

        $json = $this->adminJson('POST', 'devprod', $mode === null ? [] : ['mode' => $mode]);

        self::assertSame(['code' => 200, 'success' => true, 'mode' => $production, 'title' => $title, 'html' => $html], $json);
        self::assertCount(1, $events);
        self::assertSame(['production' => $production], $events[0]->data);
        self::assertInstanceOf(Devprod::class, $events[0]->controller);
        self::assertSame($this->genesis, $events[0]->genesis);
    }

    public function testTheSwitchOnlyAcceptsPost(): void
    {
        $this->assertAdminError(404, 'GET', 'devprod', [], 'json');
    }
}
