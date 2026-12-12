<?php

use Mcustiel\Phiremock\Server\Http\Implementation\ReactPhpServer;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ReactPhpServerShutdownTest extends TestCase
{
    public function testShutdownBeforeListenDoesNotFail(): void
    {
        $this->expectNotToPerformAssertions();

        $server = new ReactPhpServer(
            $this->createMock(RequestHandlerInterface::class),
            new NullLogger()
        );

        $server->shutdown();
    }
}
