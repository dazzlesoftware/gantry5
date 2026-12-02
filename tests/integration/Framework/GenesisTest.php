<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Component\Config\Config;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Event\Event;
use Genesis\Component\System\Messages;
use Genesis\Framework\Genesis;
use Genesis\Framework\Outlines;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The Genesis container: its services and helpers.
 */
final class GenesisTest extends IntegrationTestCase
{
    public function testDefaultGlobalConfiguration(): void
    {
        // Without the global configuration of the platform (IntegrationTestCase replaces it).
        $genesis = Genesis::restart();

        self::assertSame([
            'debug' => false,
            'production' => true,
            'use_media_folder' => false,
            'asset_timestamps' => true,
            'asset_timestamps_period' => 7,
            'compile_yaml' => true,
            'compile_twig' => true,
            'offline_message' => '',
        ], $genesis['global']->toArray());
        self::assertFalse($genesis->debug());
        self::assertSame($genesis, Genesis::instance());
    }

    public function testServices(): void
    {
        $this->bootTheme();

        self::assertTrue($this->genesis->debug());
        // Not in the administration (no GENESIS_ADMIN_PATH).
        self::assertFalse($this->genesis->admin());
        self::assertInstanceOf(Messages::class, $this->genesis['messages']);
        self::assertInstanceOf(ContentManager::class, $this->genesis['content']);
        self::assertSame('', $this->genesis->siteUrl());

        // Collections are factories: changing one does not change the next.
        $outlines = $this->genesis['outlines'];
        self::assertInstanceOf(Outlines::class, $outlines);
        $outlines['changed'] = 'Changed';
        self::assertArrayNotHasKey('changed', $this->genesis['outlines']->toArray());
        self::assertInstanceOf(Outlines::class, $this->genesis['configurations']);
        self::assertEquals($this->genesis['outlines']->toArray(), $this->genesis['configurations']->toArray());
        self::assertNotSame($this->genesis['configurations'], $this->genesis['configurations']);
    }

    public function testTheConfigurationNeedsAnOutline(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(500);
        $this->expectExceptionMessage('Please set current configuration before using $genesis["config"]');

        $this->genesis['config'];
    }

    public function testLock(): void
    {
        $calls = 0;
        $this->genesis['counter'] = $this->genesis->factory(static function () use (&$calls): int {
            return ++$calls;
        });

        // A factory gives a new value on each call, until it is locked.
        self::assertSame(1, $this->genesis['counter']);
        self::assertSame(2, $this->genesis->lock('counter'));
        self::assertSame(2, $this->genesis['counter']);
        self::assertSame(2, $this->genesis['counter']);

        // A service that is in use cannot be replaced: its value is returned.
        $this->genesis['service'] = static fn (): Config => new Config(['a' => 1]);
        $service = $this->genesis['service'];
        self::assertSame($service, $this->genesis->lock('service'));
    }

    public function testFireEvent(): void
    {
        $this->genesis['events']->addListener('test.event', static function (Event $event): void {
            $event['seen'] = true;
        });

        $event = $this->genesis->fireEvent('test.event', new Event(['given' => 1]));
        self::assertSame(['given' => 1, 'seen' => true], $event->toArray());
        self::assertSame(['seen' => true], $this->genesis->fireEvent('test.event')->toArray());
        self::assertSame([], $this->genesis->fireEvent('test.nobody')->toArray());
    }

    public function testRoutes(): void
    {
        $this->genesis['base_url'] = '/admin/index.php?option=com_genesis';
        $this->genesis['routes'] = ['1' => '&view=%s&theme=test', 'themes' => '&view=themes', 'home' => ''];

        self::assertSame('/admin/index.php?option=com_genesis&view=configurations/default/layout&theme=test', $this->genesis->route('configurations', 'default', 'layout'));
        self::assertSame('/admin/index.php?option=com_genesis&view=themes', $this->genesis->route('themes'));
        // Path segments are URL encoded (keeping the slashes and already encoded characters), empty segments are dropped.
        self::assertSame('/admin/index.php?option=com_genesis&view=a%20b/c%20d&theme=test', $this->genesis->route('a b', '', 'c%20d'));
        self::assertSame('/admin/index.php?option=com_genesis', $this->genesis->route('home'));
    }

    public function testAuthorizeAsksThePlatform(): void
    {
        self::assertTrue($this->genesis->authorize('outline.edit', 'default'));
    }

    public function testWrapper(): void
    {
        self::assertNull($this->genesis->wrapper());
        self::assertSame('module', $this->genesis->wrapper('module'));
        self::assertSame('module', $this->genesis->wrapper());
    }

    public function testPathHelpersKeepMultibyteNames(): void
    {
        self::assertSame(['dirname' => 'dir/sub', 'basename' => 'été file.yaml', 'extension' => 'yaml', 'filename' => 'été file'], Genesis::pathinfo('dir/sub/été file.yaml'));
        self::assertSame('été file', Genesis::pathinfo('dir/été file.yaml', PATHINFO_FILENAME));
        self::assertSame('été.yaml', Genesis::basename('dir\\sub/été.yaml'));
        self::assertSame('été', Genesis::basename('dir/été.yaml', '.yaml'));
    }

    public function testCompatibility(): void
    {
        self::assertFalse($this->genesis->isCompatible('4.1'));
        self::assertTrue($this->genesis->isCompatible('5.3'));

        if ($this->genesis->isDev()) {
            self::assertTrue($this->genesis->isCompatible('99.0'));

            return;
        }
        self::assertTrue($this->genesis->isCompatible('5.0'));
        self::assertTrue($this->genesis->isCompatible(GENESIS_VERSION));
        self::assertFalse($this->genesis->isCompatible('99.0'));
    }
}
