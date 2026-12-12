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

namespace Mcustiel\Codeception\Extensions;

use Codeception\Event\SuiteEvent;
use Codeception\Events;
use Codeception\Module;
use RuntimeException;
use Symfony\Component\Process\Process;

class ServerControl extends \Codeception\Extension
{
    private const EXPECTATIONS_DIR = __DIR__ . '/../../acceptance/_data/expectations';
    private const READINESS_PATH = '/__phiremock/expectations';
    private const READINESS_TIMEOUT_SECONDS = 10.0;
    private const READINESS_POLL_INTERVAL_MICROSECONDS = 100000;

    public static $events = [
        Events::SUITE_BEFORE => 'suiteBefore',
        Events::SUITE_AFTER  => 'suiteAfter',
    ];

    /** @var Process|null */
    private $application;

    public function suiteBefore(SuiteEvent $event): void
    {
        $this->writeln('Starting Phiremock server');

        $baseUrl = $this->getConfiguredBaseUrl($event);
        $this->ensureNoServerIsAlreadyResponding($baseUrl);

        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

        $commandLine = [
            $isWindows ? PHP_BINARY : 'exec',
            './bin/phiremock',
            '-d',
            '-e',
            self::EXPECTATIONS_DIR,
            '>',
            codecept_log_dir('phiremock.log'),
            '2>&1',
        ];

        $this->application = Process::fromShellCommandline(implode(' ', $commandLine));
        $this->writeln($this->application->getCommandLine());
        $this->application->start();
        $this->waitUntilServerIsReady($baseUrl);
    }

    public function suiteAfter(): void
    {
        $this->writeln('Stopping Phiremock server');
        if ($this->application === null || !$this->application->isRunning()) {
            return;
        }

        $signal = defined('SIGTERM') ? \SIGTERM : 15;
        $this->application->stop(5, $signal);
        $this->writeln('Phiremock is stopped');
    }

    private function getConfiguredBaseUrl(SuiteEvent $event): string
    {
        $suite = $event->getSuite();
        $modules = $suite !== null ? $suite->getModules() : [];
        $restModule = $modules['REST'] ?? null;
        $configuredUrl = $restModule instanceof Module ? $restModule->_getConfig('url') : null;

        if (!is_string($configuredUrl) || $configuredUrl === '') {
            throw new RuntimeException(
                'Unable to determine the Phiremock base URL from the REST module configuration.'
            );
        }

        return rtrim($configuredUrl, '/');
    }

    private function ensureNoServerIsAlreadyResponding(string $baseUrl): void
    {
        if (!$this->isEndpointResponding($baseUrl . self::READINESS_PATH)) {
            return;
        }

        throw new RuntimeException(sprintf(
            'A server is already responding at "%s" before the Phiremock test process started. '
            . 'Stop the stale process or free the port before running the suite.',
            $baseUrl
        ));
    }

    private function waitUntilServerIsReady(string $baseUrl): void
    {
        $readinessUrl = $baseUrl . self::READINESS_PATH;
        $deadline = microtime(true) + self::READINESS_TIMEOUT_SECONDS;

        while (microtime(true) < $deadline) {
            if (!$this->application->isRunning()) {
                throw new RuntimeException($this->describeUnexpectedExit());
            }

            if ($this->isEndpointResponding($readinessUrl)) {
                $this->writeln(sprintf('Phiremock server is ready at %s', $readinessUrl));

                return;
            }

            usleep(self::READINESS_POLL_INTERVAL_MICROSECONDS);
        }

        throw new RuntimeException(sprintf(
            'Phiremock server did not respond at "%s" within %.1f seconds. %s',
            $readinessUrl,
            self::READINESS_TIMEOUT_SECONDS,
            $this->describeProcessState()
        ));
    }

    private function isEndpointResponding(string $url): bool
    {
        $context = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 1.0,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        if ($body === false || !isset($http_response_header[0])) {
            return false;
        }

        return preg_match('#^HTTP/\S+\s+200\b#', $http_response_header[0]) === 1;
    }

    private function describeUnexpectedExit(): string
    {
        return sprintf(
            'Phiremock server exited before becoming ready. %s Output: %s',
            $this->describeProcessState(),
            $this->readProcessOutput()
        );
    }

    private function describeProcessState(): string
    {
        $exitCode = $this->application->getExitCode();

        return sprintf(
            'Process state: %s; exit code: %s; log: %s.',
            $this->application->isRunning() ? 'running' : 'stopped',
            $exitCode === null ? 'not available' : (string) $exitCode,
            codecept_log_dir('phiremock.log')
        );
    }

    private function readProcessOutput(): string
    {
        $output = trim($this->application->getOutput() . $this->application->getErrorOutput());

        return $output === '' ? '(none)' : $output;
    }
}
