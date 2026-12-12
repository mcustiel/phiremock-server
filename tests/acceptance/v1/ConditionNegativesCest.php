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

class ConditionNegativesCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->sendDELETE('/__phiremock/expectations');
    }

    public function urlConditionDoesNotMatchOtherQueryStringsOrPathsTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'url' => ['isEqualTo' => '/expected?x=1'],
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'url-matched',
                ],
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->sendGET('/expected?x=1');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('url-matched');

        $I->sendGET('/expected');
        $I->seeResponseCodeIs(404);
        $I->dontSeeResponseContains('url-matched');

        $I->sendGET('/expected?x=2');
        $I->seeResponseCodeIs(404);
        $I->dontSeeResponseContains('url-matched');
    }

    public function methodConditionDoesNotMatchOtherMethodsTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'method' => 'get',
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'method-matched',
                ],
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->sendGET('/condition/method');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('method-matched');

        $I->sendPOST('/condition/method');
        $I->seeResponseCodeIs(404);
        $I->dontSeeResponseContains('method-matched');
    }

    public function bodyConditionDoesNotMatchOtherContentTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'body' => ['isEqualTo' => 'potato'],
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'body-matched',
                ],
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->sendPOST('/condition/body', 'potato');
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('body-matched');

        $I->sendPOST('/condition/body', 'tomato');
        $I->seeResponseCodeIs(404);
        $I->dontSeeResponseContains('body-matched');
    }

    public function formDataConditionDoesNotMatchMissingOrDifferentFieldsTest(AcceptanceTester $I)
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/__phiremock/expectations',
            $I->getPhiremockRequest([
                'request' => [
                    'headers'  => ['Content-Type' => ['isEqualTo' => 'application/x-www-form-urlencoded']],
                    'formData' => ['name' => ['isEqualTo' => 'potato']],
                ],
                'response' => [
                    'statusCode' => 200,
                    'body'       => 'form-matched',
                ],
            ])
        );
        $I->seeResponseCodeIs(201);

        $I->haveHttpHeader('Content-Type', 'application/x-www-form-urlencoded');
        $I->sendPOST('/condition/form', ['name' => 'potato']);
        $I->seeResponseCodeIs(200);
        $I->seeResponseEquals('form-matched');

        $I->sendPOST('/condition/form', ['other' => 'potato']);
        $I->seeResponseCodeIs(404);
        $I->dontSeeResponseContains('form-matched');

        $I->sendPOST('/condition/form', ['name' => 'tomato']);
        $I->seeResponseCodeIs(404);
        $I->dontSeeResponseContains('form-matched');
    }
}
