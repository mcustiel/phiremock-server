<?php

use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Domain\Expectation;
use Mcustiel\Phiremock\Factory as PhiremockFactory;
use Mcustiel\Phiremock\Server\Model\Implementation\ScenarioAutoStorage;
use Mcustiel\Phiremock\Server\Utils\RequestExpectationComparator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class RequestExpectationComparatorTest extends TestCase
{
    public function testFormDataWithArrayValueDoesNotMatch(): void
    {
        $expectation = $this->buildExpectation([
            'version' => '2',
            'on' => [
                'formData' => [
                    'tags' => ['contains' => 'foo'],
                ],
            ],
        ]);
        $request = $this->createRequestWithParsedBody(['tags' => ['foo', 'bar']]);

        $this->assertFalse($this->createComparator()->equals($request, $expectation));
    }

    public function testFormDataWithObjectValueDoesNotMatch(): void
    {
        $expectation = $this->buildExpectation([
            'version' => '2',
            'on' => [
                'formData' => [
                    'tags' => ['contains' => 'foo'],
                ],
            ],
        ]);
        $request = $this->createRequestWithParsedBody(['tags' => (object) ['foo' => 'bar']]);

        $this->assertFalse($this->createComparator()->equals($request, $expectation));
    }

    public function testLegacyFormDataWithArrayValueDoesNotMatch(): void
    {
        $expectation = $this->buildExpectation([
            'request' => [
                'formData' => [
                    'tags' => ['contains' => 'foo'],
                ],
            ],
        ]);
        $request = $this->createRequestWithParsedBody(['tags' => ['foo', 'bar']]);

        $this->assertFalse($this->createComparator()->equals($request, $expectation));
    }

    public function testJsonPathWithArrayValueDoesNotMatch(): void
    {
        $expectation = $this->buildExpectation([
            'version' => '2',
            'on' => [
                'jsonPath' => [
                    'user.tags' => ['contains' => 'foo'],
                ],
            ],
        ]);
        $request = $this->createRequestWithJsonBody([
            'user' => [
                'tags' => ['foo', 'bar'],
            ],
        ]);

        $this->assertFalse($this->createComparator()->equals($request, $expectation));
    }

    public function testJsonPathWithJsonObjectMatcherStillMatchesArrayValue(): void
    {
        $expectation = $this->buildExpectation([
            'version' => '2',
            'on' => [
                'jsonPath' => [
                    'user.tags' => ['isSameJsonObject' => '{"a":1}'],
                ],
            ],
        ]);
        $request = $this->createRequestWithJsonBody([
            'user' => [
                'tags' => ['a' => 1],
            ],
        ]);

        $this->assertTrue($this->createComparator()->equals($request, $expectation));
    }

    private function createComparator(): RequestExpectationComparator
    {
        return new RequestExpectationComparator(new ScenarioAutoStorage(), new NullLogger());
    }

    private function buildExpectation(array $expectationArray): Expectation
    {
        return (new PhiremockFactory())
            ->createArrayToExpectationConverterLocator()
            ->locate($expectationArray)
            ->convert($expectationArray);
    }

    private function createRequestWithParsedBody(array $parsedBody): ServerRequest
    {
        return new ServerRequest(
            [],
            [],
            '/test',
            'POST',
            new StringStream(''),
            [],
            [],
            [],
            $parsedBody
        );
    }

    private function createRequestWithJsonBody(array $body): ServerRequest
    {
        return new ServerRequest(
            [],
            [],
            '/test',
            'POST',
            new StringStream(json_encode($body)),
            ['Content-Type' => ['application/json']]
        );
    }
}
