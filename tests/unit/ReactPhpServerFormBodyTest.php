<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Server\Http\Implementation\ReactPhpServer;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;
use React\Http\Io\BufferedBody;

class ReactPhpServerFormBodyTest extends TestCase
{
    public function testPreservesRawFormBodyWhenParsedBodyIsPresent(): void
    {
        /** @var ServerRequestInterface|null $dispatchedRequest */
        $dispatchedRequest = null;
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function (ServerRequestInterface $request) use (&$dispatchedRequest): ResponseInterface {
                $dispatchedRequest = $request;

                return new Response();
            });

        $server = new ReactPhpServer($handler, new NullLogger());
        $request = new ServerRequest(
            [],
            [],
            '/form',
            'POST',
            new BufferedBody('a=1&a=2'),
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            [],
            [],
            ['a' => '2']
        );

        $onRequest = new ReflectionMethod($server, 'onRequest');
        $response = $onRequest->invoke($server, $request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotNull($dispatchedRequest);
        $this->assertSame('a=1&a=2', (string) $dispatchedRequest->getBody());
        $this->assertSame(['a' => '2'], $dispatchedRequest->getParsedBody());
    }
}
