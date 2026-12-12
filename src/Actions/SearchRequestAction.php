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

namespace Mcustiel\Phiremock\Server\Actions;

use Mcustiel\Phiremock\Domain\Expectation;
use Mcustiel\Phiremock\Server\Http\DelayedResponse;
use Mcustiel\Phiremock\Server\Http\DelayedResponseInterface;
use Mcustiel\Phiremock\Server\Model\ExpectationStorage;
use Mcustiel\Phiremock\Server\Model\RequestStorage;
use Mcustiel\Phiremock\Server\Utils\RequestExpectationComparator;
use Mcustiel\Phiremock\Server\Utils\ResponseStrategyLocator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use React\Promise\PromiseInterface;

class SearchRequestAction implements ActionInterface
{
    /** @var ExpectationStorage */
    private $expectationsStorage;
    /** @var RequestExpectationComparator */
    private $comparator;
    /** @var LoggerInterface */
    private $logger;
    /** @var ResponseStrategyLocator */
    private $responseStrategyFactory;
    /** @var RequestStorage */
    private $requestsStorage;
    /** @var bool */
    private $debugMode;

    public function __construct(
        ExpectationStorage $expectationsStorage,
        RequestExpectationComparator $comparator,
        ResponseStrategyLocator $responseStrategyLocator,
        RequestStorage $requestsStorage,
        LoggerInterface $logger,
        bool $debugMode = false
    ) {
        $this->expectationsStorage = $expectationsStorage;
        $this->comparator = $comparator;
        $this->logger = $logger;
        $this->requestsStorage = $requestsStorage;
        $this->responseStrategyFactory = $responseStrategyLocator;
        $this->debugMode = $debugMode;
    }

    public function execute(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface|DelayedResponseInterface|PromiseInterface
    {
        $this->logger->info('Request received: ' . $this->getLoggableRequest($request));
        $this->requestsStorage->addRequest($request);
        $foundExpectation = $this->searchForMatchingExpectation($request);
        if (null === $foundExpectation) {
            return $response->withStatus(404, 'Not Found');
        }
        $response = $this->responseStrategyFactory
            ->getStrategyForExpectation($foundExpectation)
            ->createResponse($foundExpectation, $response, $request);

        if ($response instanceof PromiseInterface) {
            return $response->then(function (ResponseInterface $resolvedResponse) use ($foundExpectation): ResponseInterface|DelayedResponseInterface {
                $this->logger->debug('Responding: ' . $this->getLoggableResponse($resolvedResponse));

                return $this->delayIfRequired($foundExpectation, $resolvedResponse);
            });
        }

        $this->logger->debug('Responding: ' . $this->getLoggableResponse($response));

        return $this->delayIfRequired($foundExpectation, $response);
    }

    private function delayIfRequired(
        Expectation $expectation,
        ResponseInterface $response
    ): ResponseInterface|DelayedResponseInterface {
        $delay = $expectation->getResponse()->getDelayMillis();
        if (null === $delay || $delay->asInt() <= 0) {
            return $response;
        }
        $this->logger->debug(
            'Delaying the response for ' . $delay->asInt() . ' milliseconds'
        );

        return new DelayedResponse($response, $delay->asInt());
    }

    private function searchForMatchingExpectation(ServerRequestInterface $request): ?Expectation
    {
        $lastFound = null;
        foreach ($this->expectationsStorage->listExpectations() as $expectation) {
            $lastFound = $this->getNextMatchingExpectation($lastFound, $request, $expectation);
        }

        return $lastFound;
    }

    private function getNextMatchingExpectation(?Expectation $lastFound, ServerRequestInterface $request, Expectation $expectation): ?Expectation
    {
        if (null === $lastFound || $expectation->getPriority() > $lastFound->getPriority()) {
            if ($this->comparator->equals($request, $expectation)) {
                $lastFound = $expectation;
            }
        }

        return $lastFound;
    }

    private function getLoggableRequest(ServerRequestInterface $request): string
    {
        $body = $request->getBody()->__toString();
        $longBody = '--VERY LONG CONTENTS--';
        $body = isset($body[2000]) ? $longBody : preg_replace('|\s+|', ' ', $body);

        return sprintf(
            '%s: %s || %s',
            $request->getMethod(),
            $request->getUri()->__toString(),
            $body
        );
    }

    private function getLoggableResponse(ResponseInterface $response): string
    {
        if (!$this->debugMode) {
            return (string) $response->getStatusCode();
        }

        $body = $response->getBody()->__toString();

        return sprintf(
            '%d / %s',
            $response->getStatusCode(),
            isset($body[2000]) ? '--VERY LONG CONTENTS--' : preg_replace('|\s+|', ' ', $body)
        );
    }
}
