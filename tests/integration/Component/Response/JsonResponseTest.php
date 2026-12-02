<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Response;

use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\JsonResponse;
use Genesis\Framework\Genesis;
use PHPUnit\Framework\TestCase;

/**
 * JSON responses of the administration (AJAX requests).
 *
 * The output depends on the GENESIS_DEBUG constant (defined once per request by
 * Genesis::instance()): every test runs in its own process to define it.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class JsonResponseTest extends TestCase
{
    public function testArrayContent(): void
    {
        define('GENESIS_DEBUG', false);

        $response = new JsonResponse(['title' => 'Layout', 'html' => new HtmlResponse("  <p>Layout</p>\n"), 7 => 'seven', 'page' => new HtmlResponse('<b>x</b>'), 0 => new HtmlResponse('<i>first</i>')]);

        self::assertSame('application/json', $response->mimeType);
        self::assertSame(
            ['code' => 200, 'success' => true, 'title' => 'Layout', 'html' => '<i>first</i>', 'data' => [7 => 'seven'], 'page' => '<b>x</b>'],
            $this->decode($response)
        );
    }

    public function testScalarContentIsData(): void
    {
        define('GENESIS_DEBUG', false);

        self::assertSame(['code' => 200, 'success' => true, 'data' => 'saved'], $this->decode(new JsonResponse('saved')));
        self::assertSame(['code' => 200, 'success' => false, 'data' => 'failed'], $this->decode((new JsonResponse())->setContent('failed', false)));
        self::assertSame(['code' => 200, 'success' => true], $this->decode(new JsonResponse()));
        self::assertSame(['code' => 404, 'success' => true, 'html' => 'gone'], $this->decode(new JsonResponse(new HtmlResponse('gone'), 404)));
    }

    public function testAnExceptionIsAnError(): void
    {
        define('GENESIS_DEBUG', false);

        $previous = new \LogicException('Cause');
        $response = new JsonResponse([new \RuntimeException('Page Not Found', 404, $previous), 'title' => 'Error']);

        // Without debug: only the message of the exception itself, no file paths.
        self::assertSame(
            ['code' => 404, 'success' => false, 'exceptions' => [['code' => 404, 'message' => 'Page Not Found']], 'title' => 'Error'],
            $this->decode($response)
        );
    }

    public function testDebugAddsDetailsOfEveryException(): void
    {
        define('GENESIS_DEBUG', true);

        $previous = new \LogicException('Cause', 3);
        $line = __LINE__ + 1;
        $json = $this->decode(new JsonResponse(new \RuntimeException('Forbidden', 403, $previous)));

        self::assertSame(403, $json['code']);
        self::assertFalse($json['success']);
        self::assertSame(
            [
                ['code' => 403, 'message' => 'Forbidden', 'type' => \RuntimeException::class, 'file' => __FILE__, 'line' => $line],
                ['code' => 3, 'message' => 'Cause', 'type' => \LogicException::class, 'file' => __FILE__, 'line' => $line - 2],
            ],
            $json['exceptions']
        );
        self::assertGreaterThan(0, $json['memory']['peak']);
        self::assertGreaterThan(0, $json['memory']['current']);
    }

    public function testDebugSendsStrayOutputAsMessages(): void
    {
        define('GENESIS_DEBUG', true);

        // A debug dump or PHP notice printed before the response.
        $level = ob_get_level();
        ob_start();
        echo 'Notice: something';
        $json = $this->decode(new JsonResponse(['ok' => 1]), $level);

        self::assertSame(['Notice: something'], $json['messages']['php']);
        self::assertSame(1, $json['ok']);
    }

    public function testStrayOutputIsDroppedWithoutDebug(): void
    {
        // Genesis::instance() defines GENESIS_DEBUG from the global configuration (debug off by default).
        Genesis::instance();
        self::assertFalse(GENESIS_DEBUG);

        $level = ob_get_level();
        ob_start();
        echo 'Notice: something';
        $json = $this->decode(new JsonResponse(['ok' => 1]), $level);

        self::assertSame(['code' => 200, 'success' => true, 'ok' => 1], $json);
    }

    /**
     * JsonResponse::__toString() empties every output buffer (also PHPUnit's): open them again.
     *
     * @return array<string, mixed>
     */
    private function decode(JsonResponse $response, ?int $level = null): array
    {
        $level ??= ob_get_level();
        $json = (string) $response;
        self::assertSame(0, ob_get_level());
        while (ob_get_level() < $level) {
            ob_start();
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
