<?php

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Mcustiel\Phiremock\Server\Utils\GuzzlePsr18Client;
use PHPUnit\Framework\TestCase;

class GuzzlePsr18ClientTest extends TestCase
{
    public function testReturnsUpstreamErrorResponseWithoutThrowing(): void
    {
        $expectedBody = '{"error":"upstream resource missing"}';
        $upstream = new MockHandler([
            new Response(404, ['Content-Type' => 'application/json'], $expectedBody),
        ]);
        $client = new GuzzlePsr18Client(
            new GuzzleClient(['handler' => HandlerStack::create($upstream)])
        );

        $response = $client->sendRequest(new Request('GET', 'http://upstream.test/missing'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame($expectedBody, (string) $response->getBody());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame(0, $upstream->count());
    }

    public function testSendsThroughGuzzleClientInterfaceWithoutHttpErrorsOrRedirects(): void
    {
        $request = new Request('GET', 'http://upstream.test/missing');
        $expectedResponse = new Response(404);

        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())
            ->method('send')
            ->with($request, ['http_errors' => false, 'allow_redirects' => false])
            ->willReturn($expectedResponse);

        $psrClient = new GuzzlePsr18Client($client);

        $this->assertSame($expectedResponse, $psrClient->sendRequest($request));
    }
}
