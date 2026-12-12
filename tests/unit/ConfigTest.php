<?php

use Mcustiel\Phiremock\Server\Cli\Options\SecureOptions;
use Mcustiel\Phiremock\Server\Utils\Config\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /** @var string */
    private $temporaryDirectory;

    /** @var string[] */
    private $createdFiles = [];

    protected function setUp(): void
    {
        $this->temporaryDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . uniqid('phiremock-config-', true);
        mkdir($this->temporaryDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $createdFile) {
            if (is_file($createdFile)) {
                unlink($createdFile);
            }
        }
        if (is_dir($this->temporaryDirectory)) {
            rmdir($this->temporaryDirectory);
        }
    }

    public function testSecureOptionsAreNullWhenNoCertificateIsConfigured(): void
    {
        $configurations = [
            new Config([]),
            new Config([
                Config::CERTIFICATE     => null,
                Config::CERTIFICATE_KEY => null,
            ]),
        ];

        foreach ($configurations as $config) {
            $this->assertFalse($config->isSecure());
            $this->assertNull($config->getSecureOptions());
        }
    }

    public function testCertificateWithoutKeyIsRejected(): void
    {
        $config = new Config([
            Config::CERTIFICATE => $this->createReadableFile('certificate.pem'),
        ]);

        $this->assertFalse($config->isSecure());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"certificate-key" option must be configured');
        $config->getSecureOptions();
    }

    public function testCertificateKeyWithoutCertificateIsRejected(): void
    {
        $config = new Config([
            Config::CERTIFICATE_KEY => $this->createReadableFile('certificate.key'),
        ]);

        $this->assertFalse($config->isSecure());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"certificate" option must be configured');
        $config->getSecureOptions();
    }

    public function testSecureOptionsAreBuiltWhenCertificateAndKeyAreConfigured(): void
    {
        $certificate = $this->createReadableFile('certificate.pem');
        $certificateKey = $this->createReadableFile('certificate.key');
        $config = new Config([
            Config::CERTIFICATE     => $certificate,
            Config::CERTIFICATE_KEY => $certificateKey,
        ]);

        $this->assertTrue($config->isSecure());
        $secureOptions = $config->getSecureOptions();
        $this->assertInstanceOf(SecureOptions::class, $secureOptions);
        $this->assertSame($certificate, $secureOptions->getCertificate()->asString());
        $this->assertSame($certificateKey, $secureOptions->getCertificateKey()->asString());
        $this->assertFalse($secureOptions->hasPassphrase());
    }

    public function testPassphraseIsProvidedWhenConfigured(): void
    {
        $certificate = $this->createReadableFile('certificate.pem');
        $certificateKey = $this->createReadableFile('certificate.key');
        $config = new Config([
            Config::CERTIFICATE     => $certificate,
            Config::CERTIFICATE_KEY => $certificateKey,
            Config::CERT_PASSPHRASE => 'certificate-passphrase',
        ]);

        $secureOptions = $config->getSecureOptions();

        $this->assertInstanceOf(SecureOptions::class, $secureOptions);
        $this->assertTrue($secureOptions->hasPassphrase());
        $this->assertSame('certificate-passphrase', $secureOptions->getPassphrase()->asString());
    }

    private function createReadableFile(string $name): string
    {
        $filePath = $this->temporaryDirectory . DIRECTORY_SEPARATOR . $name;
        file_put_contents($filePath, '');
        $this->createdFiles[] = $filePath;

        return $filePath;
    }
}
