<?php

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Common\StringStream;
use Mcustiel\Phiremock\Factory as PhiremockFactory;
use Mcustiel\Phiremock\Server\Actions\ListRequestsAction;
use Mcustiel\Phiremock\Server\Model\Implementation\RequestAutoStorage;
use Mcustiel\Phiremock\Server\Model\Implementation\ScenarioAutoStorage;
use Mcustiel\Phiremock\Server\Utils\RequestExpectationComparator;
use Mcustiel\Phiremock\Server\Utils\RequestToExpectationMapper;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ListRequestsActionTest extends TestCase
{
    public function testListRequestsReturnsValidJsonForInvalidUtf8Body(): void
    {
        $factory = new PhiremockFactory();
        $storage = new RequestAutoStorage();
        $storage->addRequest(
            new ServerRequest(
                [],
                [],
                '/binary',
                'GET',
                new StringStream("\xB1\x31")
            )
        );

        $action = new ListRequestsAction(
            new RequestToExpectationMapper(
                $factory->createArrayToExpectationConverterLocator(),
                new NullLogger()
            ),
            $storage,
            new RequestExpectationComparator(new ScenarioAutoStorage(), new NullLogger()),
            new NullLogger()
        );

        $response = $action->execute(
            new ServerRequest([], [], '/__phiremock/executions', 'PUT'),
            new Response()
        );

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertIsArray($decoded);
        $this->assertCount(1, $decoded);
        $this->assertSame('/binary', $decoded[0]['url']);
        $this->assertIsString($decoded[0]['body']);
        $this->assertNotSame('', $decoded[0]['body']);
    }
}
