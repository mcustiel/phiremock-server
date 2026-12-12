<?php

use Laminas\Diactoros\Request as PsrRequest;
use Laminas\Diactoros\Response as PsrResponse;
use Mcustiel\Phiremock\Factory as PhiremockFactory;
use Mcustiel\Phiremock\Server\Factory\Factory;
use Mcustiel\Phiremock\Server\Utils\AsyncHttpClientInterface;
use Mcustiel\Phiremock\Server\Utils\Config\Config;
use Mcustiel\Phiremock\Server\Utils\Psr18ToAsyncClientAdapter;
use Mcustiel\Phiremock\Server\Utils\ReactHttpClient;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;

class FactoryHttpClientTest extends TestCase
{
    public function testDefaultAsyncClientIsTheAsynchronousReactClient(): void
    {
        $factory = new Factory(new PhiremockFactory(), new Config([Config::DEBUG => false]));

        $asyncClient = $factory->createAsyncHttpClient();

        $this->assertInstanceOf(ReactHttpClient::class, $asyncClient);
        $this->assertInstanceOf(AsyncHttpClientInterface::class, $asyncClient);
        $this->assertSame($asyncClient, $factory->createAsyncHttpClient());
        $this->assertSame($asyncClient, $factory->createHttpClient());
    }

    public function testCustomPsr18HttpClientIsWrappedByTheAdapter(): void
    {
        $expectedResponse = new PsrResponse();
        $psr18Client = $this->createMock(ClientInterface::class);
        $psr18Client->method('sendRequest')->willReturn($expectedResponse);
        $factory = new FactoryWithCustomPsr18Client(
            new PhiremockFactory(),
            new Config([Config::DEBUG => false])
        );
        $factory->httpClient = $psr18Client;

        $asyncClient = $factory->createAsyncHttpClient();

        $this->assertInstanceOf(Psr18ToAsyncClientAdapter::class, $asyncClient);
        $resolved = null;
        $asyncClient->sendRequestAsync(new PsrRequest('http://upstream.test', 'GET'))
            ->then(function ($response) use (&$resolved): void {
                $resolved = $response;
            });
        $this->assertSame($expectedResponse, $resolved);
        $this->assertSame($asyncClient, $factory->createAsyncHttpClient());
    }
}

class FactoryWithCustomPsr18Client extends Factory
{
    /** @var ClientInterface */
    public $httpClient;

    public function createHttpClient(): ClientInterface
    {
        return $this->httpClient;
    }
}
