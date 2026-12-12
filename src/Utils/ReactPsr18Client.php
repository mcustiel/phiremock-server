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
use Psr\Http\Message\ResponseInterface;
use React\EventLoop\LoopInterface;
use React\EventLoop\StreamSelectLoop;
use React\Http\Browser;
use RuntimeException;
use Throwable;

/**
 * Blocking PSR-18 client built on top of the ReactPHP Browser.
 *
 * It drives a dedicated event loop so it never stops the loop used by the
 * server. This is only used for compatibility with synchronous PSR-18 callers.
 */
class ReactPsr18Client implements ClientInterface
{
    /** @var Browser */
    private $browser;

    /** @var LoopInterface */
    private $loop;

    public function __construct(?Browser $browser = null, ?LoopInterface $loop = null)
    {
        $this->loop = $loop ?? new StreamSelectLoop();
        $this->browser = $browser ?? ReactBrowserFactory::create($this->loop);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $response = null;
        $error = null;
        $settled = false;

        ReactBrowserFactory::send($this->browser, $request)->then(
            function (ResponseInterface $value) use (&$response, &$settled): void {
                $response = $value;
                $settled = true;
                $this->loop->stop();
            },
            function (Throwable $reason) use (&$error, &$settled): void {
                $error = $reason;
                $settled = true;
                $this->loop->stop();
            }
        );

        // A promise could settle synchronously (for example, an invalid URL),
        // so the loop must only run while the request is still pending.
        if (!$settled) {
            $this->loop->run();
        }

        if ($error !== null) {
            throw $error;
        }

        if ($response === null) {
            throw new RuntimeException('The HTTP request did not resolve with a response');
        }

        return $response;
    }
}
