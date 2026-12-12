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

namespace Mcustiel\Phiremock\Server\Utils;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class GuzzlePsr18Client implements ClientInterface
{
    /** @var GuzzleClientInterface */
    private $client;

    public function __construct(?GuzzleClientInterface $client = null)
    {
        $this->client = $client ?? new GuzzleClient(['allow_redirects' => false]);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        // send() with explicit options mirrors Guzzle's PSR-18 sendRequest() while
        // remaining compatible with Guzzle 6, which has no sendRequest() method.
        return $this->client->send($request, [
            'http_errors'     => false,
            'allow_redirects' => false,
        ]);
    }
}
