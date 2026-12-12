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

use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use function FastRoute\simpleDispatcher;
use Laminas\Diactoros\Response;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Server\Actions\ActionLocator;
use Mcustiel\Phiremock\Server\Http\DelayedResponseInterface;
use Mcustiel\Phiremock\Server\Http\RequestHandlerInterface;
use Mcustiel\Phiremock\Server\Utils\Config\Config;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use React\Promise\PromiseInterface;
use Throwable;

class FastRouterHandler implements RequestHandlerInterface
{
    /** @var Dispatcher */
    private $dispatcher;
    /** @var ActionLocator */
    private $actionsLocator;
    /** @var LoggerInterface */
    private $logger;

    public function __construct(ActionLocator $locator, Config $config, LoggerInterface $logger)
    {
        $this->dispatcher = simpleDispatcher(
            $this->createDispatcherCallable(),
            [
                'cacheFile'     => __DIR__ . '/route.cache',
                'cacheDisabled' => $config->isDebugMode(),
            ]
        );
        $this->actionsLocator = $locator;
        $this->logger = $logger;
    }

    public function dispatch(ServerRequestInterface $request): ResponseInterface|DelayedResponseInterface|PromiseInterface
    {
        $uri = $request->getUri()->getPath();
        $routeInfo = $this->dispatcher->dispatch($request->getMethod(), $uri);
        try {
            switch ($routeInfo[0]) {
                case Dispatcher::NOT_FOUND:
                    $response = $this->actionsLocator
                        ->locate(ActionLocator::MANAGE_REQUEST)
                        ->execute($request, new Response());
                    break;
                case Dispatcher::METHOD_NOT_ALLOWED:
                    $response = new Response(
                        sprintf(
                            'Method not allowed. Allowed methods for %s: %s',
                            $uri,
                            implode(', ', $routeInfo[1])
                        ),
                        405
                    );
                    break;
                case Dispatcher::FOUND:
                    $response = $this->actionsLocator
                        ->locate($routeInfo[1])
                        ->execute($request, new Response());
                    break;
                default:
                    $response = $this->createErrorResponse(
                        'Unexpected error: Router returned unexpected info'
                    );
            }
        } catch (Throwable $e) {
            return $this->handleError($e);
        }

        if ($response instanceof PromiseInterface) {
            return $response->then(null, function (Throwable $e): ResponseInterface {
                return $this->handleError($e);
            });
        }

        return $response;
    }

    private function handleError(Throwable $e): ResponseInterface
    {
        $this->logger->error($e->getMessage());

        return $this->createErrorResponse($e->getMessage());
    }

    private function createErrorResponse(string $details): ResponseInterface
    {
        return new Response(
            new StringStream(
                json_encode(['result' => 'ERROR', 'details' => $details])
            ),
            500,
            ['Content-Type' => 'application/json']
        );
    }

    private function createDispatcherCallable(): callable
    {
        return function (RouteCollector $r) {
            $r->addRoute('GET', '/__phiremock/expectations', ActionLocator::LIST_EXPECTATIONS);
            $r->addRoute('POST', '/__phiremock/expectations', ActionLocator::ADD_EXPECTATION);
            $r->addRoute('DELETE', '/__phiremock/expectations', ActionLocator::CLEAR_EXPECTATIONS);

            $r->addRoute('PUT', '/__phiremock/scenarios', ActionLocator::SET_SCENARIO_STATE);
            $r->addRoute('DELETE', '/__phiremock/scenarios', ActionLocator::CLEAR_SCENARIOS);

            $r->addRoute('POST', '/__phiremock/executions', ActionLocator::COUNT_REQUESTS);
            $r->addRoute('PUT', '/__phiremock/executions', ActionLocator::LIST_REQUESTS);
            $r->addRoute('DELETE', '/__phiremock/executions', ActionLocator::RESET_REQUESTS_COUNT);

            $r->addRoute('POST', '/__phiremock/reset', ActionLocator::RESET);

            $r->addRoute('GET', '/__phiremock/gui', ActionLocator::GUI);
        };
    }
}
