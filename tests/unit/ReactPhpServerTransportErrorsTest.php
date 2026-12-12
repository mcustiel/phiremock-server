<?php

use Evenement\EventEmitter;
use Mcustiel\Phiremock\Server\Http\Implementation\ReactPhpServer;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use Mcustiel\Phiremock\Server\Http\ResponseDeliveryCancelledException;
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

    public function testLogsResponseDeliveryCancellationAtDebugLevel(): void
    {
        $loggedErrors = [];
        $loggedDebugMessages = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(function (string $message) use (&$loggedErrors): void {
            $loggedErrors[] = $message;
        });
        $logger->method('debug')->willReturnCallback(function (string $message) use (&$loggedDebugMessages): void {
            $loggedDebugMessages[] = $message;
        });

        $server = new ReactPhpServer(
            $this->createMock(RequestHandlerInterface::class),
            $logger
        );
        $http = new EventEmitter();
        $this->setPrivateProperty($server, 'http', $http);
        $this->setPrivateProperty($server, 'socket', new EventEmitter());

        $registerListeners = new ReflectionMethod($server, 'registerTransportErrorListeners');
        $registerListeners->invoke($server);

        $http->emit('error', [
            new RuntimeException(
                'The response callback is expected to resolve with an object implementing '
                . 'Psr\Http\Message\ResponseInterface, but rejected with "ResponseDeliveryCancelledException" instead.',
                0,
                new ResponseDeliveryCancelledException(
                    'Client disconnected before the delayed response could be delivered'
                )
            ),
        ]);

        $this->assertSame([], $loggedErrors);
        $this->assertSame(
            ['HTTP response delivery cancelled: Client disconnected before the delayed response could be delivered'],
            $loggedDebugMessages
        );
    }

    private function setPrivateProperty(object $object, string $property, $value): void
    {
        $reflection = new ReflectionProperty($object, $property);
        $reflection->setValue($object, $value);
    }
}
