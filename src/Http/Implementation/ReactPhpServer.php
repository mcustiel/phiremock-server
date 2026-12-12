<?php
/**
 * This file is part of Phiremock.
 *
 * Phiremock is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Phiremock is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Phiremock.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace Mcustiel\Phiremock\Server\Http\Implementation;

use Mcustiel\Phiremock\Server\Cli\Options\HostInterface;
use Mcustiel\Phiremock\Server\Cli\Options\Port;
use Mcustiel\Phiremock\Server\Cli\Options\SecureOptions;
use Mcustiel\Phiremock\Server\Http\DelayedResponseInterface;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use Mcustiel\Phiremock\Server\Http\ResponseDeliveryCancelledException;
use Mcustiel\Phiremock\Server\Http\ServerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Http\Io\IniUtil;
use React\Http\Middleware\RequestBodyBufferMiddleware;
use React\Http\Middleware\RequestBodyParserMiddleware;
use React\Http\Middleware\StreamingRequestMiddleware;
use React\Http\Server;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Socket\Server as ReactSocket;

class ReactPhpServer implements ServerInterface
{
    /** @var RequestHandlerInterface */
    private $requestHandler;

    /** @var LoopInterface */
    private $loop;

    /** @var ReactSocket|null */
    private $socket;

    /** @var Server|null */
    private $http;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(RequestHandlerInterface $requestHandler, LoggerInterface $logger)
    {
        $this->loop = Loop::get();
        $this->logger = $logger;
        $this->requestHandler = $requestHandler;
    }

    public function listen(HostInterface $host, Port $port, ?SecureOptions $secureOptions): void
    {
        $postMaxSize = IniUtil::iniSizeToBytes(\ini_get('post_max_size'));
        $this->http = new Server(
            $this->loop,
            new StreamingRequestMiddleware(),
            new RequestBodySizeLimitMiddleware($postMaxSize, $this->logger),
            new RequestBodyBufferMiddleware(),
            new RequestBodyParserMiddleware(),
            function (ServerRequestInterface $request) {
                return $this->onRequest($request);
            }
        );

        $listenConfig = "{$host->asString()}:{$port->asInt()}";
        $this->initSocket($listenConfig, $secureOptions);
        $this->registerTransportErrorListeners();
        $this->http->listen($this->socket);

        // Dispatch pending signals periodically
        if (\function_exists('pcntl_signal_dispatch')) {
            $this->loop->addPeriodicTimer(0.5, function () {
                pcntl_signal_dispatch();
            });
        }
        $this->loop->run();
    }

    public function shutdown(): void
    {
        if ($this->http !== null) {
            $this->http->removeAllListeners();
        }
        if ($this->socket !== null) {
            $this->socket->close();
        }
        $this->loop->stop();
    }

    private function onRequest(ServerRequestInterface $request): ResponseInterface|PromiseInterface
    {
        $start = microtime(true);

        $psrResponse = $this->requestHandler->dispatch(new ServerRequestWithCachedBody($request));

        if ($psrResponse instanceof PromiseInterface) {
            return $this->handleAsyncDispatch($psrResponse, $start);
        }

        $this->logProcessingTime($start);
        if ($psrResponse instanceof DelayedResponseInterface) {
            return $this->delayResponse($psrResponse);
        }

        return $psrResponse;
    }

    private function handleAsyncDispatch(PromiseInterface $dispatchPromise, float $start): PromiseInterface
    {
        $delayPromise = null;
        $deferred = new Deferred(function () use ($dispatchPromise, &$delayPromise): void {
            if ($delayPromise !== null) {
                $delayPromise->cancel();

                return;
            }

            $dispatchPromise->cancel();
        });

        $dispatchPromise->then(
            function ($resolvedResponse) use ($deferred, $start, &$delayPromise): void {
                $this->logProcessingTime($start);

                if ($resolvedResponse instanceof DelayedResponseInterface) {
                    $delayPromise = $this->delayResponse($resolvedResponse);
                    $delayPromise->then([$deferred, 'resolve'], [$deferred, 'reject']);

                    return;
                }

                $deferred->resolve($resolvedResponse);
            },
            [$deferred, 'reject']
        );

        return $deferred->promise();
    }

    private function logProcessingTime(float $start): void
    {
        $this->logger->debug('Processing took ' . number_format((microtime(true) - $start) * 1000, 3) . ' milliseconds');
    }

    private function delayResponse(DelayedResponseInterface $delayedResponse): PromiseInterface
    {
        $timer = null;
        $deferred = new Deferred(
            function (callable $resolve, callable $reject) use (&$timer): void {
                if ($timer !== null) {
                    $this->loop->cancelTimer($timer);
                    $timer = null;
                }

                $reject(new ResponseDeliveryCancelledException(
                    'Client disconnected before the delayed response could be delivered'
                ));
            }
        );

        $timer = $this->loop->addTimer(
            $delayedResponse->getDelayMillis() / 1000,
            static function () use ($deferred, $delayedResponse): void {
                $deferred->resolve($delayedResponse->getResponse());
            }
        );

        return $deferred->promise();
    }

    private function initSocket(string $listenConfig, ?SecureOptions $secureOptions): void
    {
        $context = [];
        $socketAddress = $listenConfig;
        if ($secureOptions !== null) {
            $tlsContext = [];
            $socketAddress = sprintf('tls://%s', $listenConfig);
            $tlsContext['local_cert'] = $secureOptions->getCertificate()->asString();
            $tlsContext['local_pk'] = $secureOptions->getCertificateKey()->asString();
            if ($secureOptions->hasPassphrase()) {
                $tlsContext['passphrase'] = $secureOptions->getPassphrase()->asString();
            }
            $context['tls'] = $tlsContext;
        }
        $this->socket = new ReactSocket($socketAddress, $this->loop, $context);
        $this->logger->info(
            sprintf(
                'Phiremock http server listening on %s over %s',
                $listenConfig,
                null === $secureOptions ? 'http' : 'https'
            )
        );
    }

    private function registerTransportErrorListeners(): void
    {
        $this->http->on('error', function (\Throwable $error) {
            if ($error->getPrevious() instanceof ResponseDeliveryCancelledException) {
                $this->logger->debug(
                    'HTTP response delivery cancelled: ' . $error->getPrevious()->getMessage()
                );

                return;
            }
            $this->logger->error('HTTP server transport error: ' . $error->getMessage());
        });
        $this->socket->on('error', function (\Throwable $error) {
            $this->logger->error('Socket transport error: ' . $error->getMessage());
        });
    }
}
