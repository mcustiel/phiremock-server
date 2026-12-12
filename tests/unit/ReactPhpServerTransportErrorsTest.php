<?php

use Evenement\EventEmitter;
use Mcustiel\Phiremock\Server\Http\Implementation\ReactPhpServer;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ReactPhpServerTransportErrorsTest extends TestCase
{
    public function testLogsHttpAndSocketTransportErrorsWithExceptionMessage(): void
    {
        $loggedMessages = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(function (string $message) use (&$loggedMessages): void {
            $loggedMessages[] = $message;
        });

        $server = new ReactPhpServer(
            $this->createMock(RequestHandlerInterface::class),
            $logger
        );
        $http = new EventEmitter();
        $socket = new EventEmitter();
        $this->setPrivateProperty($server, 'http', $http);
        $this->setPrivateProperty($server, 'socket', $socket);

        $registerListeners = new ReflectionMethod($server, 'registerTransportErrorListeners');
        $registerListeners->invoke($server);

        $http->emit('error', [new RuntimeException('TLS handshake failed')]);
        $socket->emit('error', [new RuntimeException('Connection reset by peer')]);

        $this->assertSame(
            [
                'HTTP server transport error: TLS handshake failed',
                'Socket transport error: Connection reset by peer',
            ],
            $loggedMessages
        );
    }

    private function setPrivateProperty(object $object, string $property, $value): void
    {
        $reflection = new ReflectionProperty($object, $property);
        $reflection->setValue($object, $value);
    }
}
