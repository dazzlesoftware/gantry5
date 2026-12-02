<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Response;

use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\RedirectResponse;
use Genesis\Component\Response\Response;
use PHPUnit\Framework\TestCase;

/**
 * The administration responses the routers send (status line, headers, body).
 */
final class ResponseTest extends TestCase
{
    public function testDefaults(): void
    {
        $response = new Response();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('200 OK', $response->getStatus());
        self::assertSame([], $response->getHeaders());
        self::assertSame('', $response->getContent());
        self::assertSame('', (string) $response);
        self::assertSame('text/html', $response->mimeType);
        self::assertSame('utf-8', $response->charset);
    }

    public function testContentAndStatusFromTheConstructor(): void
    {
        $response = new HtmlResponse('<p>Missing</p>', 404);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('404 Not Found', $response->getStatus());
        self::assertSame('<p>Missing</p>', $response->getContent());
        self::assertSame('<p>Missing</p>', (string) $response);
    }

    public function testContentCanBeANumberOrAStringableObject(): void
    {
        $response = new Response(42);
        self::assertSame('42', $response->getContent());

        $stringable = new class {
            public function __toString(): string
            {
                return 'object body';
            }
        };
        self::assertSame('object body', $response->setContent($stringable)->getContent());
        self::assertSame('', $response->setContent(null)->getContent());
    }

    public function testOtherContentIsRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Content must be a string or object implementing __toString()');

        (new Response())->setContent(['not', 'a', 'string']);
    }

    public function testUnknownStatusCodesBecome500(): void
    {
        $response = (new Response())->setStatusCode(418);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('500 Internal Server Error', $response->getStatus());
    }

    public function testAStatusWithItsOwnMessageIsKept(): void
    {
        $response = (new Response())->setStatusCode(418, "I'm a teapot");

        self::assertSame(418, $response->getStatusCode());
        // The status line only knows the standard messages.
        self::assertSame('418 Unknown error', $response->getStatus());
    }

    public function testHeaders(): void
    {
        $response = new Response();
        $response->setHeader('X-One', 'a');
        $response->setHeader('X-One', 'b');
        self::assertSame(['X-One' => ['a', 'b']], $response->getHeaders());

        $response->setHeader('X-One', 'c', true);
        self::assertSame(['X-One' => ['c']], $response->getHeaders());

        // Lists add every value; replace only drops the earlier values of the same header.
        $response->setHeaders(['X-One' => ['d', 'e'], 'X-Two' => 'f']);
        self::assertSame(['X-One' => ['c', 'd', 'e'], 'X-Two' => ['f']], $response->getHeaders());

        $response->setHeaders(['X-One' => ['g', 'h'], 3 => 4], true);
        self::assertSame(['X-One' => ['g', 'h'], 'X-Two' => ['f'], 3 => ['4']], $response->getHeaders());

        self::assertSame([], $response->clearHeaders()->getHeaders());
    }

    public function testCachingSettingsAreChainable(): void
    {
        $response = new Response('body');

        self::assertSame($response, $response->setLifetime(60)->setKey(['outline' => 'default']));
        self::assertSame(60, (new \ReflectionProperty(Response::class, 'lifetime'))->getValue($response));
        self::assertSame(md5((string) json_encode(['outline' => 'default'])), (new \ReflectionProperty(Response::class, 'etag'))->getValue($response));
    }

    public function testRedirectStoresTheLocation(): void
    {
        $response = new RedirectResponse('/admin/configurations/default/layout');

        self::assertSame(['Location' => ['/admin/configurations/default/layout']], $response->getHeaders());
        self::assertSame('/admin/configurations/default/layout', $response->getContent());
        // No body: the browser follows the header.
        self::assertSame('', (string) $response);

        $response->clearHeaders()->setContent('/elsewhere');
        self::assertSame('/elsewhere', $response->getContent());
        self::assertSame('', (new RedirectResponse(''))->clearHeaders()->getContent());
    }

    /**
     * Regression: 3xx codes were not known to Response::setStatusCode(), so every redirect
     * (303 by default) was sent as "HTTP/1.1 500 Internal Server Error" with a Location header,
     * which browsers do not follow.
     */
    public function testRedirectsAreSentWithARedirectStatus(): void
    {
        $response = new RedirectResponse('/admin');
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('303 See Other', $response->getStatus());

        foreach ([301 => 'Moved Permanently', 302 => 'Found', 307 => 'Temporary Redirect', 308 => 'Permanent Redirect'] as $code => $message) {
            $response = new RedirectResponse('/admin', $code);
            self::assertSame($code, $response->getStatusCode());
            self::assertSame("{$code} {$message}", $response->getStatus());
        }
    }
}
