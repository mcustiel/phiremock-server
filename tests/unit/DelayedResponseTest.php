<?php

use Laminas\Diactoros\Response;
use Mcustiel\Phiremock\Server\Http\DelayedResponse;
use PHPUnit\Framework\TestCase;

class DelayedResponseTest extends TestCase
{
    public function testKeepsTheResponseAndDelay(): void
    {
        $response = new Response();

        $delayedResponse = new DelayedResponse($response, 1500);

        $this->assertSame($response, $delayedResponse->getResponse());
        $this->assertSame(1500, $delayedResponse->getDelayMillis());
    }

    public function testRejectsAZeroDelay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Delay must be greater than 0. Got: 0');

        new DelayedResponse(new Response(), 0);
    }

    public function testRejectsANegativeDelay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Delay must be greater than 0. Got: -1');

        new DelayedResponse(new Response(), -1);
    }
}
