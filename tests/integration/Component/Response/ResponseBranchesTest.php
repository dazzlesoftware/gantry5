<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Response;

use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\JsonResponse;
use Genesis\Component\Response\RedirectResponse;
use Genesis\Component\Response\Response;
use PHPUnit\Framework\TestCase;

/**
 * Responses of the administration router: status codes, headers, content and the JSON format.
 *
 * Separate processes: the tests define GENESIS_DEBUG (or GENESIS_ADMIN_PATH, or reset the
 * container instance), which would leak into the other tests of the run.
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class ResponseBranchesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // Defined by Genesis::instance() on the platforms (debug mode of the site).
        if (!defined('GENESIS_DEBUG')) {
            define('GENESIS_DEBUG', true);
        }
    }

    /**
     * Known status codes keep their message, unknown ones become 500 unless a message is given.
     */
    public function testStatusCodes(): void
    {
        $response = new Response();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('200 OK', $response->getStatus());

        self::assertSame('404 Not Found', (new Response('', 404))->getStatus());
        self::assertSame('500 Internal Server Error', $response->setStatusCode(299)->getStatus());
        self::assertSame(299, $response->setStatusCode(299, 'Custom')->getStatusCode());
        self::assertSame('299 Unknown error', $response->getStatus());
    }

    /**
     * Headers are added, replaced (first value only) and cleared.
     */
    public function testHeaders(): void
    {
        $response = new Response();
        $response->setHeader('X-A', '1')->setHeader('X-A', '2');
        self::assertSame(['X-A' => ['1', '2']], $response->getHeaders());

        $response->setHeaders(['X-A' => ['3', '4'], 'X-B' => 5], true);
        self::assertSame(['X-A' => ['3', '4'], 'X-B' => ['5']], $response->getHeaders());

        $response->setHeaders(['X-B' => '6']);
        self::assertSame(['X-A' => ['3', '4'], 'X-B' => ['5', '6']], $response->getHeaders());

        self::assertSame([], $response->clearHeaders()->getHeaders());
    }

    /**
     * Content: strings, numbers, objects with __toString() and null; anything else is refused.
     */
    public function testContent(): void
    {
        $response = new Response('text');
        self::assertSame('text', $response->getContent());
        self::assertSame('42', (string) $response->setContent(42));
        self::assertSame('', $response->setContent(null)->getContent());

        $object = new class {
            public function __toString(): string
            {
                return 'object';
            }
        };
        self::assertSame('object', $response->setContent($object)->getContent());
        self::assertSame($response, $response->setLifetime(60)->setKey(['a' => 1]));
        self::assertSame(md5('{"a":1}'), (new \ReflectionProperty(Response::class, 'etag'))->getValue($response));
        self::assertSame(60, (new \ReflectionProperty(Response::class, 'lifetime'))->getValue($response));

        $this->expectException(\UnexpectedValueException::class);
        $response->setContent(['array']);
    }

    /**
     * A redirect keeps its status code (303 See Other by default) and the target in the
     * Location header (303 was not a known code: redirects were sent as "500 Internal Server
     * Error" with a Location header, which browsers do not follow).
     */
    public function testRedirect(): void
    {
        $response = new RedirectResponse('/admin/layout');
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('303 See Other', $response->getStatus());
        self::assertSame('/admin/layout', $response->getContent());
        self::assertSame(['Location' => ['/admin/layout']], $response->getHeaders());

        self::assertSame('302 Found', (new RedirectResponse('/a', 302))->getStatus());
        self::assertSame('301 Moved Permanently', (new RedirectResponse('/a', 301))->getStatus());

        $response = new RedirectResponse();
        self::assertSame('', $response->getContent());
        $response->clearHeaders();
        self::assertSame('', $response->getContent());
        self::assertSame('/b', $response->setContent('/b')->getContent());
    }

    /**
     * JSON content: arrays keep their keys, numeric keys and plain values go to "data", HTML
     * responses to "html".
     */
    public function testJsonContent(): void
    {
        $response = new JsonResponse(['a' => 1, 0 => 'x', 1 => 'y', 'page' => new HtmlResponse(' <p>page</p> '), 2 => new HtmlResponse('<b>html</b>')]);

        $json = $this->json($response);
        self::assertSame(200, $json['code']);
        self::assertTrue($json['success']);
        self::assertSame(1, $json['a']);
        self::assertSame(['x', 'y'], $json['data']);
        self::assertSame('<p>page</p>', $json['page']);
        self::assertSame('<b>html</b>', $json['html']);
        self::assertSame('application/json', $response->mimeType);

        self::assertSame('value', $this->json(new JsonResponse('value'))['data']);
        self::assertSame('<i>x</i>', $this->json(new JsonResponse(new HtmlResponse('<i>x</i>')))['html']);
        self::assertSame(['code' => 200, 'success' => true], array_diff_key($this->json(new JsonResponse()), ['memory' => 1]));
    }

    /**
     * Exceptions: unsuccessful response with the exception code (and in debug mode the
     * exception type, file and line, also of the previous exceptions).
     */
    public function testJsonExceptions(): void
    {
        $previous = new \LogicException('first', 1);
        $response = new JsonResponse(new \RuntimeException('Not here', 404, $previous));

        $json = $this->json($response);
        self::assertSame(404, $json['code']);
        self::assertFalse($json['success']);
        self::assertSame(404, $response->getStatusCode());

        if (GENESIS_DEBUG) {
            self::assertCount(2, $json['exceptions']);
            self::assertSame(['code' => 404, 'message' => 'Not here', 'type' => \RuntimeException::class, 'file' => __FILE__], array_diff_key($json['exceptions'][0], ['line' => 1]));
            self::assertSame('first', $json['exceptions'][1]['message']);
            self::assertArrayHasKey('memory', $json);
        } else {
            self::assertSame([['code' => 404, 'message' => 'Not here']], $json['exceptions']);
            self::assertArrayNotHasKey('memory', $json);
        }
    }

    /**
     * Output in the output buffers is removed from the response (in debug mode it is
     * returned as PHP messages).
     */
    public function testJsonResponseCleansTheOutputBuffers(): void
    {
        $response = new JsonResponse(['a' => 1]);
        $response->setContent(['b' => 2], false);

        $json = $this->json($response, 'debug dump');

        self::assertFalse($json['success']);
        self::assertSame(1, $json['a']);
        self::assertSame(2, $json['b']);
        if (GENESIS_DEBUG || headers_sent()) {
            self::assertContains('debug dump', $json['messages']['php']);
        } else {
            self::assertArrayNotHasKey('messages', $json);
        }
    }

    /**
     * Renders the response: __toString() closes every output buffer, PHPUnit's included, so the
     * buffers are opened again afterwards.
     *
     * @return array<string,mixed>
     */
    private function json(JsonResponse $response, string $output = ''): array
    {
        $level = ob_get_level();
        ob_start();
        echo $output;
        $string = (string) $response;
        while (ob_get_level() < $level) {
            ob_start();
        }

        return json_decode($string, true);
    }
}
