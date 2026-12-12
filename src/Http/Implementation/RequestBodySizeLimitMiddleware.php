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

namespace Mcustiel\Phiremock\Server\Http\Implementation;

use Laminas\Diactoros\Response;
use Mcustiel\Phiremock\Common\StringStream;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

class RequestBodySizeLimitMiddleware
{
    /** @var int */
    private $sizeLimit;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(int $sizeLimit, LoggerInterface $logger)
    {
        $this->sizeLimit = $sizeLimit;
        $this->logger = $logger;
    }

    public function __invoke(ServerRequestInterface $request, callable $next)
    {
        $contentLength = $request->getHeaderLine('Content-Length');

        if ($this->declaredBodySizeExceedsLimit($contentLength)) {
            $this->logger->warning(
                sprintf(
                    'Request body rejected: declared Content-Length %s exceeds the configured limit of %d bytes',
                    $contentLength,
                    $this->sizeLimit
                )
            );

            return new Response(
                new StringStream(json_encode(['error' => 'Request body exceeds the configured size limit'])),
                413,
                ['Content-Type' => 'application/json', 'Connection' => 'close']
            );
        }

        return $next($request);
    }

    private function declaredBodySizeExceedsLimit(string $contentLength): bool
    {
        if (preg_match('/^[0-9]+$/', $contentLength) !== 1) {
            return false;
        }

        return (int) $contentLength > $this->sizeLimit;
    }
}
