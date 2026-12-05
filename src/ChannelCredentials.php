<?php

declare(strict_types=1);

namespace Grpc;

use Amp\Socket\Certificate;
use Amp\Socket\ClientTlsContext;
use Grpc\Exception\WrongConfigurationException;
use Grpc\Utils\TemporaryFile;

/**
 * Credentials of the channel, with the API of Google's \Grpc\ChannelCredentials.
 */
class ChannelCredentials
{
    private function __construct(
        public readonly bool $isSecured = false,
        private ?string $rootCertificatesFile = null,
        private ?string $privateKeyFile = null,
        private ?string $certificateChainFile = null,
        private bool $verifyPeer = true,
    ) {
    }

    public static function createInsecure(): self
    {
        return new self();
    }

    /**
     * TLS credentials, from PEM files. Recommended over createSsl().
     *
     * OpenSSL reads the files at each new connection, so renewed certificates are
     * used without restarting, and no copy of the private key is written to disk.
     *
     * @param string|null $rootCertificatesFile CA certificates trusted to sign the server certificate. The system ones when null.
     * @param string|null $privateKeyFile       private key of the client certificate, for mutual TLS
     * @param string|null $certificateChainFile client certificate, followed by its intermediate certificates, for mutual TLS
     * @param bool        $verifyPeer           False accepts any server certificate. Never do this in production.
     */
    public static function createTlsWithFiles(
        ?string $rootCertificatesFile = null,
        ?string $privateKeyFile = null,
        ?string $certificateChainFile = null,
        bool $verifyPeer = true,
    ): self {
        $read = static function (?string $path, string $description): ?string {
            if (null === $path) {
                return null;
            }
            if (!is_file($path) || !is_readable($path) || false === $content = file_get_contents($path)) {
                throw new WrongConfigurationException(\sprintf('The %s file "%s" does not exist or is not readable.', $description, $path));
            }

            return $content;
        };

        self::validate(
            $read($rootCertificatesFile, 'root certificates'),
            $read($privateKeyFile, 'private key'),
            $read($certificateChainFile, 'certificate chain'),
            \sprintf(' Check the file "%s".', $rootCertificatesFile),
        );

        return new self(true, $rootCertificatesFile, $privateKeyFile, $certificateChainFile, $verifyPeer);
    }

    /**
     * TLS credentials, from PEM contents. Only there to keep the contract of Google's
     * API: prefer createTlsWithFiles().
     *
     * OpenSSL only reads certificates and keys from files, so the contents are written
     * to temporary files (mode 0600), deleted when PHP shuts down. The private key
     * therefore stays in the temporary directory while PHP runs, or longer if PHP is killed.
     *
     * The parameter names are those of Google's API, for named arguments.
     *
     * @param string|null $pem_root_certs  CA certificates trusted to sign the server certificate. The system ones when null.
     * @param string|null $pem_private_key private key of the client certificate, for mutual TLS
     * @param string|null $pem_cert_chain  client certificate, followed by its intermediate certificates, for mutual TLS
     * @param bool        $verifyPeer      Not in Google's API: false accepts any server certificate. Never do this in production.
     */
    public static function createSsl(
        ?string $pem_root_certs = null,
        ?string $pem_private_key = null,
        ?string $pem_cert_chain = null,
        bool $verifyPeer = true,
    ): self {
        self::validate($pem_root_certs, $pem_private_key, $pem_cert_chain, ' To use a file, call createTlsWithFiles().');

        $file = static fn (?string $content): ?string => null === $content ? null : TemporaryFile::withContent($content);

        return new self(true, $file($pem_root_certs), $file($pem_private_key), $file($pem_cert_chain), $verifyPeer);
    }

    public static function createAltsSecured()
    {
        throw new \Exception('Sorry! This client does not support ALTS.');
    }

    public function buildClientTlsContext(): ClientTlsContext
    {
        if (!$this->isSecured) {
            throw new WrongConfigurationException('Cannot build a TLS context for unsecured credentials.');
        }

        $context = new ClientTlsContext();

        if (!$this->verifyPeer) {
            $context = $context->withoutPeerVerification();
        } elseif (null !== $this->rootCertificatesFile) {
            $context = $context->withCaFile($this->rootCertificatesFile);
        }

        if (null !== $this->certificateChainFile) {
            $context = $context->withCertificate(new Certificate($this->certificateChainFile, $this->privateKeyFile));
        }

        return $context;
    }

    /**
     * @param string $notPemHint appended to the error message when the root certificates are not PEM certificates
     */
    private static function validate(?string $rootCertificates, ?string $privateKey, ?string $certificateChain, string $notPemHint): void
    {
        if ((null === $privateKey) !== (null === $certificateChain)) {
            throw new WrongConfigurationException('Mutual TLS needs both the private key and the certificate chain of the client.');
        }

        if (null !== $rootCertificates && !self::isCertificate($rootCertificates)) {
            throw new WrongConfigurationException('The root certificates are not PEM certificates.'.$notPemHint);
        }

        if (null === $privateKey || null === $certificateChain) {
            return;
        }

        if (!self::isCertificate($certificateChain)) {
            throw new WrongConfigurationException('The certificate chain is not made of PEM certificates.');
        }
        if (false === openssl_pkey_get_private($privateKey)) {
            self::clearOpensslErrors();
            throw new WrongConfigurationException('The private key is not an unencrypted PEM private key.');
        }
        if (!openssl_x509_check_private_key($certificateChain, $privateKey)) {
            self::clearOpensslErrors();
            throw new WrongConfigurationException('The private key does not match the client certificate.');
        }
    }

    private static function isCertificate(string $pem): bool
    {
        // openssl_x509_read() warns on invalid input; the exception thrown instead is clearer.
        $isCertificate = false !== @openssl_x509_read($pem);
        self::clearOpensslErrors();

        return $isCertificate;
    }

    /**
     * OpenSSL keeps its errors in a queue, which would otherwise show up in a later, unrelated error message.
     */
    private static function clearOpensslErrors(): void
    {
        while (false !== openssl_error_string()) {
        }
    }
}
