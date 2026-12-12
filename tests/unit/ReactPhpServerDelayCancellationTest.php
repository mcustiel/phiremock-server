<?php

use Laminas\Diactoros\Response;
use Mcustiel\Phiremock\Server\Http\DelayedResponse;
use Mcustiel\Phiremock\Server\Http\Implementation\ReactPhpServer;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use Mcustiel\Phiremock\Server\Http\ResponseDeliveryCancelledException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use React\Promise\PromiseInterface;

class ReactPhpServerDelayCancellationTest extends TestCase
{
    public function testCancellingDelayedResponseCancelsTimerAndRejectsPromise(): void
    {
        $timer = $this->createMock(TimerInterface::class);
        $loop = $this->createMock(LoopInterface::class);
        $loop->expects($this->once())
            ->method('addTimer')
            ->with(1.5, $this->isType('callable'))
            ->willReturn($timer);
        $loop->expects($this->once())
            ->method('cancelTimer')
            ->with($timer);

        $promise = $this->delayResponse(
            $this->createServerWithLoop($loop),
            new DelayedResponse(new Response(), 1500)
        );

        $rejection = null;
        $promise->then(null, function (\Throwable $exception) use (&$rejection): void {
            $rejection = $exception;
        });

        $promise->cancel();

        $this->assertInstanceOf(ResponseDeliveryCancelledException::class, $rejection);
    }

    public function testDelayedResponseResolvesWithTheStoredResponseWhenTimerFires(): void
    {
        $timer = $this->createMock(TimerInterface::class);
        $scheduledCallback = null;
        $loop = $this->createMock(LoopInterface::class);
        $loop->method('addTimer')->willReturnCallback(
            function (float $interval, callable $callback) use (&$scheduledCallback, $timer): TimerInterface {
                $scheduledCallback = $callback;

                return $timer;
            }
        );
        $loop->expects($this->never())->method('cancelTimer');

        $response = new Response();
        $promise = $this->delayResponse(
            $this->createServerWithLoop($loop),
            new DelayedResponse($response, 1500)
        );

        $resolved = null;
        $promise->then(function ($value) use (&$resolved): void {
            $resolved = $value;
        });

        $this->assertNotNull($scheduledCallback);
        $scheduledCallback();

        $this->assertSame($response, $resolved);
    }

    private function createServerWithLoop(LoopInterface $loop): ReactPhpServer
    {
        $server = new ReactPhpServer(
            $this->createMock(RequestHandlerInterface::class),
            new NullLogger()
        );

        $loopProperty = new ReflectionProperty($server, 'loop');
        $loopProperty->setValue($server, $loop);

        return $server;
    }

    private function delayResponse(ReactPhpServer $server, DelayedResponse $delayedResponse): PromiseInterface
    {
        $method = new ReflectionMethod($server, 'delayResponse');

        return $method->invoke($server, $delayedResponse);
    }
}
