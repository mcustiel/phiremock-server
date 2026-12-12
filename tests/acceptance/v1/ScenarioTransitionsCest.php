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

class ScenarioTransitionsCest
{
    private const SCENARIO_NAME = 'scenario-transitions';
    private const SAVED_STATE   = 'Scenario.SAVED';

    public function _before(AcceptanceTester $I)
    {
        $I->sendDELETE('/__phiremock/expectations');
        $I->sendDELETE('/__phiremock/scenarios');
    }

    public function responseFollowsScenarioStateTransitionTest(AcceptanceTester $I)
    {
        $this->createScenarioExpectations($I);

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('first');

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('second');
    }

    public function clearingScenariosRestoresInitialStateTest(AcceptanceTester $I)
    {
        $this->createScenarioExpectations($I);

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('first');

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('second');

        $I->sendDELETE('/__phiremock/scenarios');
        $I->seeResponseCodeIs(200);

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('first');
    }

    public function resettingServerRestoresInitialScenarioStateTest(AcceptanceTester $I)
    {
        $this->createScenarioExpectations($I);

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('first');

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('second');

        $I->sendPOST('/__phiremock/reset');
        $I->seeResponseCodeIs(200);

        $this->createScenarioExpectations($I);

        $I->sendGET('/scenario/transition');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('first');
    }

    public function settingScenarioStateWithoutNameOrStateIsRejectedTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPUT('/__phiremock/scenarios', ['scenarioState' => self::SAVED_STATE]);
        $I->seeResponseCodeIs(400);
        $I->seeResponseIsJson();

        $I->sendPUT('/__phiremock/scenarios', ['scenarioName' => self::SCENARIO_NAME]);
        $I->seeResponseCodeIs(400);
        $I->seeResponseIsJson();
    }

    private function createScenarioExpectations(AcceptanceTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method' => 'get',
                    'url'    => ['isEqualTo' => '/scenario/transition'],
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'first',
                ],
                'scenarioName'     => self::SCENARIO_NAME,
                'scenarioStateIs'  => 'Scenario.START',
                'newScenarioState' => self::SAVED_STATE,
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method' => 'get',
                    'url'    => ['isEqualTo' => '/scenario/transition'],
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'second',
                ],
                'scenarioName'    => self::SCENARIO_NAME,
                'scenarioStateIs' => self::SAVED_STATE,
            ])
        );
        $I->seeResponseCodeIs(201);
    }
}
