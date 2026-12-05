<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\TlsException;
use Grpc\ChannelCredentials;

/**
 * Transport options of the client: TLS credentials and custom HTTP client.
 */
class ChannelTest extends IntegrationTestCase
{
    public function testUnaryCallOverTlsTrustingTheServerCertificate(): void
    {
        [$reply] = $this->withTimeout(fn () => $this->tlsClient()->SayHello(self::request('Maxime'))->wait());

        $this->assertSame('Hello Maxime', $reply->getMessage());
    }

    public function testTlsWithPemContents(): void
    {
        $client = $this->tlsClient(['credentials' => ChannelCredentials::createSsl(file_get_contents($this->server->certificateFile('server.pem')))]);

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('Maxime'))->wait());

        $this->assertSame('Hello Maxime', $reply->getMessage());
    }

    public function testStreamingCallOverTls(): void
    {
        $call = $this->tlsClient()->SayHelloBidiStream();

        $messages = $this->withTimeout(function () use ($call) {
            $call->write(self::request('Alice'));
            $call->write(self::request('Bob'));
            $call->writesDone();

            $messages = [];
            foreach ($call->read() as $reply) {
                $messages[] = $reply->getMessage();
            }

            return $messages;
        });

        $this->assertSame(['Hello Alice', 'Hello Bob'], $messages);
    }

    public function testTlsWithoutPeerVerification(): void
    {
        $client = $this->tlsClient(['credentials' => ChannelCredentials::createSsl(verifyPeer: false)]);

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('Maxime'))->wait());

        $this->assertSame('Hello Maxime', $reply->getMessage());
    }

    public function testTlsRejectsAnUntrustedCertificate(): void
    {
        // Without the CA file, the self-signed certificate of the server is not trusted.
        $client = $this->tlsClient(['credentials' => ChannelCredentials::createSsl()]);

        $this->expectException(TlsException::class);
        $this->expectExceptionMessage('certificate verify failed');

        $this->withTimeout(fn () => $client->SayHello(self::request('Maxime'))->wait());
    }

    public function testCustomHttpClient(): void
    {
        $client = $this->insecureClient(['httpClient' => HttpClientBuilder::buildDefault()]);

        [$reply] = $this->withTimeout(fn () => $client->SayHello(self::request('Maxime'))->wait());

        $this->assertSame('Hello Maxime', $reply->getMessage());
    }
}
