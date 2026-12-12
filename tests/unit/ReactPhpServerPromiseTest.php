<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Server\Http\DelayedResponse;
use Mcustiel\Phiremock\Server\Http\Implementation\ReactPhpServer;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use Mcustiel\Phiremock\Server\Http\ResponseDeliveryCancelledException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use React\EventLoop\LoopInterface;
use React\EventLoop\StreamSelectLoop;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;

class ReactPhpServerPromiseTest extends TestCase
{
    public function testReturnsTheResponseResolvedByAnAsynchronousDispatch(): void
    {
        $deferred = new Deferred();
        $server = $this->createServerWithLoop(
            new StreamSelectLoop(),
            $this->createHandlerReturning($deferred->promise())
        );

        $promise = $this->onRequest($server);

        $this->assertInstanceOf(PromiseInterface::class, $promise);
        $resolved = null;
        $promise->then(function ($value) use (&$resolved): void {
            $resolved = $value;
        });
        $this->assertNull($resolved);

        $response = new Response();
        $deferred->resolve($response);

        $this->assertSame($response, $resolved);
    }

    public function testSchedulesTheDelayWhenAnAsynchronousDispatchResolvesToADelayedResponse(): void
    {
        $loop = new StreamSelectLoop();
        $deferred = new Deferred();
        $server = $this->createServerWithLoop(
            $loop,
            $this->createHandlerReturning($deferred->promise())
        );

        $promise = $this->onRequest($server);

        $resolved = null;
        $promise->then(function ($value) use (&$resolved, $loop): void {
            $resolved = $value;
            $loop->stop();
        });

        $expectedResponse = new Response();
        $deferred->resolve(new DelayedResponse($expectedResponse, 10));
        $this->assertNull($resolved);

        $loop->run();

        $this->assertSame($expectedResponse, $resolved);
    }

    public function testCancellingTheAsynchronousDispatchCancelsTheDelayedResponse(): void
    {
        $loop = new StreamSelectLoop();
        $deferred = new Deferred();
        $server = $this->createServerWithLoop(
            $loop,
            $this->createHandlerReturning($deferred->promise())
        );

        $promise = $this->onRequest($server);
        $rejection = null;
        $promise->then(null, function ($reason) use (&$rejection): void {
            $rejection = $reason;
        });

        $deferred->resolve(new DelayedResponse(new Response(), 1000));
        $promise->cancel();

        $this->assertInstanceOf(ResponseDeliveryCancelledException::class, $rejection);
    }

    private function createHandlerReturning(PromiseInterface $promise): RequestHandlerInterface
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('dispatch')->willReturn($promise);

        return $handler;
    }

    private function createServerWithLoop(
        LoopInterface $loop,
        RequestHandlerInterface $handler
    ): ReactPhpServer {
        $server = new ReactPhpServer($handler, new NullLogger());
        $loopProperty = new ReflectionProperty($server, 'loop');
        $loopProperty->setValue($server, $loop);

        return $server;
    }

    private function onRequest(ReactPhpServer $server): PromiseInterface
    {
        $method = new ReflectionMethod($server, 'onRequest');

        return $method->invoke($server, new ServerRequest([], [], '/test', 'GET'));
    }
}
