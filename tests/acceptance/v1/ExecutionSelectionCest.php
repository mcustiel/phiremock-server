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

namespace Mcustiel\Phiremock\Server\Tests\V1;

use AcceptanceTester;

class ExecutionSelectionCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->sendDELETE('/__phiremock/expectations');
        $I->sendDELETE('/__phiremock/executions');
    }

    public function countsAndListsOnlyRequestsMatchingTheFilterTest(AcceptanceTester $I)
    {
        $filter = $I->getPhiremockRequest([
            'request' => [
                'url' => ['isEqualTo' => '/selection/requests/alpha'],
            ],
        ]);

        $I->sendGET('/selection/requests/alpha');
        $I->sendGET('/selection/requests/beta');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/__phiremock/executions', $filter);
        $I->seeResponseCodeIs(200);
        $I->seeResponseIsJson();
        $count = json_decode($I->grabResponse(), true);
        $I->assertSame(1, $count['count']);

        $I->sendPUT('/__phiremock/executions', $filter);
        $I->seeResponseCodeIs(200);
        $I->seeResponseIsJson();
        $executions = json_decode($I->grabResponse(), true);
        $I->assertCount(1, $executions);
        $I->assertSame('GET', $executions[0]['method']);
        $I->assertStringContainsString('/selection/requests/alpha', $executions[0]['url']);
        $I->assertStringNotContainsString('/selection/requests/beta', $executions[0]['url']);
    }

    public function listsAllFieldsOfStoredRequestTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method'  => 'post',
                    'url'     => ['isEqualTo' => '/selection/request?source=query'],
                    'headers' => ['X-Selection-Marker' => ['isEqualTo' => 'header-value']],
                ],
                'response' => [
                    'statusCode' => 201,
                    'body'       => 'stored',
                ],
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('X-Selection-Marker', 'header-value');
        $I->haveHttpHeader('Cookie', 'session=cookie-value');
        $I->sendPOST('/selection/request?source=query', 'request-body-payload');
        $I->seeResponseCodeIs(201);
        $I->seeResponseEquals('stored');

        $filter = $I->getPhiremockRequest([
            'request' => [
                'method' => 'post',
                'url'    => ['isEqualTo' => '/selection/request?source=query'],
            ],
        ]);

        $I->sendPUT('/__phiremock/executions', $filter);
        $I->seeResponseCodeIs(200);
        $I->seeResponseIsJson();
        $executions = json_decode($I->grabResponse(), true);
        $I->assertCount(1, $executions);

        $execution = $executions[0];
        $headers   = array_change_key_case($execution['headers'], CASE_LOWER);

        $I->assertSame('POST', $execution['method']);
        $I->assertSame('/selection/request', parse_url($execution['url'], PHP_URL_PATH));
        $I->assertSame('source=query', parse_url($execution['url'], PHP_URL_QUERY));
        $I->assertSame('request-body-payload', $execution['body']);
        $I->assertSame(['header-value'], $headers['x-selection-marker']);
        $I->assertSame(['session' => 'cookie-value'], $execution['cookies']);
    }
}
