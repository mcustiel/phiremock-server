<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Domain\Conditions;
use Mcustiel\Phiremock\Domain\Expectation;
use Mcustiel\Phiremock\Domain\HttpResponse;
use Mcustiel\Phiremock\Domain\Options\Delay;
use Mcustiel\Phiremock\Server\Actions\SearchRequestAction;
use Mcustiel\Phiremock\Server\Http\DelayedResponse;
use Mcustiel\Phiremock\Server\Model\ExpectationStorage;
use Mcustiel\Phiremock\Server\Model\RequestStorage;
use Mcustiel\Phiremock\Server\Utils\RequestExpectationComparator;
use Mcustiel\Phiremock\Server\Utils\ResponseStrategyLocator;
use Mcustiel\Phiremock\Server\Utils\Strategies\ResponseStrategyInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;

class SearchRequestActionAsyncTest extends TestCase
{
    public function testLogsAndAppliesDelayWhenTheStrategyPromiseResolves(): void
    {
        $builtResponse = new Response(new StringStream('proxied'));
        $deferred = new Deferred();
        $expectation = new Expectation(
            new Conditions(),
            new HttpResponse(null, null, null, new Delay(250))
        );

        $expectationsStorage = $this->createMock(ExpectationStorage::class);
        $expectationsStorage->method('listExpectations')->willReturn([$expectation]);
        $comparator = $this->createMock(RequestExpectationComparator::class);
        $comparator->method('equals')->willReturn(true);
        $strategy = $this->createMock(ResponseStrategyInterface::class);
        $strategy->method('createResponse')->willReturn($deferred->promise());
        $strategyLocator = $this->createMock(ResponseStrategyLocator::class);
        $strategyLocator->method('getStrategyForExpectation')->willReturn($strategy);
        $logger = $this->createMock(LoggerInterface::class);
        $debugMessages = [];
        $logger->method('debug')->willReturnCallback(function (string $message) use (&$debugMessages): void {
            $debugMessages[] = $message;
        });

        $action = new SearchRequestAction(
            $expectationsStorage,
            $comparator,
            $strategyLocator,
            $this->createMock(RequestStorage::class),
            $logger,
            true
        );
        $request = new ServerRequest([], [], '/the/request/url', 'GET');

        $result = $action->execute($request, new Response());

        $this->assertInstanceOf(PromiseInterface::class, $result);
        $resolved = null;
        $result->then(function ($value) use (&$resolved): void {
            $resolved = $value;
        });
        $this->assertNull($resolved);
        $this->assertSame([], $debugMessages);

        $deferred->resolve($builtResponse);

        $this->assertInstanceOf(DelayedResponse::class, $resolved);
        $this->assertSame($builtResponse, $resolved->getResponse());
        $this->assertSame(250, $resolved->getDelayMillis());
        $this->assertNotEmpty(
            array_filter($debugMessages, function (string $message): bool {
                return str_contains($message, 'proxied');
            })
        );
    }
}
