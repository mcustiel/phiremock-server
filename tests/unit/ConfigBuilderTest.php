<?php

use Mcustiel\Phiremock\Server\Utils\Config\Config;
use Mcustiel\Phiremock\Server\Utils\Config\ConfigBuilder;
use Mcustiel\Phiremock\Server\Utils\Config\Directory;
use PHPUnit\Framework\TestCase;

class ConfigBuilderTest extends TestCase
{
    /** @var string */
    private $configDirectory;

    /** @var string[] */
    private $createdFiles = [];

    protected function setUp(): void
    {
        $this->configDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . uniqid('phiremock-config-builder-', true);
        mkdir($this->configDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $createdFile) {
            if (is_file($createdFile)) {
                unlink($createdFile);
            }
        }
        if (is_dir($this->configDirectory)) {
            rmdir($this->configDirectory);
        }
    }

    public function testCertificateConfigurationOptionsAreAccepted(): void
    {
        $certificate = $this->createReadableFile('certificate.pem');
        $certificateKey = $this->createReadableFile('certificate.key');
        $this->writeConfigFile([
            Config::CERTIFICATE     => $certificate,
            Config::CERTIFICATE_KEY => $certificateKey,
            Config::CERT_PASSPHRASE => 'canonical-passphrase',
        ]);

        $config = $this->buildConfig();

        $this->assertTrue($config->isSecure());
        $secureOptions = $config->getSecureOptions();
        $this->assertNotNull($secureOptions);
        $this->assertSame($certificate, $secureOptions->getCertificate()->asString());
        $this->assertSame($certificateKey, $secureOptions->getCertificateKey()->asString());
        $this->assertTrue($secureOptions->hasPassphrase());
        $this->assertSame('canonical-passphrase', $secureOptions->getPassphrase()->asString());
    }

    public function testLegacyCertificatePassphraseOptionIsAccepted(): void
    {
        $certificate = $this->createReadableFile('certificate.pem');
        $certificateKey = $this->createReadableFile('certificate.key');
        $this->writeConfigFile([
            Config::CERTIFICATE      => $certificate,
            Config::CERTIFICATE_KEY  => $certificateKey,
            'certificate-passphrase' => 'legacy-passphrase',
        ]);

        $secureOptions = $this->buildConfig()->getSecureOptions();

        $this->assertNotNull($secureOptions);
        $this->assertTrue($secureOptions->hasPassphrase());
        $this->assertSame('legacy-passphrase', $secureOptions->getPassphrase()->asString());
    }

    public function testCanonicalPassphraseOptionWinsOverLegacyAlias(): void
    {
        $certificate = $this->createReadableFile('certificate.pem');
        $certificateKey = $this->createReadableFile('certificate.key');
        $this->writeConfigFile([
            Config::CERTIFICATE      => $certificate,
            Config::CERTIFICATE_KEY  => $certificateKey,
            'certificate-passphrase' => 'legacy-passphrase',
            Config::CERT_PASSPHRASE  => 'canonical-passphrase',
        ]);

        $secureOptions = $this->buildConfig()->getSecureOptions();

        $this->assertNotNull($secureOptions);
        $this->assertTrue($secureOptions->hasPassphrase());
        $this->assertSame('canonical-passphrase', $secureOptions->getPassphrase()->asString());
    }

    public function testUnknownConfigurationOptionsAreRejectedByKeyName(): void
    {
        $this->writeConfigFile(['unknown-option' => 'unknown-value']);

        try {
            $this->buildConfig();
            $this->fail('An exception should be thrown for unknown configuration options.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('unknown-option', $exception->getMessage());
            $this->assertStringNotContainsString('unknown-value', $exception->getMessage());
        }
    }

    private function buildConfig(): Config
    {
        return (new ConfigBuilder(new Directory($this->configDirectory)))->build([]);
    }

    private function writeConfigFile(array $configuration): void
    {
        $configFile = $this->configDirectory . DIRECTORY_SEPARATOR . '.phiremock';
        file_put_contents($configFile, '<?php return ' . var_export($configuration, true) . ';');
        $this->createdFiles[] = $configFile;
    }

    private function createReadableFile(string $name): string
    {
        $filePath = $this->configDirectory . DIRECTORY_SEPARATOR . $name;
        file_put_contents($filePath, '');
        $this->createdFiles[] = $filePath;

        return $filePath;
    }
}
