<?php

use GuzzleHttp\Client as GuzzleClient;
use Mcustiel\Phiremock\Server\Utils\GuzzlePsr18Client;
use PHPUnit\Framework\TestCase;

class GuzzlePsr18ClientTimeoutTest extends TestCase
{
    public function testDefaultClientHasBoundedTimeouts(): void
    {
        $client = $this->underlyingClientOf(new GuzzlePsr18Client());

        $this->assertTimeoutIsBounded($client->getConfig('timeout'));
        $this->assertTimeoutIsBounded($client->getConfig('connect_timeout'));
    }

    public function testExplicitlySuppliedClientIsUsedUnchanged(): void
    {
        $injected = new GuzzleClient([
            'allow_redirects' => false,
            'timeout'         => 7,
            'connect_timeout' => 3,
        ]);

        $client = $this->underlyingClientOf(new GuzzlePsr18Client($injected));

        $this->assertSame($injected, $client);
        $this->assertSame(7, $client->getConfig('timeout'));
        $this->assertSame(3, $client->getConfig('connect_timeout'));
    }

    private function underlyingClientOf(GuzzlePsr18Client $psr18Client): GuzzleClient
    {
        $property = new ReflectionProperty(GuzzlePsr18Client::class, 'client');

        return $property->getValue($psr18Client);
    }

    private function assertTimeoutIsBounded($timeout): void
    {
        $this->assertIsInt($timeout);
        $this->assertGreaterThan(0, $timeout);
    }
}
