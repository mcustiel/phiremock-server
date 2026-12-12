<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Factory as PhiremockFactory;
use Mcustiel\Phiremock\Server\Actions\SearchRequestAction;
use Mcustiel\Phiremock\Server\Model\ExpectationStorage;
use Mcustiel\Phiremock\Server\Model\RequestStorage;
use Mcustiel\Phiremock\Server\Utils\RequestExpectationComparator;
use Mcustiel\Phiremock\Server\Utils\ResponseStrategyLocator;
use Mcustiel\Phiremock\Server\Utils\Strategies\ResponseStrategyInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

class SearchRequestActionLoggingTest extends TestCase
{
    public function testDoesNotReadResponseBodyWhenDebugModeIsDisabled(): void
    {
        $response = new Response(
            new class('body') extends StringStream {
                public function __toString(): string
                {
                    throw new \RuntimeException('Response body must not be read');
                }
            }
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('debug')
            ->with($this->stringContains('200'));

        $result = $this->createAction(false, $response, $logger)
            ->execute($this->createServerRequest(), new Response());

        $this->assertSame($response, $result);
    }

    public function testLogsResponseBodyWhenDebugModeIsEnabled(): void
    {
        $response = new Response(new StringStream('hello'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('debug')
            ->with($this->stringContains('hello'));

        $result = $this->createAction(true, $response, $logger)
            ->execute($this->createServerRequest(), new Response());

        $this->assertSame($response, $result);
    }

    private function createAction(
        bool $debugMode,
        ResponseInterface $strategyResponse,
        LoggerInterface $logger
    ): SearchRequestAction {
        $expectation = (new PhiremockFactory())
            ->createArrayToExpectationConverterLocator()
            ->locate(['version' => '2'])
            ->convert([
                'version' => '2',
                'on' => [
                    'url' => ['isEqualTo' => '/test'],
                ],
                'then' => [
                    'response' => [
                        'statusCode' => 200,
                        'body' => 'ok',
                    ],
                ],
            ]);

        $expectationsStorage = $this->createMock(ExpectationStorage::class);
        $expectationsStorage->method('listExpectations')->willReturn([$expectation]);

        $comparator = $this->createMock(RequestExpectationComparator::class);
        $comparator->method('equals')->willReturn(true);

        $strategy = $this->createMock(ResponseStrategyInterface::class);
        $strategy->method('createResponse')->willReturn($strategyResponse);

        $strategyLocator = $this->createMock(ResponseStrategyLocator::class);
        $strategyLocator->method('getStrategyForExpectation')->willReturn($strategy);

        return new SearchRequestAction(
            $expectationsStorage,
            $comparator,
            $strategyLocator,
            $this->createMock(RequestStorage::class),
            $logger,
            $debugMode
        );
    }

    private function createServerRequest(): ServerRequest
    {
        return new ServerRequest([], [], '/test', 'GET', new StringStream(''));
    }
}
