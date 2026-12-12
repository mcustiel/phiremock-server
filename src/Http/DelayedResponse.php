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

namespace Mcustiel\Phiremock\Server\Http;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

class DelayedResponse implements DelayedResponseInterface
{
    /** @var ResponseInterface */
    private $response;

    /** @var int */
    private $delayMillis;

    public function __construct(ResponseInterface $response, int $delayMillis)
    {
        $this->ensureIsValidDelay($delayMillis);
        $this->response = $response;
        $this->delayMillis = $delayMillis;
    }

    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }

    public function getDelayMillis(): int
    {
        return $this->delayMillis;
    }

    /** @throws InvalidArgumentException */
    private function ensureIsValidDelay(int $delayMillis): void
    {
        if ($delayMillis <= 0) {
            throw new InvalidArgumentException(
                sprintf('Delay must be greater than 0. Got: %d', $delayMillis)
            );
        }
    }
}
