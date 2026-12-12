<?php
/**
 * This file is part of Phiremock.
 *
 * Phiremock is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Phiremock is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Phiremock.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace Mcustiel\Phiremock\Server\Utils;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use React\Promise\PromiseInterface;
use function React\Promise\reject;
use function React\Promise\resolve;
use Throwable;

/**
 * Adapts any PSR-18 client to the asynchronous proxy client interface.
 *
 * The wrapped client is synchronous, so a custom factory override may still
 * block the event loop while its request is in progress. This adapter exists
 * to keep those factory overrides working.
 */
class Psr18ToAsyncClientAdapter implements AsyncHttpClientInterface
{
    /** @var ClientInterface */
    private $client;

    public function __construct(ClientInterface $client)
    {
        $this->client = $client;
    }

    public function sendRequestAsync(RequestInterface $request): PromiseInterface
    {
        try {
            return resolve($this->client->sendRequest($request));
        } catch (Throwable $error) {
            return reject($error);
        }
    }
}
