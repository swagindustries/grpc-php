<?php

declare(strict_types=1);

namespace Grpc\Security;

use Amp\Socket\ClientTlsContext;
use Grpc\Exception\WrongConfigurationException;

class ChannelCredentials
{
    private function __construct(
        public readonly bool $isSecured = false,
        private ?string $certificate = null,
        private $verifyPeer = true,
    ) {
    }

    public static function createInsecure()
    {
        return new self();
    }

    public static function createTls(
        ?string $certificatePath = null,
        bool $verifyPeer = true,
    ) {
        if (isset($certificatePath)) {
            if (!is_file($certificatePath)) {
                throw new WrongConfigurationException("Certificate file '{$certificatePath}' does not exist");
            }

            return new self(true, $certificatePath, $verifyPeer);
        }

        return new self(true, verifyPeer: $verifyPeer);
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

        if (!$this->verifyPeer) {
            return (new ClientTlsContext())->withoutPeerVerification();
        }

        $context = new ClientTlsContext();

        if (null !== $this->certificate) {
            return $context->withCaFile($this->certificate);
        }

        return $context;
    }
}
