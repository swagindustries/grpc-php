<?php

declare(strict_types=1);

namespace SwagIndustries\Grpc\Tests\Integration;

use Amp\Future;
use Amp\TimeoutCancellation;
use Grpc\Status;
use Helloworld\HelloReply;

class UnaryCallTest extends IntegrationTestCase
{
    public function testWaitReturnsTheReplyAndAnOkStatus(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('Maxime'));

        [$reply, $status] = $this->withTimeout(fn () => $call->wait());

        $this->assertInstanceOf(HelloReply::class, $reply);
        $this->assertSame('Hello Maxime', $reply->getMessage());
        $this->assertInstanceOf(Status::class, $status);
        $this->assertSame(\Grpc\STATUS_OK, $status->code);
    }

    public function testGetFutureResolvesToTheReply(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('Maxime'));

        $reply = $call->getFuture()->await(new TimeoutCancellation(self::TIMEOUT));

        $this->assertInstanceOf(HelloReply::class, $reply);
        $this->assertSame('Hello Maxime', $reply->getMessage());
    }

    public function testMessagesLargerThanAnHttp2FrameAreSentAndReceived(): void
    {
        $name = str_repeat('a', 200_000);

        [$reply] = $this->withTimeout(fn () => $this->insecureClient()->SayHello(self::request($name))->wait());

        $this->assertSame('Hello '.$name, $reply->getMessage());
    }

    public function testCallsRunConcurrently(): void
    {
        $client = $this->insecureClient();
        $start = microtime(true);

        $futures = [];
        for ($i = 0; $i < 4; ++$i) {
            $futures[] = $client->SayHello(self::request('sleep:500ms'))->getFuture();
        }
        $replies = Future\await($futures, new TimeoutCancellation(self::TIMEOUT));

        $elapsed = microtime(true) - $start;
        $this->assertCount(4, $replies);
        foreach ($replies as $reply) {
            $this->assertSame('Hello sleep:500ms', $reply->getMessage());
        }
        // Run one after the other, the 4 calls would take at least 2 seconds.
        $this->assertLessThan(1.5, $elapsed, 'The calls were not run concurrently');
    }

    public function testHeadersOptionIsSentAsRequestHeaders(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('header:x-custom'), [], ['headers' => ['x-custom' => 'swag']]);

        [$reply] = $this->withTimeout(fn () => $call->wait());

        $this->assertSame('x-custom=swag', $reply->getMessage());
    }

    public function testMetadataIsSentAsRequestHeaders(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('header:x-custom'), ['x-custom' => ['swag', 'industries']]);

        [$reply] = $this->withTimeout(fn () => $call->wait());

        $this->assertSame('x-custom=swag,industries', $reply->getMessage());
    }

    public function testBinaryMetadataIsBase64Encoded(): void
    {
        // The server decodes "-bin" headers from base64, as the gRPC spec requires.
        $call = $this->insecureClient()->SayHello(self::request('header:x-custom-bin'), ['x-custom-bin' => ["binary\0value"]]);

        [$reply] = $this->withTimeout(fn () => $call->wait());

        $this->assertSame("x-custom-bin=binary\0value", $reply->getMessage());
    }

    public function testErrorStatusFromTheServerIsReturned(): void
    {
        $call = $this->insecureClient()->SayHello(self::request('error:5'));

        [$reply, $status] = $this->withTimeout(fn () => $call->wait());

        $this->assertNull($reply);
        $this->assertSame(5, $status->code, 'Expected the NOT_FOUND status sent by the server');
        // grpc-message is percent-encoded on the wire
        $this->assertSame('requested error: 100% é', $status->details);
    }
}
