<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests;

use Grpc\ChannelCredentials;
use Grpc\Exception\WrongConfigurationException;
use PHPUnit\Framework\TestCase;

class ChannelCredentialsTest extends TestCase
{
    public function testCreateSslWritesThePemContentsToPrivateTemporaryFiles(): void
    {
        [$certificate, $key] = self::selfSignedPair();

        $context = ChannelCredentials::createSsl($certificate, $key, $certificate)->buildClientTlsContext();

        $this->assertSame($certificate, file_get_contents($context->getCaFile()));
        $this->assertSame($certificate, file_get_contents($context->getCertificate()->getCertFile()));
        $this->assertSame($key, file_get_contents($context->getCertificate()->getKeyFile()));
        $this->assertSame(0o600, fileperms($context->getCertificate()->getKeyFile()) & 0o777);
        // The same content reuses the same file
        $this->assertSame($context->getCaFile(), $context->getCertificate()->getCertFile());
    }

    public function testCreateTlsWithFilesUsesTheFilesDirectly(): void
    {
        [$certificate, $key] = self::selfSignedPair();
        $certificateFile = self::file($certificate);
        $keyFile = self::file($key);

        $context = ChannelCredentials::createTlsWithFiles($certificateFile, $keyFile, $certificateFile)->buildClientTlsContext();

        $this->assertSame($certificateFile, $context->getCaFile());
        $this->assertSame($certificateFile, $context->getCertificate()->getCertFile());
        $this->assertSame($keyFile, $context->getCertificate()->getKeyFile());
    }

    public function testWithoutRootCertificatesTheSystemOnesAreUsed(): void
    {
        $context = ChannelCredentials::createSsl()->buildClientTlsContext();

        $this->assertNull($context->getCaFile());
        $this->assertNull($context->getCertificate());
    }

    public function testCreateTlsWithFilesRejectsAMissingFile(): void
    {
        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('does not exist or is not readable');

        ChannelCredentials::createTlsWithFiles('/nonexistent/roots.pem');
    }

    public function testCreateTlsWithFilesRejectsAFileWithoutPemCertificates(): void
    {
        $file = self::file('not a certificate');

        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('The root certificates are not PEM certificates. Check the file "%s".', $file));

        ChannelCredentials::createTlsWithFiles($file);
    }

    public function testCreateSslRejectsAPathInsteadOfPemContent(): void
    {
        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('To use a file, call createTlsWithFiles()');

        ChannelCredentials::createSsl('/etc/ssl/cert.pem');
    }

    public function testPrivateKeyWithoutCertificateChainIsRejected(): void
    {
        [, $key] = self::selfSignedPair();

        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('needs both the private key and the certificate chain');

        ChannelCredentials::createSsl(null, $key);
    }

    public function testCertificateChainWithoutPrivateKeyIsRejected(): void
    {
        [$certificate] = self::selfSignedPair();

        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('needs both the private key and the certificate chain');

        ChannelCredentials::createSsl(null, null, $certificate);
    }

    public function testInvalidPrivateKeyIsRejected(): void
    {
        [$certificate] = self::selfSignedPair();

        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('is not an unencrypted PEM private key');

        ChannelCredentials::createSsl(null, 'not a key', $certificate);
    }

    public function testPrivateKeyMustMatchTheCertificate(): void
    {
        [$certificate] = self::selfSignedPair();
        [, $otherKey] = self::selfSignedPair();

        $this->expectException(WrongConfigurationException::class);
        $this->expectExceptionMessage('does not match the client certificate');

        ChannelCredentials::createSsl(null, $otherKey, $certificate);
    }

    public function testInsecureCredentialsHaveNoTlsContext(): void
    {
        $this->expectException(WrongConfigurationException::class);

        ChannelCredentials::createInsecure()->buildClientTlsContext();
    }

    /**
     * @return array{string, string} a self-signed PEM certificate and its PEM private key
     */
    private static function selfSignedPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'test'], $key), null, $key, 1);
        openssl_x509_export($certificate, $certificatePem);
        openssl_pkey_export($key, $keyPem);

        return [$certificatePem, $keyPem];
    }

    private static function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'grpc-php-test-');
        file_put_contents($path, $content);
        register_shutdown_function(static fn () => @unlink($path));

        return $path;
    }
}
