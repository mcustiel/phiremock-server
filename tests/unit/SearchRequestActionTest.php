<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;

class SearchRequestActionTest extends TestCase
{
    /** @var ExpectationStorage&MockObject */
    private $expectationsStorage;
    /** @var RequestStorage&MockObject */
    private $requestsStorage;
    /** @var RequestExpectationComparator&MockObject */
    private $comparator;
    /** @var ResponseStrategyLocator&MockObject */
    private $responseStrategyLocator;
    /** @var ResponseStrategyInterface&MockObject */
    private $responseStrategy;
    /** @var ResponseInterface */
    private $builtResponse;
    /** @var ServerRequestInterface */
    private $request;

    protected function setUp(): void
    {
        $this->expectationsStorage = $this->createMock(ExpectationStorage::class);
        $this->requestsStorage = $this->createMock(RequestStorage::class);
        $this->comparator = $this->getMockBuilder(RequestExpectationComparator::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['equals'])
            ->getMock();
        $this->responseStrategyLocator = $this->getMockBuilder(ResponseStrategyLocator::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStrategyForExpectation'])
            ->getMock();
        $this->responseStrategy = $this->createMock(ResponseStrategyInterface::class);
        $this->builtResponse = new Response();
        $this->request = new ServerRequest([], [], '/the/request/url', 'GET');

        $this->comparator->method('equals')->willReturn(true);
        $this->responseStrategyLocator->method('getStrategyForExpectation')
            ->willReturn($this->responseStrategy);
        $this->responseStrategy->expects($this->once())
            ->method('createResponse')
            ->with($this->anything(), $this->anything(), $this->request)
            ->willReturn($this->builtResponse);
        $this->requestsStorage->expects($this->once())
            ->method('addRequest')
            ->with($this->request);
    }

    public function testReturnsADelayedResponseWhenTheExpectationHasAPositiveDelay(): void
    {
        $this->givenExpectationIsStored(new HttpResponse(null, null, null, new Delay(250)));

        $result = $this->createAction()->execute($this->request, new Response());

        $this->assertInstanceOf(DelayedResponse::class, $result);
        $this->assertSame($this->builtResponse, $result->getResponse());
        $this->assertSame(250, $result->getDelayMillis());
    }

    public function testReturnsTheBuiltResponseWhenTheExpectationHasNoDelay(): void
    {
        $this->givenExpectationIsStored(new HttpResponse());

        $result = $this->createAction()->execute($this->request, new Response());

        $this->assertSame($this->builtResponse, $result);
        $this->assertNotInstanceOf(DelayedResponse::class, $result);
    }

    public function testReturnsTheBuiltResponseWhenTheExpectationDelayIsZero(): void
    {
        $this->givenExpectationIsStored(new HttpResponse(null, null, null, new Delay(0)));

        $result = $this->createAction()->execute($this->request, new Response());

        $this->assertSame($this->builtResponse, $result);
        $this->assertNotInstanceOf(DelayedResponse::class, $result);
    }

    private function givenExpectationIsStored(HttpResponse $response): void
    {
        $expectation = new Expectation(new Conditions(), $response);
        $this->expectationsStorage->method('listExpectations')->willReturn([$expectation]);
    }

    private function createAction(): SearchRequestAction
    {
        return new SearchRequestAction(
            $this->expectationsStorage,
            $this->comparator,
            $this->responseStrategyLocator,
            $this->requestsStorage,
            new NullLogger()
        );
    }
}
