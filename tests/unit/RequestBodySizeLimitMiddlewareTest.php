<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Server\Http\Implementation\RequestBodySizeLimitMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use React\Http\Io\BufferedBody;

class RequestBodySizeLimitMiddlewareTest extends TestCase
{
    public function testRejectsBodyWhoseDeclaredSizeExceedsTheConfiguredLimit(): void
    {
        $nextCalled = false;
        $next = function () use (&$nextCalled) {
            $nextCalled = true;

            return new Response(new BufferedBody(''), 201);
        };
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $middleware = new RequestBodySizeLimitMiddleware(10, $logger);

        $response = $middleware($this->createRequestWithContentLength('11'), $next);

        $this->assertSame(413, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame('close', $response->getHeaderLine('Connection'));
        $this->assertSame(
            ['error' => 'Request body exceeds the configured size limit'],
            json_decode((string) $response->getBody(), true)
        );
        $this->assertFalse($nextCalled);
    }

    public function testAllowsBodyWhoseDeclaredSizeMatchesTheConfiguredLimit(): void
    {
        $this->assertBodyIsForwardedToNext('10', 10);
    }

    public function testAllowsBodyWhoseDeclaredSizeIsBelowTheConfiguredLimit(): void
    {
        $this->assertBodyIsForwardedToNext('9', 10);
    }

    public function testAllowsRequestWithoutDeclaredContentLength(): void
    {
        $request = new ServerRequest([], [], '/', 'POST', new BufferedBody('body'));
        $forwardedRequest = null;
        $next = function (ServerRequestInterface $request) use (&$forwardedRequest) {
            $forwardedRequest = $request;

            return new Response(new BufferedBody(''), 201);
        };
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');
        $middleware = new RequestBodySizeLimitMiddleware(10, $logger);

        $response = $middleware($request, $next);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame($request, $forwardedRequest);
    }

    public function testAllowsRequestWithNonNumericContentLength(): void
    {
        $this->assertBodyIsForwardedToNext('11abc', 10);
    }

    private function assertBodyIsForwardedToNext(string $contentLength, int $limit): void
    {
        $request = $this->createRequestWithContentLength($contentLength);
        $forwardedRequest = null;
        $expectedResponse = new Response(new BufferedBody(''), 201);
        $next = function (ServerRequestInterface $request) use (&$forwardedRequest, $expectedResponse) {
            $forwardedRequest = $request;

            return $expectedResponse;
        };
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');
        $middleware = new RequestBodySizeLimitMiddleware($limit, $logger);

        $response = $middleware($request, $next);

        $this->assertSame($expectedResponse, $response);
        $this->assertSame($request, $forwardedRequest);
    }

    private function createRequestWithContentLength(string $contentLength): ServerRequestInterface
    {
        return new ServerRequest(
            [],
            [],
            '/',
            'POST',
            new BufferedBody('body'),
            ['Content-Length' => $contentLength]
        );
    }
}
