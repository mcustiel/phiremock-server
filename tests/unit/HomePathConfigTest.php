<?php

use Mcustiel\Phiremock\Server\Utils\Config\Config;
use Mcustiel\Phiremock\Server\Utils\Config\ConfigBuilder;
use PHPUnit\Framework\TestCase;

class HomePathConfigTest extends TestCase
{
    private const HOME_ENVIRONMENT_VARIABLES = ['HOME', 'USERPROFILE', 'HOMEPATH', 'HOMEDRIVE'];

    public function testBuildsConfigWithExplicitExpectationsDirectoryWithoutHomeEnvironment(): void
    {
        $originalWorkingDirectory = getcwd();
        $temporaryWorkingDirectory = $this->createTemporaryDirectory();
        $savedEnvironment = $this->unsetHomeEnvironment();

        try {
            chdir($temporaryWorkingDirectory);
            $expectationsDirectory = $temporaryWorkingDirectory . '/expectations';

            $config = (new ConfigBuilder(null))->build([
                Config::EXPECTATIONS_DIR => $expectationsDirectory,
            ]);

            $this->assertSame(
                $expectationsDirectory,
                $config->getExpectationsPath()->asString()
            );
        } finally {
            chdir($originalWorkingDirectory);
            $this->restoreEnvironment($savedEnvironment);
            $this->removeTemporaryDirectory($temporaryWorkingDirectory);
        }
    }

    public function testFailsWithClearExceptionWhenDefaultExpectationsDirectoryRequiresMissingHome(): void
    {
        $originalWorkingDirectory = getcwd();
        $temporaryWorkingDirectory = $this->createTemporaryDirectory();
        $savedEnvironment = $this->unsetHomeEnvironment();

        try {
            chdir($temporaryWorkingDirectory);

            $this->expectException(Exception::class);
            $this->expectExceptionMessage('home path');

            (new ConfigBuilder(null))->build([]);
        } finally {
            chdir($originalWorkingDirectory);
            $this->restoreEnvironment($savedEnvironment);
            $this->removeTemporaryDirectory($temporaryWorkingDirectory);
        }
    }

    public function testBuildsConfigWithExplicitExpectationsDirectoryWhenHomeIsNotADirectory(): void
    {
        $originalWorkingDirectory = getcwd();
        $temporaryWorkingDirectory = $this->createTemporaryDirectory();
        $savedEnvironment = $this->unsetHomeEnvironment();

        try {
            chdir($temporaryWorkingDirectory);
            putenv('HOME=' . $temporaryWorkingDirectory . '/missing-home');
            $expectationsDirectory = $temporaryWorkingDirectory . '/expectations';

            $config = (new ConfigBuilder(null))->build([
                Config::EXPECTATIONS_DIR => $expectationsDirectory,
            ]);

            $this->assertSame(
                $expectationsDirectory,
                $config->getExpectationsPath()->asString()
            );
        } finally {
            chdir($originalWorkingDirectory);
            $this->restoreEnvironment($savedEnvironment);
            $this->removeTemporaryDirectory($temporaryWorkingDirectory);
        }
    }

    public function testFailsWhenDefaultExpectationsDirectoryRequiresUnusableHome(): void
    {
        $originalWorkingDirectory = getcwd();
        $temporaryWorkingDirectory = $this->createTemporaryDirectory();
        $savedEnvironment = $this->unsetHomeEnvironment();

        try {
            chdir($temporaryWorkingDirectory);
            putenv('HOME=' . $temporaryWorkingDirectory . '/missing-home');

            $this->expectException(Exception::class);
            $this->expectExceptionMessage('is not a directory or is not accessible');

            (new ConfigBuilder(null))->build([]);
        } finally {
            chdir($originalWorkingDirectory);
            $this->restoreEnvironment($savedEnvironment);
            $this->removeTemporaryDirectory($temporaryWorkingDirectory);
        }
    }

    /** @return array<string, string|false> */
    private function unsetHomeEnvironment(): array
    {
        $savedEnvironment = [];
        foreach (self::HOME_ENVIRONMENT_VARIABLES as $variable) {
            $savedEnvironment[$variable] = getenv($variable);
            putenv($variable);
        }

        return $savedEnvironment;
    }

    /** @param array<string, string|false> $savedEnvironment */
    private function restoreEnvironment(array $savedEnvironment): void
    {
        foreach ($savedEnvironment as $variable => $value) {
            if ($value === false) {
                putenv($variable);
            } else {
                putenv($variable . '=' . $value);
            }
        }
    }

    private function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/phiremock-home-path-' . uniqid('', true);
        if (!mkdir($directory) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create temporary directory "%s"', $directory));
        }

        return $directory;
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
