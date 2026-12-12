<?php

use Laminas\Diactoros\Request as PsrRequest;
use Mcustiel\Phiremock\Server\Utils\ReactBrowserFactory;
use Mcustiel\Phiremock\Server\Utils\ReactPsr18Client;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use React\EventLoop\StreamSelectLoop;
use React\Http\Message\Response as ReactResponse;
use React\Http\Server as ReactHttpServer;
use React\Socket\Server as ReactSocket;

class ReactPsr18ClientTest extends TestCase
{
    public function testBlocksUntilAnUpstreamErrorResponseArrivesWithoutThrowing(): void
    {
        $loop = new StreamSelectLoop();
        $socket = new ReactSocket('127.0.0.1:0', $loop);
        $expectedBody = '{"error":"upstream resource missing"}';
        $server = new ReactHttpServer($loop, function () use ($expectedBody): ResponseInterface {
            return new ReactResponse(
                404,
                ['Content-Type' => 'application/json'],
                $expectedBody
            );
        });
        $server->listen($socket);

        try {
            $client = new ReactPsr18Client(ReactBrowserFactory::create($loop), $loop);
            $address = str_replace('tcp://', '', (string) $socket->getAddress());
            $response = $client->sendRequest(
                new PsrRequest('http://' . $address . '/missing', 'GET')
            );

            $this->assertSame(404, $response->getStatusCode());
            $this->assertSame($expectedBody, (string) $response->getBody());
            $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        } finally {
            $server->removeAllListeners();
            $socket->close();
            $loop->stop();
        }
    }
}
