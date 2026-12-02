<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Filesystem;

use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use DazzleSoftware\Toolbox\StreamWrapper\ReadOnlyStream;
use DazzleSoftware\Toolbox\StreamWrapper\Stream;
use Genesis\Component\Filesystem\Streams;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Streams: schemes added before or after register(), with paths, prefixes and wrapper types,
 * replacing an existing wrapper; registration failures.
 */
final class StreamsTest extends IntegrationTestCase
{
    /** @var string[] */
    private array $schemes = [];

    protected function tearDown(): void
    {
        foreach ($this->schemes as $scheme) {
            if (in_array($scheme, stream_get_wrappers(), true)) {
                stream_wrapper_unregister($scheme);
            }
        }

        // The wrappers share a static locator: give it back to the container's streams.
        $locator = $this->genesis['streams']->getLocator();
        Stream::setLocator($locator);
        ReadOnlyStream::setLocator($locator);

        parent::tearDown();
    }

    private function scheme(string $name): string
    {
        return $this->schemes[] = 'genesis-streams-test-' . $name;
    }

    public function testSchemesAddedBeforeAndAfterRegister(): void
    {
        $this->siteFile('streams/a/file.txt', 'a');
        $this->siteFile('streams/b/sub/file.txt', 'b');
        $relative = substr($this->site, strlen(GENESIS_ROOT) + 1) . '/streams';

        $locator = new UniformResourceLocator(GENESIS_ROOT);
        $streams = new Streams($locator);
        self::assertSame($locator, $streams->getLocator());
        self::assertNull((new Streams())->getLocator());

        $before = $this->scheme('before');
        $streams->add([$before => ['paths' => [$relative . '/a']]]);
        self::assertNotContains($before, stream_get_wrappers());

        $streams->register();
        self::assertContains($before, stream_get_wrappers());
        self::assertSame('a', file_get_contents($before . '://file.txt'));

        // Added after register(): registered at once; an existing scheme is replaced.
        $after = $this->scheme('after');
        $streams->add([$after => ['type' => 'Stream', 'force' => true, 'prefixes' => ['sub' => [$relative . '/b/sub']]]]);
        self::assertSame('b', file_get_contents($after . '://sub/file.txt'));

        self::assertSame([$before => '\\' . ReadOnlyStream::class, $after => '\\' . Stream::class], (new \ReflectionProperty(Streams::class, 'schemes'))->getValue($streams));
    }

    /**
     * A wrapper that existed before register() (another container, the CMS) is replaced.
     */
    public function testExistingWrappersAreReplaced(): void
    {
        $this->siteFile('streams/b/sub/file.txt', 'b');
        $relative = substr($this->site, strlen(GENESIS_ROOT) + 1) . '/streams';

        $scheme = $this->scheme('existing');
        stream_wrapper_register($scheme, Stream::class);

        $streams = new Streams(new UniformResourceLocator(GENESIS_ROOT));
        $streams->register();
        $streams->add([$scheme => ['type' => '\\' . ReadOnlyStream::class, 'prefixes' => ['' => [$relative . '/b']]]]);

        self::assertSame('b', file_get_contents($scheme . '://sub/file.txt'));
        self::assertSame([$scheme => '\\' . ReadOnlyStream::class], (new \ReflectionProperty(Streams::class, 'schemes'))->getValue($streams));
    }

    /**
     * A scheme PHP refuses (invalid characters) is reported.
     */
    public function testInvalidSchemesAreReported(): void
    {
        $streams = new Streams(new UniformResourceLocator(GENESIS_ROOT));
        $streams->register();

        $level = error_reporting(error_reporting() & ~E_WARNING);
        try {
            $streams->add([$this->scheme('in valid') => ['paths' => ['tests']]]);
            self::fail('The invalid scheme was registered.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('could not be initialized', $e->getMessage());
        } finally {
            error_reporting($level);
        }
    }
}
