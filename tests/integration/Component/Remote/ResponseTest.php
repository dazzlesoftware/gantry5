<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Remote;

use Genesis\Component\Remote\Response;
use PHPUnit\Framework\TestCase;

/**
 * Downloads (the administration changelog). No network requests in tests: the
 * downloads read local files through the same code paths (file:// URLs work with
 * both fopen wrappers and cURL).
 */
final class ResponseTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'genesis-remote');
        file_put_contents($this->file, str_repeat('changelog ', 5000));
    }

    protected function tearDown(): void
    {
        Response::setMethod('auto');
        Response::$callback = null;
        @unlink($this->file);
    }

    public function testUnknownMethodsFallBackToAuto(): void
    {
        self::assertInstanceOf(Response::class, Response::setMethod('sockets'));
        self::assertSame('auto', (new \ReflectionProperty(Response::class, 'method'))->getValue());
    }

    public function testAvailableMethods(): void
    {
        self::assertSame(function_exists('curl_version'), Response::isCurlAvailable());
        self::assertSame((bool) ini_get('allow_url_fopen'), Response::isFopenAvailable());
    }

    public function testAutoUsesFopenWhenAllowed(): void
    {
        if (!Response::isFopenAvailable()) {
            self::markTestSkipped('allow_url_fopen is disabled (it can only be changed in php.ini).');
        }

        Response::setMethod('auto');
        self::assertSame(50000, strlen(Response::get($this->url())));
    }

    public function testFopen(): void
    {
        Response::setMethod('fopen');

        // With a callback the download context gets a notification callback (only the HTTP
        // wrapper sends notifications: see testFopenProgressNotifications()).
        self::assertSame(file_get_contents($this->file), Response::get($this->url(), ['fopen' => ['timeout' => 5]], static function (): void {
        }));
        self::assertSame(file_get_contents($this->file), Response::get($this->file));
    }

    public function testFopenFailure(): void
    {
        Response::setMethod('fopen');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Error while trying to download '{$this->url()}.missing'");

        Response::get($this->url() . '.missing');
    }

    /**
     * Regression: the progress callback was given as ['self', 'progress'] (deprecated since
     * PHP 8.2, a deprecation error in the tests) and cURL handles were detected as resources
     * (objects since PHP 8.0), so cURL downloads never reported their progress.
     */
    public function testCurlReportsProgress(): void
    {
        $this->requireCurl();
        Response::setMethod('curl');
        $calls = [];

        $content = Response::get($this->url(), [], static function (array $progress) use (&$calls): void {
            $calls[] = $progress;
        });

        self::assertSame(file_get_contents($this->file), $content);
        self::assertNotEmpty($calls);
        $last = end($calls);
        self::assertFalse($last['code']);
        self::assertSame(50000, $last['transferred']);
        self::assertContains($last['filesize'], [0, 50000]);
        self::assertSame($last['filesize'] > 0 ? 100.0 : '-', $last['percent']);
    }

    public function testCurlFailure(): void
    {
        $this->requireCurl();
        Response::setMethod('curl');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cURL error (37)');

        Response::get($this->url() . '.missing');
    }

    public function testFopenProgressNotifications(): void
    {
        $calls = [];
        Response::$callback = static function (array $progress) use (&$calls): void {
            $calls[] = $progress;
        };

        // stream_notification_callback(code, severity, message, message code, transferred, max).
        Response::progress(STREAM_NOTIFY_FILE_SIZE_IS, 0, '', 0, 0, 200);
        Response::progress(STREAM_NOTIFY_CONNECT, 0, '', 0, 10, 0);
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 0, 0);
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 50, 0);
        Response::progress(STREAM_NOTIFY_COMPLETED, 0, '', 0, 200, 0);

        self::assertSame([
            ['code' => STREAM_NOTIFY_PROGRESS, 'filesize' => 200, 'transferred' => 50, 'percent' => 25.0],
            ['code' => STREAM_NOTIFY_COMPLETED, 'filesize' => 200, 'transferred' => 200, 'percent' => 100.0],
        ], $calls);

        // Without a callback nothing is reported.
        Response::$callback = null;
        Response::progress(STREAM_NOTIFY_PROGRESS, 0, '', 0, 60, 0);
        self::assertCount(2, $calls);
    }

    private function url(): string
    {
        $path = str_replace('\\', '/', $this->file);

        return 'file://' . (str_starts_with($path, '/') ? '' : '/') . $path;
    }

    private function requireCurl(): void
    {
        if (!Response::isCurlAvailable()) {
            self::markTestSkipped('The cURL extension is not loaded.');
        }
    }
}
