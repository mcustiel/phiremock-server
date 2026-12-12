<?php

use Laminas\Diactoros\Request as PsrRequest;
use Mcustiel\Phiremock\Server\Utils\ReactBrowserFactory;
use Mcustiel\Phiremock\Server\Utils\ReactHttpClient;
use PHPUnit\Framework\TestCase;
use React\EventLoop\LoopInterface;
use React\EventLoop\StreamSelectLoop;
use React\EventLoop\TimerInterface;
use React\Http\Browser;

/**
 * Locks in the timeout bounds of the default proxy client.
 *
 * The proxy used to rely on Guzzle, whose default client had an unbounded
 * request timeout. Proxy requests now go through the ReactPHP Browser, so the
 * request and connect timeouts are verified there instead.
 */
class ReactBrowserTimeoutTest extends TestCase
{
    public function testDefaultBrowserBoundsRequestAndConnectTimeouts(): void
    {
        $loop = new ReactBrowserTimeoutRecordingLoop();
        $browser = ReactBrowserFactory::create($loop);

        $promise = $browser->request('GET', 'http://127.0.0.1:1/');
        $promise->cancel();

        // The request transaction and the connection guard each schedule a
        // timer, so at least two bounds must be registered.
        $this->assertGreaterThanOrEqual(2, \count($loop->timerIntervals));
        foreach ($loop->timerIntervals as $interval) {
            $this->assertGreaterThan(0, $interval);
            $this->assertTrue(is_finite($interval));
        }
    }

    public function testExplicitlySuppliedBrowserIsUsedUnchanged(): void
    {
        $loop = new ReactBrowserTimeoutRecordingLoop();
        $browser = (new Browser(null, $loop))->withTimeout(7.0);
        $client = new ReactHttpClient($browser);

        $request = new PsrRequest('http://127.0.0.1:1/', 'GET');
        $promise = $client->sendRequestAsync($request);
        $promise->cancel();

        $this->assertContains(7.0, $loop->timerIntervals);
    }
}

/**
 * Records the intervals of the timers scheduled on the loop so that tests can
 * assert the timeouts applied by the Browser and its connector.
 */
class ReactBrowserTimeoutRecordingLoop implements LoopInterface
{
    /** @var float[] */
    public $timerIntervals = [];

    /** @var StreamSelectLoop */
    private $loop;

    public function __construct()
    {
        $this->loop = new StreamSelectLoop();
    }

    public function addReadStream($stream, $listener): void
    {
        $this->loop->addReadStream($stream, $listener);
    }

    public function addWriteStream($stream, $listener): void
    {
        $this->loop->addWriteStream($stream, $listener);
    }

    public function removeReadStream($stream): void
    {
        $this->loop->removeReadStream($stream);
    }

    public function removeWriteStream($stream): void
    {
        $this->loop->removeWriteStream($stream);
    }

    public function addTimer($interval, $callback): TimerInterface
    {
        $this->timerIntervals[] = (float) $interval;

        return $this->loop->addTimer($interval, $callback);
    }

    public function addPeriodicTimer($interval, $callback): TimerInterface
    {
        return $this->loop->addPeriodicTimer($interval, $callback);
    }

    public function cancelTimer(TimerInterface $timer): void
    {
        $this->loop->cancelTimer($timer);
    }

    public function futureTick($listener): void
    {
        $this->loop->futureTick($listener);
    }

    public function addSignal($signal, $listener): void
    {
        $this->loop->addSignal($signal, $listener);
    }

    public function removeSignal($signal, $listener): void
    {
        $this->loop->removeSignal($signal, $listener);
    }

    public function run(): void
    {
        $this->loop->run();
    }

    public function stop(): void
    {
        $this->loop->stop();
    }
}
