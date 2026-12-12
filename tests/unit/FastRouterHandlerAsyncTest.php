<?php

use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Server\Actions\ActionInterface;
use Mcustiel\Phiremock\Server\Actions\ActionLocator;
use Mcustiel\Phiremock\Server\Http\Implementation\FastRouterHandler;
use Mcustiel\Phiremock\Server\Utils\Config\Config;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use React\Promise\PromiseInterface;
use function React\Promise\reject;

class FastRouterHandlerAsyncTest extends TestCase
{
    public function testConvertsARejectedDispatchPromiseIntoAJsonErrorResponse(): void
    {
        $action = $this->createMock(ActionInterface::class);
        $action->method('execute')->willReturn(
            reject(new RuntimeException('upstream request failed'))
        );
        $locator = $this->getMockBuilder(ActionLocator::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['locate'])
            ->getMock();
        $locator->method('locate')->willReturn($action);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with('upstream request failed');
        $handler = new FastRouterHandler(
            $locator,
            new Config([Config::DEBUG => true]),
            $logger
        );

        $result = $handler->dispatch(new ServerRequest([], [], '/nonexistent', 'GET'));

        $this->assertInstanceOf(PromiseInterface::class, $result);
        $resolved = null;
        $result->then(function ($response) use (&$resolved): void {
            $resolved = $response;
        });

        $this->assertNotNull($resolved);
        $this->assertSame(500, $resolved->getStatusCode());
        $this->assertSame('application/json', $resolved->getHeaderLine('Content-Type'));
        $this->assertSame(
            ['result' => 'ERROR', 'details' => 'upstream request failed'],
            json_decode((string) $resolved->getBody(), true)
        );
    }
}
