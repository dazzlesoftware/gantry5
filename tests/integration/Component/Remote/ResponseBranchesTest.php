<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Remote;

use Genesis\Component\Remote\Response;
use PHPUnit\Framework\TestCase;

/**
 * Remote\Response downloads with fopen or cURL. No network: the downloads read local file://
 * URLs, which both methods support.
 */
final class ResponseBranchesTest extends TestCase
{
    private string $dir;
    private string $url;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/genesis-remote-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        file_put_contents($this->dir . '/file.txt', str_repeat('x', 2000));
        $this->url = 'file:///' . ltrim(str_replace('\\', '/', $this->dir), '/') . '/file.txt';
    }

    protected function tearDown(): void
    {
        Response::setMethod('auto');
        Response::$callback = null;
        @unlink($this->dir . '/file.txt');
        rmdir($this->dir);
    }

    private static function method(): string
    {
        return (string) (new \ReflectionProperty(Response::class, 'method'))->getValue();
    }

    /**
     * Unknown methods fall back to "auto".
     */
    public function testSetMethod(): void
    {
        self::assertInstanceOf(Response::class, Response::setMethod('curl'));
        self::assertSame('curl', self::method());
        Response::setMethod('fopen');
        self::assertSame('fopen', self::method());
        Response::setMethod('ftp');
        self::assertSame('auto', self::method());
    }

    /**
     * fopen (also chosen by "auto" when allow_url_fopen is on) reads the URL.
     */
    public function testGetWithFopen(): void
    {
        if (!Response::isFopenAvailable()) {
            self::markTestSkipped('allow_url_fopen is off.');
        }

        Response::setMethod('fopen');
        self::assertSame(str_repeat('x', 2000), Response::get($this->url));

        Response::setMethod('auto');
        $called = false;
        self::assertSame(str_repeat('x', 2000), Response::get($this->url, [], static function () use (&$called): void {
            $called = true;
        }));
        self::assertIsCallable(Response::$callback);
    }

    public function testFopenErrorsAreReported(): void
    {
        Response::setMethod('fopen');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Error while trying to download');

        Response::get($this->url . '.missing');
    }

    /**
     * cURL reads the URL and reports the progress to the callback (the progress function was
     * given as ['self', 'progress'], deprecated since PHP 8.2, and did not recognise the cURL
     * handle object of PHP 8, so no progress was ever reported).
     */
    public function testGetWithCurlReportsTheProgress(): void
    {
        if (!Response::isCurlAvailable()) {
            self::markTestSkipped('cURL is not available.');
        }

        Response::setMethod('curl');
        self::assertSame(str_repeat('x', 2000), Response::get($this->url));

        $progress = [];
        $content = Response::get($this->url, [], static function (array $state) use (&$progress): void {
            $progress[] = $state;
        });

        self::assertSame(str_repeat('x', 2000), $content);
        self::assertNotEmpty($progress);
        $last = end($progress);
        self::assertFalse($last['code']);
        self::assertSame(2000, $last['transferred']);
        self::assertSame(2000, $last['filesize']);
        self::assertEquals(100, $last['percent']);
    }

    public function testCurlErrorsAreReported(): void
    {
        if (!Response::isCurlAvailable()) {
            self::markTestSkipped('cURL is not available.');
        }

        Response::setMethod('curl');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cURL error');

        Response::get($this->url . '.missing');
    }

    /**
     * Stream notifications: the file size, then the progress; other notifications and empty
     * transfers are ignored.
     */
    public function testProgressOfStreamNotifications(): void
    {
        $progress = [];
        Response::$callback = static function (array $state) use (&$progress): void {
            $progress[] = $state;
        };

        Response::progress(STREAM_NOTIFY_FILE_SIZE_IS, 0, '', 0, 0, 400);
        Response::progress(STREAM_NOTIFY_CONNECT, 0, '', 0, 100, 0);
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 0, 0);
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 100, 0);
        Response::progress(STREAM_NOTIFY_COMPLETED, 0, '', 0, 400, 0);

        self::assertSame([
            ['code' => STREAM_NOTIFY_PROGRESS, 'filesize' => 400, 'transferred' => 100, 'percent' => 25.0],
            ['code' => STREAM_NOTIFY_COMPLETED, 'filesize' => 400, 'transferred' => 400, 'percent' => 100.0],
        ], $progress);

        // Unknown size.
        $progress = [];
        Response::progress(STREAM_NOTIFY_FILE_SIZE_IS, 0, '', 0, 0, 0);
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 50, 0);
        self::assertSame('-', $progress[0]['percent']);

        // Without a callback nothing is reported.
        Response::$callback = null;
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 50, 0);
        self::assertCount(1, $progress);
    }
}
