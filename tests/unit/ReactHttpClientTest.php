<?php

use Laminas\Diactoros\Request as PsrRequest;
use Laminas\Diactoros\Response as PsrResponse;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Server\Utils\ReactBrowserFactory;
use Mcustiel\Phiremock\Server\Utils\ReactHttpClient;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\StreamSelectLoop;
use React\Http\Message\Response as ReactResponse;
use React\Http\Server as ReactHttpServer;
use React\Promise\PromiseInterface;
use React\Socket\Server as ReactSocket;

class ReactHttpClientTest extends TestCase
{
    /** @var StreamSelectLoop */
    private $loop;

    /** @var ReactSocket|null */
    private $socket;

    /** @var ReactHttpServer|null */
    private $server;

    /** @var ServerRequestInterface|null */
    private $upstreamRequest;

    protected function setUp(): void
    {
        $this->loop = new StreamSelectLoop();
        $this->socket = null;
        $this->server = null;
        $this->upstreamRequest = null;
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            $this->server->removeAllListeners();
        }
        if ($this->socket !== null) {
            $this->socket->close();
        }
        $this->loop->stop();
    }

    public function testMapsRequestToAsynchronousBrowserRequest(): void
    {
        $baseUrl = $this->startUpstream(function (ServerRequestInterface $request): ResponseInterface {
            $this->upstreamRequest = $request;

            return new ReactResponse(200, ['Content-Type' => 'text/plain'], 'ok');
        });
        $client = new ReactHttpClient(ReactBrowserFactory::create($this->loop));
        $request = new PsrRequest(
            $baseUrl . '/path?foo=bar',
            'POST',
            new StringStream('payload'),
            [
                'Authorization'     => 'Bearer secret-token',
                'Content-Type'      => 'application/json',
                'X-Custom'          => 'value',
                'Host'              => 'wrong.example.test',
                'Connection'        => 'keep-alive',
                'Keep-Alive'        => 'timeout=5',
                'Transfer-Encoding' => 'chunked',
            ]
        );

        $response = $this->await($client->sendRequestAsync($request));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', (string) $response->getBody());

        $upstreamRequest = $this->upstreamRequest;
        $this->assertNotNull($upstreamRequest);
        $this->assertSame('POST', $upstreamRequest->getMethod());
        $this->assertSame('/path', $upstreamRequest->getUri()->getPath());
        $this->assertSame('foo=bar', $upstreamRequest->getUri()->getQuery());
        $this->assertSame('payload', (string) $upstreamRequest->getBody());
        $this->assertSame('Bearer secret-token', $upstreamRequest->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $upstreamRequest->getHeaderLine('Content-Type'));
        $this->assertSame('value', $upstreamRequest->getHeaderLine('X-Custom'));
        $this->assertSame('7', $upstreamRequest->getHeaderLine('Content-Length'));
        $this->assertSame(
            $this->getUpstreamAddress(),
            $upstreamRequest->getHeaderLine('Host')
        );
        $this->assertFalse($upstreamRequest->hasHeader('Connection'));
        $this->assertFalse($upstreamRequest->hasHeader('Keep-Alive'));
    }

    public function testResolvesUpstreamErrorResponsesInsteadOfRejecting(): void
    {
        $baseUrl = $this->startUpstream(function (): ResponseInterface {
            return new ReactResponse(
                404,
                ['Content-Type' => 'application/json'],
                '{"error":"upstream resource missing"}'
            );
        });
        $client = new ReactHttpClient(ReactBrowserFactory::create($this->loop));

        $response = $this->await(
            $client->sendRequestAsync(new PsrRequest($baseUrl . '/missing', 'GET'))
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame('{"error":"upstream resource missing"}', (string) $response->getBody());
    }

    public function testDoesNotFollowRedirects(): void
    {
        $baseUrl = $this->startUpstream(function (ServerRequestInterface $request) use (&$baseUrl): ResponseInterface {
            if ($request->getUri()->getPath() === '/redirect') {
                return new ReactResponse(302, ['Location' => $baseUrl . '/target']);
            }

            $this->upstreamRequest = $request;

            return new ReactResponse(200, [], 'target');
        });
        $client = new ReactHttpClient(ReactBrowserFactory::create($this->loop));

        $response = $this->await(
            $client->sendRequestAsync(new PsrRequest($baseUrl . '/redirect', 'GET'))
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame($baseUrl . '/target', $response->getHeaderLine('Location'));
        $this->assertNull($this->upstreamRequest);
    }

    public function testSendRequestDelegatesToTheInjectedBlockingClient(): void
    {
        $request = new PsrRequest('http://upstream.test/missing', 'GET');
        $expectedResponse = new PsrResponse();
        $blockingClient = $this->createMock(ClientInterface::class);
        $blockingClient->expects($this->once())
            ->method('sendRequest')
            ->with($request)
            ->willReturn($expectedResponse);

        $client = new ReactHttpClient(
            ReactBrowserFactory::create($this->loop),
            $blockingClient
        );

        $this->assertSame($expectedResponse, $client->sendRequest($request));
    }

    private function startUpstream(callable $handler): string
    {
        $this->socket = new ReactSocket('127.0.0.1:0', $this->loop);
        $this->server = new ReactHttpServer($this->loop, $handler);
        $this->server->listen($this->socket);

        return 'http://' . $this->getUpstreamAddress();
    }

    private function getUpstreamAddress(): string
    {
        return str_replace('tcp://', '', (string) $this->socket->getAddress());
    }

    private function await(PromiseInterface $promise, float $timeoutSeconds = 5.0): ResponseInterface
    {
        $resolved = null;
        $rejection = null;
        $settled = false;
        $timedOut = false;

        $promise->then(
            function (ResponseInterface $response) use (&$resolved, &$settled): void {
                $resolved = $response;
                $settled = true;
                $this->loop->stop();
            },
            function (Throwable $reason) use (&$rejection, &$settled): void {
                $rejection = $reason;
                $settled = true;
                $this->loop->stop();
            }
        );

        $timeout = null;
        if (!$settled) {
            $timeout = $this->loop->addTimer($timeoutSeconds, function () use (&$timedOut, &$settled): void {
                $timedOut = true;
                $settled = true;
                $this->loop->stop();
            });
            $this->loop->run();
            $this->loop->cancelTimer($timeout);
        }

        if ($timedOut) {
            $this->fail('Timed out waiting for the asynchronous HTTP response');
        }
        if ($rejection !== null) {
            throw $rejection;
        }
        if ($resolved === null) {
            $this->fail('The asynchronous HTTP request did not resolve with a response');
        }

        return $resolved;
    }
}
