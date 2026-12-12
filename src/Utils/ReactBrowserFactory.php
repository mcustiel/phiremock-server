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

use Psr\Http\Message\RequestInterface;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Http\Browser;
use React\Promise\PromiseInterface;
use React\Socket\Connector;

/**
 * Centralizes the ReactPHP Browser configuration and request mapping used by
 * the proxy clients.
 */
final class ReactBrowserFactory
{
    private const CONNECT_TIMEOUT_SECONDS = 10.0;
    private const REQUEST_TIMEOUT_SECONDS = 30.0;

    private const OMITTED_REQUEST_HEADERS = [
        'connection',
        'keep-alive',
        'proxy-authenticate',
        'proxy-authorization',
        'te',
        'trailer',
        'transfer-encoding',
        'upgrade',
        'host',
        'content-length',
    ];

    public static function create(?LoopInterface $loop = null): Browser
    {
        $loop = $loop ?? Loop::get();
        $connector = new Connector(['timeout' => self::CONNECT_TIMEOUT_SECONDS], $loop);

        return (new Browser($connector, $loop))
            ->withTimeout(self::REQUEST_TIMEOUT_SECONDS)
            ->withFollowRedirects(false)
            ->withRejectErrorResponse(false);
    }

    /**
     * @return PromiseInterface resolves with a Psr\Http\Message\ResponseInterface
     */
    public static function send(Browser $browser, RequestInterface $request): PromiseInterface
    {
        return $browser->request(
            $request->getMethod(),
            (string) $request->getUri(),
            self::getForwardableHeaders($request),
            (string) $request->getBody()
        );
    }

    private static function getForwardableHeaders(RequestInterface $request): array
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            if (!\in_array(\strtolower($name), self::OMITTED_REQUEST_HEADERS, true)) {
                $headers[$name] = $values;
            }
        }

        return $headers;
    }
}
