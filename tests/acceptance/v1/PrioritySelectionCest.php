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

class PrioritySelectionCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->sendDELETE('/__phiremock/expectations');
    }

    public function firstCreatedExpectationWinsForEqualPriorityTest(AcceptanceTester $I)
    {
        $this->createExpectation($I, ['isEqualTo' => '/selection/priority/equal'], 'first-created', 5);
        $this->createExpectation($I, ['isEqualTo' => '/selection/priority/equal'], 'second-created', 5);

        $I->sendGET('/selection/priority/equal');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('first-created');
    }

    public function higherPriorityExpectationWinsOverCatchAllTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request'  => [],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'catch-all',
                ],
                'priority' => 1,
            ])
        );
        $I->seeResponseCodeIs(201);

        $this->createExpectation($I, ['isEqualTo' => '/selection/priority/specific'], 'high-priority', 10);

        $I->sendGET('/selection/priority/specific');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('high-priority');

        $I->sendGET('/selection/priority/other');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('catch-all');
    }

    private function createExpectation(AcceptanceTester $I, array $urlCondition, string $body, int $priority): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method' => 'get',
                    'url'    => $urlCondition,
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => $body,
                ],
                'priority' => $priority,
            ])
        );
        $I->seeResponseCodeIs(201);
    }
}
