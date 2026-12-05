<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Amp\Http\Client\SocketException;
use Grpc\ChannelCredentials;

/**
 * Calls to the server port that requires a client certificate. The server answers
 * "whoami" with the common name of the client certificate it received.
 */
class MutualTlsTest extends IntegrationTestCase
{
    public function testClientCertificateFromFiles(): void
    {
        $client = $this->mutualTlsClient(ChannelCredentials::createTlsWithFiles(
            $this->server->certificateFile('server.pem'),
            $this->server->certificateFile('client.key'),
            $this->server->certificateFile('client.pem'),
        ));

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('whoami'))->wait());

        $this->assertSame('Hello grpc-php-test-client', $reply->getMessage());
    }

    public function testClientCertificateFromPemContents(): void
    {
        $client = $this->mutualTlsClient(ChannelCredentials::createSsl(
            $this->pem('server.pem'),
            $this->pem('client.key'),
            $this->pem('client.pem'),
        ));

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('whoami'))->wait());

        $this->assertSame('Hello grpc-php-test-client', $reply->getMessage());
    }

    public function testStreamingCallConnectingAfterItsClientIsGone(): void
    {
        // The client and its credentials are only referenced by the call, which connects
        // on its first write: the temporary PEM files must still exist at that point.
        $call = $this->mutualTlsClient(ChannelCredentials::createSsl(
            $this->pem('server.pem'),
            $this->pem('client.key'),
            $this->pem('client.pem'),
        ))->SayHelloBidiStream();
        gc_collect_cycles();

        $messages = $this->withTimeout(function () use ($call) {
            $call->write(self::request('whoami'));
            $call->writesDone();

            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['Hello grpc-php-test-client'], $messages);
    }

    public function testClientCertificateIsSentWithoutPeerVerification(): void
    {
        $client = $this->mutualTlsClient(ChannelCredentials::createSsl(
            null,
            $this->pem('client.key'),
            $this->pem('client.pem'),
            verifyPeer: false,
        ));

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('whoami'))->wait());

        $this->assertSame('Hello grpc-php-test-client', $reply->getMessage());
    }

    public function testServerRejectsAClientWithoutCertificate(): void
    {
        $client = $this->mutualTlsClient(ChannelCredentials::createTlsWithFiles($this->server->certificateFile('server.pem')));

        // TlsException when the handshake fails, SocketException when the server
        // rejects the certificate after it (TLS 1.3): TlsException extends SocketException.
        $this->expectException(SocketException::class);

        $this->withTimeout(fn () => $client->SayHello(self::request('whoami'))->wait());
    }

    public function testServerRejectsAnUntrustedClientCertificate(): void
    {
        $client = $this->mutualTlsClient(ChannelCredentials::createTlsWithFiles(
            $this->server->certificateFile('server.pem'),
            $this->server->certificateFile('untrusted-client.key'),
            $this->server->certificateFile('untrusted-client.pem'),
        ));

        $this->expectException(SocketException::class);

        $this->withTimeout(fn () => $client->SayHello(self::request('whoami'))->wait());
    }

    private function pem(string $name): string
    {
        return (string) file_get_contents($this->server->certificateFile($name));
    }
}
