<?php

use Mcustiel\Phiremock\Server\Utils\Config\Config;
use Mcustiel\Phiremock\Server\Utils\Config\ConfigBuilder;
use Mcustiel\Phiremock\Server\Utils\Config\Directory;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
class ConfigCliPrecedenceTest extends TestCase
{
    private const CONFIGURED_PORT = 9876;
    private const COMMAND_LINE_PORT = 4321;

    /** @var string */
    private $temporaryDirectory;

    /** @var string|false */
    private $originalHome;

    protected function setUp(): void
    {
        $this->temporaryDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . uniqid('phiremock-config-cli-', true);
        if (!mkdir($this->temporaryDirectory, 0777, true) && !is_dir($this->temporaryDirectory)) {
            throw new RuntimeException(sprintf(
                'Unable to create temporary directory "%s".',
                $this->temporaryDirectory
            ));
        }

        $this->originalHome = getenv('HOME');
        putenv('HOME=' . $this->temporaryDirectory);
    }

    public function testUsesValueFromConfigurationFileWhenThereIsNoCommandLineOption(): void
    {
        try {
            $this->writeConfigFile([Config::PORT => self::CONFIGURED_PORT]);

            $config = $this->buildConfig([]);

            $this->assertSame(self::CONFIGURED_PORT, $config->getPort()->asInt());
        } finally {
            $this->restoreEnvironmentAndRemoveTemporaryDirectory();
        }
    }

    public function testCommandLineOptionOverridesConfigurationFileValue(): void
    {
        try {
            $this->writeConfigFile([Config::PORT => self::CONFIGURED_PORT]);

            $config = $this->buildConfig([Config::PORT => self::COMMAND_LINE_PORT]);

            $this->assertSame(self::COMMAND_LINE_PORT, $config->getPort()->asInt());
        } finally {
            $this->restoreEnvironmentAndRemoveTemporaryDirectory();
        }
    }

    public function testRejectsUnknownConfigurationFileOption(): void
    {
        $unknownKey = 'unsupported-setting';

        try {
            $this->writeConfigFile([$unknownKey => 'ignored-value']);

            try {
                $this->buildConfig([]);
                $this->fail('Expected unknown configuration file options to be rejected.');
            } catch (DomainException $exception) {
                $this->assertStringContainsString('Extra keys in configuration file', $exception->getMessage());
            }
        } finally {
            $this->restoreEnvironmentAndRemoveTemporaryDirectory();
        }
    }

    public function testFailsWithDocumentedMessageWhenExplicitConfigurationDirectoryHasNoConfigFile(): void
    {
        $emptyConfigurationDirectory = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'empty-config';
        if (!mkdir($emptyConfigurationDirectory) && !is_dir($emptyConfigurationDirectory)) {
            throw new RuntimeException(sprintf(
                'Unable to create temporary directory "%s".',
                $emptyConfigurationDirectory
            ));
        }

        try {
            $this->expectException(Exception::class);
            $this->expectExceptionMessage('No config file found in: ' . $emptyConfigurationDirectory);

            (new ConfigBuilder(new Directory($emptyConfigurationDirectory)))->build([]);
        } finally {
            $this->restoreEnvironmentAndRemoveTemporaryDirectory();
        }
    }

    private function buildConfig(array $cliConfiguration): Config
    {
        return (new ConfigBuilder(new Directory($this->temporaryDirectory)))->build($cliConfiguration);
    }

    private function writeConfigFile(array $configuration): void
    {
        $configFile = $this->temporaryDirectory . DIRECTORY_SEPARATOR . '.phiremock';
        file_put_contents($configFile, '<?php return ' . var_export($configuration, true) . ';');
    }

    private function restoreEnvironmentAndRemoveTemporaryDirectory(): void
    {
        if ($this->originalHome === false) {
            putenv('HOME');
        } else {
            putenv('HOME=' . $this->originalHome);
        }

        $this->removeDirectory($this->temporaryDirectory);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
