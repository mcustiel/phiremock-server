<?php

use Laminas\Diactoros\Request as PsrRequest;
use Laminas\Diactoros\Response as PsrResponse;
use Mcustiel\Phiremock\Server\Utils\Psr18ToAsyncClientAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;

class Psr18ToAsyncClientAdapterTest extends TestCase
{
    public function testResolvesTheWrappedClientResponse(): void
    {
        $request = new PsrRequest('http://upstream.test/missing', 'GET');
        $expectedResponse = new PsrResponse();
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())
            ->method('sendRequest')
            ->with($request)
            ->willReturn($expectedResponse);
        $adapter = new Psr18ToAsyncClientAdapter($client);

        $resolved = null;
        $adapter->sendRequestAsync($request)->then(function ($response) use (&$resolved): void {
            $resolved = $response;
        });

        $this->assertSame($expectedResponse, $resolved);
    }

    public function testRejectsWhenTheWrappedClientThrows(): void
    {
        $request = new PsrRequest('http://upstream.test/missing', 'GET');
        $expectedError = new RuntimeException('Connection refused');
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())
            ->method('sendRequest')
            ->with($request)
            ->willThrowException($expectedError);
        $adapter = new Psr18ToAsyncClientAdapter($client);

        $rejection = null;
        $adapter->sendRequestAsync($request)->then(null, function ($reason) use (&$rejection): void {
            $rejection = $reason;
        });

        $this->assertSame($expectedError, $rejection);
    }
}
