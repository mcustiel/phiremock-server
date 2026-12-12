<?php

use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Factory as PhiremockFactory;
use Mcustiel\Phiremock\Server\Utils\RequestToExpectationMapper;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class RequestToExpectationMapperTest extends TestCase
{
    public function testMapsBase64EncodedExpectation(): void
    {
        $expectation = $this->createMapper()->map(
            $this->createBase64Request('base64')
        );

        $this->assertSame(
            '/the/request/url',
            $expectation->getRequest()->getUrl()->getValue()->get()
        );
    }

    public function testMapsBase64EncodedExpectationWithCaseInsensitiveHeaderValue(): void
    {
        $expectation = $this->createMapper()->map(
            $this->createBase64Request('BaSe64')
        );

        $this->assertSame(
            '/the/request/url',
            $expectation->getRequest()->getUrl()->getValue()->get()
        );
    }

    private function createMapper(): RequestToExpectationMapper
    {
        return new RequestToExpectationMapper(
            (new PhiremockFactory())->createArrayToExpectationConverterLocator(),
            new NullLogger()
        );
    }

    private function createBase64Request(string $contentEncoding): ServerRequest
    {
        $expectation = [
            'request' => [
                'url' => ['isEqualTo' => '/the/request/url'],
            ],
            'response' => [
                'statusCode' => 201,
            ],
        ];

        return new ServerRequest(
            [],
            [],
            '/__phiremock/expectations',
            'POST',
            new StringStream(base64_encode(json_encode($expectation))),
            ['Content-Encoding' => [$contentEncoding]]
        );
    }
}
