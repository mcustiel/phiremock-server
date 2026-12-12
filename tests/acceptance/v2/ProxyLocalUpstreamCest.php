<?php

/**
 * This file is part of phiremock-codeception-extension.
 *
 * phiremock-codeception-extension is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * phiremock-codeception-extension is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with phiremock-codeception-extension.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace Mcustiel\Phiremock\Server\Tests\V2;

use AcceptanceTester;
use Codeception\Configuration;
use RuntimeException;
use Symfony\Component\Process\Process;

class ProxyLocalUpstreamCest
{
    private const UPSTREAM_HOST = '127.0.0.1';
    private const UPSTREAM_PORT = 18891;
    private const UPSTREAM_STARTUP_TIMEOUT_SECONDS = 5.0;

    /** @var Process|null */
    private $upstream;

    public function _before(AcceptanceTester $I): void
    {
        $I->startFollowingRedirects();
        $I->sendDELETE('/__phiremock/expectations');

        $router = Configuration::dataDir() . 'proxy_upstream/router.php';
        $this->upstream = new Process(
            [PHP_BINARY, '-S', self::UPSTREAM_HOST . ':' . self::UPSTREAM_PORT, $router]
        );
        $this->upstream->setTimeout(null);
        $this->upstream->start();

        $this->waitForUpstreamToBeReady();
    }

    public function _after(AcceptanceTester $I): void
    {
        if ($this->upstream !== null) {
            $this->upstream->stop(5);
        }
    }

    public function forwardPostRequestToLocalUpstreamTest(AcceptanceTester $I): void
    {
        $I->wantTo('proxy a post request to a local upstream and verify what the upstream received');

        $upstreamPath = '/upstream/echo';
        $upstreamQuery = 'forwarded=yes';
        $probeHeader = 'local-proxy-probe';
        $requestBody = 'body sent through the phiremock proxy';

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method' => 'post',
                    'url'    => ['isEqualTo' => '/proxy-local-upstream'],
                ],
                'proxyTo' => sprintf(
                    'http://%s:%d%s?%s',
                    self::UPSTREAM_HOST,
                    self::UPSTREAM_PORT,
                    $upstreamPath,
                    $upstreamQuery
                ),
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->haveHttpHeader('Content-Type', 'text/plain');
        $I->haveHttpHeader('X-Upstream-Probe', $probeHeader);
        $I->sendPOST('/proxy-local-upstream', $requestBody);

        $I->seeResponseCodeIs(200);
        $I->seeResponseIsJson();
        $I->seeHttpHeader('X-Upstream-Fixture', 'local');

        $observed = json_decode($I->grabResponse(), true);
        $I->assertIsArray($observed);
        $I->assertSame('local-proxy-fixture', $observed['upstream']);
        $I->assertSame('POST', $observed['method']);
        $I->assertSame($upstreamPath, $observed['path']);
        $I->assertSame($upstreamQuery, $observed['query']);
        $I->assertSame($probeHeader, $observed['headers']['X-Upstream-Probe']);
        $I->assertSame('text/plain', $observed['headers']['Content-Type']);
        $I->assertSame($requestBody, $observed['body']);
    }

    public function returnUpstreamNotFoundResponseTest(AcceptanceTester $I): void
    {
        $I->wantTo('return the upstream not found response to the caller instead of converting it to a server error');

        $upstreamPath = '/upstream/missing';
        $expectedBody = '{"error":"upstream resource not found","fixture":"local-missing"}';

        $this->createProxyExpectation($I, '/proxy-local-upstream-missing', $upstreamPath);

        $I->sendGET('/proxy-local-upstream-missing');

        $I->seeResponseCodeIs(404);
        $I->seeHttpHeader('Content-Type', 'application/json');
        $I->seeHttpHeader('X-Upstream-Fixture', 'local-missing');
        $I->seeResponseEquals($expectedBody);
    }

    public function doNotFollowUpstreamRedirectTest(AcceptanceTester $I): void
    {
        $I->wantTo('return the upstream redirect to the caller without following it');

        $upstreamPath = '/upstream/redirect';
        $expectedLocation = '/upstream/redirect-target';
        $redirectTargetBody = '{"fixture":"local-redirect-target"}';

        $this->createProxyExpectation($I, '/proxy-local-upstream-redirect', $upstreamPath);

        $I->stopFollowingRedirects();
        $I->sendGET('/proxy-local-upstream-redirect');

        $I->seeResponseCodeIs(302);
        $I->seeHttpHeader('Location', $expectedLocation);

        $responseBody = $I->grabResponse();
        $I->assertNotSame(
            $redirectTargetBody,
            $responseBody,
            'The proxy must not return the redirect target body'
        );
        $I->assertStringNotContainsString(
            'local-redirect-target',
            $responseBody,
            'The proxy must not return the redirect target body'
        );
    }

    private function createProxyExpectation(
        AcceptanceTester $I,
        string $mockPath,
        string $upstreamPath
    ): void {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method' => 'get',
                    'url'    => ['isEqualTo' => $mockPath],
                ],
                'proxyTo' => sprintf(
                    'http://%s:%d%s',
                    self::UPSTREAM_HOST,
                    self::UPSTREAM_PORT,
                    $upstreamPath
                ),
            ])
        );
        $I->seeResponseCodeIs(201);
    }

    private function waitForUpstreamToBeReady(): void
    {
        $deadline = microtime(true) + self::UPSTREAM_STARTUP_TIMEOUT_SECONDS;

        while (microtime(true) < $deadline) {
            if (!$this->upstream->isRunning()) {
                break;
            }

            $socket = @fsockopen(self::UPSTREAM_HOST, self::UPSTREAM_PORT, $errorCode, $errorMessage, 0.1);
            if (\is_resource($socket)) {
                fclose($socket);

                return;
            }

            usleep(25000);
        }

        $commandLine = $this->upstream->getCommandLine();
        $errorOutput = $this->upstream->getErrorOutput();
        $this->upstream->stop(2);

        throw new RuntimeException(
            sprintf(
                'Local upstream fixture did not become ready on %s:%d. Command: %s. Error output: %s',
                self::UPSTREAM_HOST,
                self::UPSTREAM_PORT,
                $commandLine,
                $errorOutput
            )
        );
    }
}
